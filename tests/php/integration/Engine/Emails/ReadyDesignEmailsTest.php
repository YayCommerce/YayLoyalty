<?php
namespace YayTests\Integration\Engine\Emails;

use WP_UnitTestCase;
use YayLoyalty\Engine\Emails\LoyaltyEmail;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\EmailsHelper;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Pro\Emails\BirthdayPointsEmail;
use YayLoyalty\Repositories\RewardRepository;

/**
 * The two emails with a ready design, as WooCommerce sends them without YayMail.
 *
 * @group P-29
 */
final class ReadyDesignEmailsTest extends WP_UnitTestCase {

    /** @var int */
    private $customer;

    /** @var string */
    private $override = '';

    public function set_up() {
        parent::set_up();
        SettingsHelper::update_settings(
            [
                'enabled'               => true,
                'points_label_singular' => 'Point',
                'points_label_plural'   => 'Points',
            ]
        );
        $this->customer = self::factory()->user->create(
            [
                'role'         => 'customer',
                'first_name'   => 'Anna',
                'display_name' => 'anna-login',
            ]
        );
    }

    public function tear_down() {
        if ( '' !== $this->override ) {
            unlink( $this->override );
        }

        parent::tear_down();
    }

    /** @return array<string, array{0: string, 1: string}> Source, then the email's own sentence. */
    public static function earned(): array {
        return [
            'a sign-up' => [ LedgerSource::SIGNUP, 'for creating an account' ],
            'an order'  => [ LedgerSource::ORDER, 'You earned' ],
        ];
    }

    /** @dataProvider earned */
    public function test_points_earned_fills_every_section( string $source, string $sentence ) {
        $this->products( 3 );

        $html = $this->html( PointsEarnedEmail::ID, $source );

        foreach ( [ '+50<', 'Hi Anna,', $sentence, 'Your balance', '224 Points', 'Worth in rewards', '2.24', '224 / ', 'View your points', 'Spend your Points on something new', 'Product 1', 'Product 2', 'Product 3' ] as $text ) {
            $this->assertStringContainsStringIgnoringCase( $text, $html );
        }
    }

    public function test_points_earned_hides_what_it_cannot_show() {
        $this->pause_discount();

        $html = $this->html( PointsEarnedEmail::ID, LedgerSource::SIGNUP );

        foreach ( [ 'Worth in rewards', 'next reward', 'on something new', 'Shop new arrivals' ] as $text ) {
            $this->assertStringNotContainsStringIgnoringCase( $text, $html );
        }
        $this->assertStringContainsString( '224 Points', $html );
    }

    public function test_birthday_fills_every_section() {
        $this->products( 2 );

        $html = $this->html( BirthdayPointsEmail::ID, LedgerSource::BIRTHDAY );

        foreach ( [ '+50<', 'Hi Anna,', 'To celebrate your birthday', 'Current balance', '224 Points', 'Reward value', '2.24', 'Spend your points', 'The birthday edit', 'Buy both styles in one order.', 'Product 1', 'Product 2' ] as $text ) {
            $this->assertStringContainsStringIgnoringCase( $text, $html );
        }
    }

    public function test_birthday_hides_what_it_cannot_show() {
        $this->pause_discount();

        $html = $this->html( BirthdayPointsEmail::ID, LedgerSource::BIRTHDAY );

        foreach ( [ 'Reward value', 'The birthday edit', 'in one order' ] as $text ) {
            $this->assertStringNotContainsStringIgnoringCase( $text, $html );
        }
        $this->assertStringContainsString( '224 Points', $html );
    }

    /** @return array<string, array{0: string, 1: string}> Email id, then source. The ids are literal: WC_Email isn't loaded yet when PHPUnit reads this. */
    public static function emails(): array {
        return [
            'points earned' => [ 'yayloyalty_points_earned', LedgerSource::SIGNUP ],
            'birthday'      => [ 'yayloyalty_birthday_points', LedgerSource::BIRTHDAY ],
        ];
    }

    /** @dataProvider emails */
    public function test_a_theme_override_still_gets_its_variables( string $id, string $source ) {
        $email          = $this->prepared( $id, $source );
        $this->override = wp_tempnam( 'override' );
        file_put_contents( $this->override, '<?php echo "override:$greeting_text|$points|$balance_text|$cta_text";' );
        add_filter(
            'woocommerce_locate_template',
            function ( $template, $name ) use ( $email ) {
                return $name === $email->template_html ? $this->override : $template;
            },
            10,
            2
        );

        $this->assertMatchesRegularExpression( '/^override:Hi Anna,\|50\|224 Points\|.+$/', $email->get_content_html() );
    }

    /** @dataProvider emails */
    public function test_the_plain_text_email_stays_as_it_was( string $id, string $source ) {
        $this->products( 3 );

        $text = $this->prepared( $id, $source )->get_content_plain();

        $this->assertStringContainsString( 'Hi Anna,', $text );
        $this->assertStringContainsString( '224 Points', $text );
        foreach ( [ 'Product 1', 'next reward', '<table' ] as $new ) {
            $this->assertStringNotContainsString( $new, $text );
        }
    }

    private function html( string $id, string $source ): string {
        return $this->prepared( $id, $source )->get_content_html();
    }

    private function prepared( string $id, string $source ): LoyaltyEmail {
        $emails = EmailsHelper::registered_emails();

        if ( ! isset( $emails[ $id ] ) ) {
            $this->markTestSkipped( "$id is not registered: Pro is off." );
        }

        $email = clone $emails[ $id ];
        $send  = new \ReflectionMethod( $email, 'prepare' );
        $send->setAccessible( true );
        $send->invoke( $email, new LedgerEntry( null, $this->customer, 50, 224, LedgerType::EARN, $source ) );

        return $email;
    }

    private function products( int $count ): void {
        for ( $i = 1; $i <= $count; $i++ ) {
            $product = new \WC_Product_Simple();
            $product->set_name( "Product $i" );
            $product->set_regular_price( '20' );
            $product->save();
        }
    }

    private function pause_discount(): void {
        $rewards = new RewardRepository();
        $rewards->update( (int) $rewards->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG )->get_id(), [ 'status' => Status::PAUSED ], [ '%s' ] );
    }
}
