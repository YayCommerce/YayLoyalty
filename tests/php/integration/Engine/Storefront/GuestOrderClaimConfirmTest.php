<?php
namespace YayTests\Integration\Engine\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Earning\Listeners\OrderReversalListener;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Emails\EmailThrottle;
use YayLoyalty\Engine\Emails\GuestOrderConfirmEmail;
use YayLoyalty\Engine\Expiry\ExpiryRunner;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Redemption\SessionIntent;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Engine\Storefront\GuestOrderClaimRequest;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;

/**
 * The claim form adds a guest order only once the order's email is proven, and tells nobody whose order a number is.
 *
 * @group P-25
 */
final class GuestOrderClaimConfirmTest extends WP_UnitTestCase {

	private const EMAIL = 'real-buyer@example.com';

	private const INVALID = 'This link is no longer valid. Claim the order again to get a new one.';

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'guest_order_days' => null, 'max_points_per_day' => null, 'emails' => [ 'throttle_per_week' => 3 ] ] );
		update_option( 'woocommerce_myaccount_page_id', self::factory()->post->create( [ 'post_type' => 'page' ] ) );
		ExpiryRunner::unschedule_group();
		reset_phpmailer_instance();
		$this->user_id = $this->customer( self::EMAIL );
	}

	public function tear_down() {
		ExpiryRunner::unschedule_group();
		reset_phpmailer_instance();
		parent::tear_down();
	}

	public function test_an_account_switched_to_the_buyers_email_gets_nothing_and_the_buyer_gets_the_email() {
		$order = $this->guest_order( 'victim@example.com' );
		$thief = $this->customer( 'thief@example.com' );
		wp_update_user( [ 'ID' => $thief, 'user_email' => 'victim@example.com' ] );

		$result = $this->claims()->claim( $thief, (string) $order->get_id() );
		$key    = $this->send( $order );

		$this->assertSame( 'notice', $result['type'] );
		$this->assertSame( 0, $this->owner( $order ) );
		$this->assertSame( [], $this->earned( $order ) );
		$this->assertSame( 'victim@example.com', tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
		$this->assertStringNotContainsString( 'thief', tests_retrieve_phpmailer_instance()->get_sent()->body );

		// Moved on to another address, the account can't use the link either.
		wp_update_user( [ 'ID' => $thief, 'user_email' => 'thief@example.com' ] );
		$this->assertSame( self::INVALID, $this->claims()->confirm( $thief, $order->get_id(), $key )['message'] );
		$this->assertSame( 0, $this->owner( $order ) );
	}

	public function test_the_link_adds_the_order_once() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, '#' . $order->get_order_number() );
		$this->assertSame( 0, $this->owner( $order ) );
		$key = $this->send( $order );

		$first  = $this->claims()->confirm( $this->user_id, $order->get_id(), $key );
		$second = $this->claims()->confirm( $this->user_id, $order->get_id(), $key );

		$this->assertSame( 'success', $first['type'] );
		$this->assertStringContainsString( 'You earned', $first['message'] );
		$this->assertSame( self::INVALID, $second['message'] );
		$this->assertSame( $this->user_id, $this->owner( $order ) );
		$this->assertCount( 1, $this->earned( $order ) );
		$this->assertSame( '', wc_get_order( $order->get_id() )->get_meta( GuestOrderClaimRequest::META ) );
	}

	public function test_a_refused_claim_keeps_the_link_and_a_spent_link_opens_nothing() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$key = $this->send( $order );

		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->assertSame( 'error', $this->claims()->confirm( $this->user_id, $order->get_id(), $key )['type'] );
		SettingsHelper::update_settings( [ 'enabled' => true ] );

		// Spent by another request a moment earlier: this one sees no link.
		$spent = GuestOrderClaimRequest::take( wc_get_order( $order->get_id() ), get_userdata( $this->user_id ), $key );
		$this->assertNotNull( $spent );
		$this->assertSame( self::INVALID, $this->claims()->confirm( $this->user_id, $order->get_id(), $key )['message'] );

		GuestOrderClaimRequest::restore( wc_get_order( $order->get_id() ), $spent );
		$this->assertSame( 'success', $this->claims()->confirm( $this->user_id, $order->get_id(), $key )['type'] );
		$this->assertCount( 1, $this->earned( $order ) );
	}

	public function test_the_link_fails_for_another_account_a_wrong_key_and_after_a_day() {
		$order = $this->guest_order();
		$other = $this->customer( 'other@example.com' );
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$key = $this->send( $order );

		$this->assertSame( self::INVALID, $this->claims()->confirm( $other, $order->get_id(), $key )['message'] );
		$this->assertSame( self::INVALID, $this->claims()->confirm( $this->user_id, $order->get_id(), 'wrong' )['message'] );
		$this->assertSame( self::INVALID, $this->claims()->confirm( $this->user_id, $order->get_id(), '' )['message'] );
		$this->assertSame( self::INVALID, $this->claims()->confirm( $this->user_id, $this->guest_order()->get_id(), $key )['message'] );

		$this->age( $order, 'sent', DAY_IN_SECONDS );
		$this->assertSame( self::INVALID, $this->claims()->confirm( $this->user_id, $order->get_id(), $key )['message'] );
		$this->assertSame( 0, $this->owner( $order ) );

		$this->age( $order, 'sent', -MINUTE_IN_SECONDS );
		$this->assertSame( 'success', $this->claims()->confirm( $this->user_id, $order->get_id(), $key )['type'] );
	}

	public function test_every_number_gets_the_same_answer_and_only_a_claimable_order_gets_an_email() {
		SettingsHelper::update_settings( [ 'guest_order_days' => 30 ] );
		$cancelled = $this->guest_order();
		$cancelled->update_status( 'cancelled' );
		$earned = $this->guest_order();
		$this->claims()->claim_by_key( $this->user_id, $earned->get_order_key() );
		$earned = wc_get_order( $earned->get_id() );
		$earned->set_customer_id( 0 );
		$earned->save();
		$owned = $this->guest_order();
		$owned->set_customer_id( 1 );
		$owned->save();
		$silent = [ $cancelled, $earned, $owned, $this->guest_order( 'other@example.com' ), $this->guest_order( self::EMAIL, 31 ) ];
		$edge   = $this->guest_order( self::EMAIL, 30 );

		$answer = $this->claims()->claim( $this->user_id, (string) $edge->get_id() );
		$this->assertSame( [ $edge->get_id() ], $this->queued() );

		foreach ( $silent as $order ) {
			$this->assertSame( $answer, $this->claims()->claim( $this->user_id, (string) $order->get_id() ) );
		}
		$this->assertSame( $answer, $this->claims()->claim( $this->user_id, '99999999' ) );
		$this->assertSame( $answer, $this->claims()->claim( $this->user_id, 'abc' ) );
		$this->assertSame( [ $edge->get_id() ], $this->queued() );
	}

	public function test_one_email_per_order_an_hour_and_five_per_account_a_day() {
		$orders = [];
		for ( $i = 0; $i < 6; $i++ ) {
			$orders[] = $this->guest_order();
		}

		$answer = $this->claims()->claim( $this->user_id, (string) $orders[0]->get_id() );
		$this->assertSame( $answer, $this->claims()->claim( $this->user_id, (string) $orders[0]->get_id() ) );
		$this->assertCount( 1, $this->queued() );

		foreach ( $orders as $order ) {
			$this->assertSame( $answer, $this->claims()->claim( $this->user_id, (string) $order->get_id() ) );
		}
		$this->assertCount( 5, $this->queued() );

		// A day later the account may ask again, and an hour later the order may.
		update_user_meta( $this->user_id, GuestOrderClaimRequest::SENDS_META, array_fill( 0, 5, time() - DAY_IN_SECONDS ) );
		$this->age( $orders[0], 'requested', HOUR_IN_SECONDS );
		$this->claims()->claim( $this->user_id, (string) $orders[0]->get_id() );
		$this->assertCount( 6, $this->queued() );
	}

	public function test_a_stranger_who_gave_the_email_back_does_not_hold_off_the_buyer() {
		$order = $this->guest_order( 'victim@example.com' );
		$thief = $this->customer( 'thief@example.com' );
		wp_update_user( [ 'ID' => $thief, 'user_email' => 'victim@example.com' ] );
		$this->claims()->claim( $thief, (string) $order->get_id() );
		$this->send( $order );
		wp_update_user( [ 'ID' => $thief, 'user_email' => 'thief@example.com' ] );
		ExpiryRunner::unschedule_group();

		$buyer = $this->customer( 'victim@example.com' );
		$this->claims()->claim( $buyer, (string) $order->get_id() );
		$key = $this->send( $order );

		$this->assertNotSame( '', $key );
		$this->assertSame( 'success', $this->claims()->confirm( $buyer, $order->get_id(), $key )['type'] );
	}

	public function test_a_failed_send_can_be_asked_for_again_at_once() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		add_filter( 'pre_wp_mail', '__return_false' );
		$this->email()->trigger( $order->get_id() );
		remove_filter( 'pre_wp_mail', '__return_false' );

		$this->assertSame( [], get_user_meta( $this->user_id, GuestOrderClaimRequest::SENDS_META, true ) );
		ExpiryRunner::unschedule_group();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$this->assertSame( [ $order->get_id() ], $this->queued() );
	}

	public function test_an_email_not_sent_because_the_account_email_changed_costs_no_request() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		wp_update_user( [ 'ID' => $this->user_id, 'user_email' => 'elsewhere@example.com' ] );
		$this->assertSame( '', $this->send( $order ) );
		wp_update_user( [ 'ID' => $this->user_id, 'user_email' => self::EMAIL ] );

		$this->assertSame( [], get_user_meta( $this->user_id, GuestOrderClaimRequest::SENDS_META, true ) );
		ExpiryRunner::unschedule_group();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$this->assertSame( [ $order->get_id() ], $this->queued() );
	}

	public function test_a_crashing_mailer_costs_no_request_and_keeps_the_earlier_link() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$key = $this->send( $order );
		$this->age( $order, 'requested', HOUR_IN_SECONDS );
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );

		$crash = static function () {
			throw new \RuntimeException( 'SMTP down' );
		};
		add_filter( 'pre_wp_mail', $crash );
		try {
			$this->email()->trigger( $order->get_id() );
			$this->fail( 'The failure must reach the queue.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'SMTP down', $e->getMessage() );
		}
		remove_filter( 'pre_wp_mail', $crash );

		$this->assertCount( 1, get_user_meta( $this->user_id, GuestOrderClaimRequest::SENDS_META, true ) );
		ExpiryRunner::unschedule_group();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$this->assertSame( [ $order->get_id() ], $this->queued() );
		$this->assertSame( 'success', $this->claims()->confirm( $this->user_id, $order->get_id(), $key )['type'] );
	}

	public function test_a_second_email_replaces_the_first_link() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$first = $this->send( $order );
		$this->age( $order, 'requested', HOUR_IN_SECONDS );
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$second = $this->send( $order );

		$this->assertSame( self::INVALID, $this->claims()->confirm( $this->user_id, $order->get_id(), $first )['message'] );
		$this->assertSame( 'success', $this->claims()->confirm( $this->user_id, $order->get_id(), $second )['type'] );
	}

	public function test_a_database_failure_answers_as_any_number() {
		$order = $this->guest_order();
		$fail  = static function ( $query ) {
			return false !== strpos( $query, 'FOR UPDATE' ) ? 'SELECT * FROM no_such_table' : $query;
		};
		add_filter( 'query', $fail );
		$GLOBALS['wpdb']->suppress_errors( true );
		$result = $this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$GLOBALS['wpdb']->suppress_errors( false );
		remove_filter( 'query', $fail );

		$this->assertSame( $this->claims()->claim( $this->user_id, '99999999' ), $result );
		$this->assertSame( [], $this->queued() );
	}

	/** YayMail fills a subject's codes from the email's own object, and takes an order there for its sample. */
	public function test_the_email_is_about_the_customer_not_the_order() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$this->send( $order );

		$this->assertInstanceOf( \WP_User::class, $this->email()->object );
	}

	public function test_an_email_woocommerce_confirmed_claims_at_once_until_it_changes() {
		$this->confirm_in_woocommerce( self::EMAIL );

		$this->assertSame( 'success', $this->claims()->claim( $this->user_id, (string) $this->guest_order()->get_id() )['type'] );
		$this->assertStringContainsString( 'could not find', $this->claims()->claim( $this->user_id, '99999999' )['message'] );

		wp_update_user( [ 'ID' => $this->user_id, 'user_email' => 'changed@example.com' ] );
		$order = $this->guest_order( 'changed@example.com' );
		$this->assertSame( 'notice', $this->claims()->claim( $this->user_id, (string) $order->get_id() )['type'] );
		$this->assertSame( 0, $this->owner( $order ) );
	}

	public function test_the_status_woocommerce_itself_writes_is_the_one_read() {
		$service = '\Automattic\WooCommerce\Internal\CustomerEmailVerification\EmailVerificationService';
		if ( ! class_exists( $service ) ) {
			$this->markTestSkipped( 'WooCommerce before 11.0 confirms no email.' );
		}

		$this->assertFalse( GuestOrderClaimRequest::is_email_confirmed( get_userdata( $this->user_id ) ) );
		wc_get_container()->get( $service )->mark_verified( $this->user_id );
		$this->assertTrue( GuestOrderClaimRequest::is_email_confirmed( get_userdata( $this->user_id ) ) );
	}

	public function test_the_email_is_outside_the_weekly_cap() {
		for ( $i = 0; $i < 3; $i++ ) {
			$order = $this->guest_order();
			$this->claims()->claim( $this->user_id, (string) $order->get_id() );
			$this->send( $order );
		}
		$this->assertTrue( EmailThrottle::allows( $this->user_id ) );

		update_user_meta( $this->user_id, EmailThrottle::META_SENDS, [ time(), time(), time() ] );
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$this->assertNotSame( '', $this->send( $order ) );
	}

	public function test_neither_the_queue_nor_the_order_holds_the_key() {
		$order = $this->guest_order();
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$this->assertSame( '', $this->request( $order )['hash'] );
		$key = $this->send( $order );

		$this->assertNotSame( '', $key );
		$this->assertStringNotContainsString( $key, wp_json_encode( $this->request( $order ) ) );
		// Run twice, the queue sends no second link.
		reset_phpmailer_instance();
		$this->email()->trigger( $order->get_id() );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent() );
	}

	public function test_the_order_links_claim_and_an_unpaid_own_order_are_paid_at_once() {
		$linked = $this->guest_order();
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		wc_update_new_customer_past_orders( $this->user_id );
		SettingsHelper::update_settings( [ 'enabled' => true ] );
		$by_key = $this->guest_order();

		$this->assertSame( 'success', $this->claims()->claim( $this->user_id, (string) $linked->get_id() )['type'] );
		$this->assertSame( 'success', $this->claims()->claim_by_key( $this->user_id, $by_key->get_order_key() )['type'] );
		$this->assertSame( [], $this->queued() );
	}

	public function test_an_email_the_queue_drops_costs_no_request() {
		$order = $this->guest_order();
		add_filter( 'yayloyalty_hold_emails', '__return_true' );
		$result = $this->claims()->claim( $this->user_id, (string) $order->get_id() );
		remove_filter( 'yayloyalty_hold_emails', '__return_true' );

		$this->assertSame( 'notice', $result['type'] );
		$this->assertSame( [], $this->queued() );
		$this->assertSame( [], get_user_meta( $this->user_id, GuestOrderClaimRequest::SENDS_META, true ) );
		$this->claims()->claim( $this->user_id, (string) $order->get_id() );
		$this->assertSame( [ $order->get_id() ], $this->queued() );
	}

	public function test_a_queued_email_held_by_a_deactivation_is_released() {
		update_option( EmailQueue::OPTION, [ [ 'action' => Emails::GUEST_ORDER_CONFIRM_ACTION, 'entry_id' => 7, 'due' => gmdate( 'Y-m-d H:i:s' ) ] ], false );
		EmailQueue::release();
		$this->assertSame( [ 7 ], $this->queued() );
	}

	private function customer( string $email ): int {
		// As staff, so creating the customer is no self-registration and earns no signup points.
		wp_set_current_user( 1 );
		$id = self::factory()->user->create( [ 'role' => 'customer', 'user_email' => $email ] );
		wp_set_current_user( 0 );

		return $id;
	}

	private function guest_order( string $email = self::EMAIL, int $days_ago = 0 ): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '40' );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => 0 ] );
		$order->add_product( $product );
		$order->set_billing_email( $email );
		$order->set_date_created( time() - $days_ago * DAY_IN_SECONDS );
		$order->calculate_totals();
		$order->save();
		$order->update_status( 'completed' );
		reset_phpmailer_instance();

		return $order;
	}

	/** Sends the order's waiting email and returns the key in its link, or ''. */
	private function send( \WC_Order $order ): string {
		reset_phpmailer_instance();
		$this->email()->trigger( $order->get_id() );
		$mailer = tests_retrieve_phpmailer_instance();

		// Body, not the sent copy: that one may be quoted-printable, and decoding it blindly eats a key that starts like "=AB".
		return $mailer->get_sent() && preg_match( '/yayloyalty_confirm=([A-Za-z0-9]{20})/', $mailer->Body, $found ) ? $found[1] : '';
	}

	private function email(): GuestOrderConfirmEmail {
		return WC()->mailer()->get_emails()[ GuestOrderConfirmEmail::ID ];
	}

	/** @return int[] The order ids of the queued confirmation emails. */
	private function queued(): array {
		$ids = [];
		foreach ( as_get_scheduled_actions( [ 'hook' => EmailQueue::SEND_ACTION, 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => -1 ] ) as $action ) {
			$args = $action->get_args();
			if ( Emails::GUEST_ORDER_CONFIRM_ACTION === $args[0] ) {
				$ids[] = (int) $args[1];
			}
		}

		return $ids;
	}

	private function request( \WC_Order $order ): array {
		return wc_get_order( $order->get_id() )->get_meta( GuestOrderClaimRequest::META );
	}

	/** Moves one of the request's times $seconds back. */
	private function age( \WC_Order $order, string $time, int $seconds ): void {
		$fresh            = wc_get_order( $order->get_id() );
		$request          = $fresh->get_meta( GuestOrderClaimRequest::META );
		$request[ $time ] -= $seconds;
		$fresh->update_meta_data( GuestOrderClaimRequest::META, $request );
		$fresh->save();
	}

	private function confirm_in_woocommerce( string $email ): void {
		update_user_meta( $this->user_id, '_wc_email_verified_' . rtrim( $GLOBALS['wpdb']->get_blog_prefix(), '_' ), $email );
	}

	private function owner( \WC_Order $order ): int {
		return wc_get_order( $order->get_id() )->get_customer_id();
	}

	private function earned( \WC_Order $order ): array {
		return ( new LedgerRepository() )->earn_rows_for_order( $order->get_id() );
	}

	/** Built as YayLoyalty::register_earning_listeners() builds it. */
	private function claims(): AccountClaimOrder {
		$ledger   = new LedgerRepository();
		$pending  = new PendingPoints( new CustomerRepository() );
		$reversal = Reversal::build();
		$orders   = new OrderListener( EarningService::build(), $pending, $ledger, new OrderReversalListener( $pending, $reversal, RedemptionService::build( new SessionIntent() )->reversal() ) );

		return new AccountClaimOrder( new GuestOrders( $orders, $reversal, $ledger ), $ledger );
	}
}
