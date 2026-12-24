<?php
namespace YayTests\Integration\Pro\Licence;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayLoyalty\Helpers\EmailsHelper;
use YayLoyalty\Pro\Licence\PauseGate;
use YayLoyalty\Pro\Licence\PauseLog;

/**
 * While the Pro licence is paused, Settings › Emails shows and saves the merchant's own switches.
 *
 * @group P-33
 */
final class PausedEmailsPageTest extends WP_UnitTestCase {

    // Ids as text: a constant that names an email class loads it before WooCommerce's WC_Email exists.
    private const EARNED      = 'yayloyalty_points_earned';
    private const BIRTHDAY    = 'yayloyalty_birthday_points';
    private const CLAIMED     = 'yayloyalty_reward_claimed';
    private const ADJUSTED    = 'yayloyalty_points_adjusted';
    private const GUEST_ORDER = 'yayloyalty_guest_order_confirm';

    /** What the merchant saved; Reward claimed was never saved; Points adjusted and the guest order email are always on. */
    private const SHOWN = [
        self::EARNED      => true,
        self::ADJUSTED    => true,
        self::GUEST_ORDER => true,
        self::CLAIMED     => false,
        self::BIRTHDAY    => false,
    ];

    public function set_up() {
        parent::set_up();
        delete_option( PauseLog::OPTION );
        // The mailer outlives the hooks each test resets, so woocommerce_email may not fire again.
        WC()->mailer();
        PauseGate::register_email_filters();

        $user = self::factory()->user->create_and_get( [ 'role' => 'administrator' ] );
        $user->add_cap( Capabilities::VIEW );
        $user->add_cap( Capabilities::MANAGE_SETTINGS );
        wp_set_current_user( $user->ID );

        $this->store_switch( self::EARNED, 'yes' );
        $this->store_switch( self::BIRTHDAY, 'no' );
        $this->store_switch( self::CLAIMED, null );
        update_option( 'yayloyalty_license_info', '{"license":"disabled"}' );
        $this->assertTrue( PauseLog::is_paused() );
    }

    public function test_the_page_shows_the_saved_switches_and_nothing_is_sent() {
        $this->assertSame( self::SHOWN, $this->switches( $this->request( 'GET' ) ) );
        $this->assertFalse( $this->is_sending( self::EARNED ) );
    }

    public function test_saving_another_field_keeps_every_switch_once_the_licence_is_back() {
        $posted = $this->posted_by_the_page();
        $saved  = $this->request(
            'POST',
            [
                'emails'            => $posted,
                'throttle_per_week' => 5,
            ]
        );

        $this->assertSame( self::SHOWN, $this->switches( $saved ) );
        $this->assertSame( 5, $saved['throttle_per_week'] );
        $this->assertFalse( $this->is_sending( self::EARNED ) );

        update_option( 'yayloyalty_license_info', '{"license":"valid","expires":"lifetime"}' );

        $this->assertFalse( PauseLog::is_paused() );
        $this->assertSame( 'yes', $this->stored( self::EARNED ) );
        $this->assertSame( 'no', $this->stored( self::BIRTHDAY ) );
        $this->assertSame( 'no', $this->stored( self::CLAIMED ) );
        $this->assertTrue( $this->is_sending( self::EARNED ) );
        $this->assertFalse( $this->is_sending( self::BIRTHDAY ) );
    }

    public function test_turning_one_email_off_leaves_the_others() {
        $this->store_switch( self::BIRTHDAY, 'yes' );

        $posted = $this->posted_by_the_page();
        $saved  = $this->request( 'POST', [ 'emails' => array_merge( $posted, [ self::EARNED => false ] ) ] );

        $this->assertSame(
            array_merge(
                self::SHOWN,
                [
                    self::EARNED   => false,
                    self::BIRTHDAY => true,
                ]
            ),
            $this->switches( $saved )
        );
        $this->assertSame( 'no', $this->stored( self::EARNED ) );
        $this->assertSame( 'yes', $this->stored( self::BIRTHDAY ) );
    }

    /** Stores the switch and rereads it as a new request would; null: never saved. */
    private function store_switch( string $id, ?string $yes_or_no ): void {
        $email = EmailsHelper::registered_emails()[ $id ];
        delete_option( $email->get_option_key() );

        if ( null !== $yes_or_no ) {
            update_option( $email->get_option_key(), [ 'enabled' => $yes_or_no ] );
        }

        $email->init_settings();
        $email->enabled = $email->get_option( 'enabled' );
    }

    private function stored( string $id ): string {
        return get_option( EmailsHelper::registered_emails()[ $id ]->get_option_key() )['enabled'];
    }

    private function is_sending( string $id ): bool {
        return EmailsHelper::registered_emails()[ $id ]->is_enabled();
    }

    /** @return array<string, bool> The emails SHOWN names, in the page's order. */
    private function switches( array $page ): array {
        $enabled = array_column( array_merge( ...array_column( $page['groups'], 'items' ) ), 'enabled', 'id' );

        return array_intersect_key( $enabled, self::SHOWN );
    }

    /** @return array<string, bool> Every switch as shown; the always-on emails have none. */
    private function posted_by_the_page(): array {
        return array_diff_key(
            $this->switches( $this->request( 'GET' ) ),
            [
                self::ADJUSTED    => 1,
                self::GUEST_ORDER => 1,
            ]
        );
    }

    /** @param array<string, mixed>|null $body */
    private function request( string $method, ?array $body = null ): array {
        $request = new WP_REST_Request( $method, '/yayloyalty/v1/emails' );

        if ( null !== $body ) {
            $request->set_header( 'Content-Type', 'application/json' );
            $request->set_body( (string) wp_json_encode( $body ) );
        }

        $response = rest_do_request( $request );
        $this->assertSame( 200, $response->get_status() );

        return $response->get_data();
    }
}
