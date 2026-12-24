<?php
namespace YayTests\Integration\Engine\Earning;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Earning\Listeners\OrderReversalListener;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Redemption\SessionIntent;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Storefront\GuestOrderInvite;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

/**
 * A guest order earns once it joins an account, whichever way it got there, and the line that invites the guest
 * promises what the claim then pays.
 *
 * @group P-24
 */
final class GuestOrderEarningTest extends WP_UnitTestCase {

	private const EMAIL = 'guest-buyer@example.com';

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'guest_order_days' => null, 'max_points_per_day' => null ] );
		update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
		update_option( 'woocommerce_myaccount_page_id', self::factory()->post->create( [ 'post_type' => 'page' ] ) );
		// As staff, so creating the customer is no self-registration and earns no signup points.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer', 'user_email' => self::EMAIL ] );
		wp_set_current_user( 0 );
	}

	public function test_a_completed_order_woocommerce_links_earns_once() {
		$order    = $this->guest_order( 40, 'completed' );
		$expected = EarningService::build()->estimate_for_guest( $order );

		wc_update_new_customer_past_orders( $this->user_id );
		do_action( 'woocommerce_update_new_customer_past_order', $order->get_id(), get_userdata( $this->user_id ) );

		$this->assertGreaterThan( 0, $expected );
		$this->assertSame( [ $expected ], $this->earned( $order ) );
		$this->assertSame( [ $order->get_id() ], AccountClaimOrder::claimed( $this->user_id ) );
	}

	public function test_an_open_linked_order_is_pending_then_earns_on_completion() {
		$order = $this->guest_order( 40, 'on-hold' );

		wc_update_new_customer_past_orders( $this->user_id );

		$pending = PendingPoints::unreleased( wc_get_order( $order->get_id() ) );
		$this->assertGreaterThan( 0, $pending );
		$this->assertSame( [], $this->earned( $order ) );

		wc_get_order( $order->get_id() )->update_status( 'completed' );

		$this->assertSame( [ $pending ], $this->earned( $order ) );
	}

	public function test_a_refund_made_before_the_link_is_taken_off() {
		$order = $this->guest_order( 100, 'completed' );
		$full  = EarningService::build()->estimate_for_guest( $order );
		$item  = current( $order->get_items() );
		wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => 40, 'line_items' => [ $item->get_id() => [ 'qty' => 0, 'refund_total' => 40 ] ] ] );

		wc_update_new_customer_past_orders( $this->user_id );

		$net = ( new LedgerRepository() )->points_by_orders( [ $order->get_id() ] )[ $order->get_id() ]['net'];
		$this->assertSame( (int) round( $full * 0.6 ), (int) $net );
		$this->assertSame( [ (int) $net ], $this->earned( $order ) );
	}

	public function test_an_order_past_the_limit_never_earns_whichever_way_it_comes() {
		SettingsHelper::update_settings( [ 'guest_order_days' => 30 ] );
		$typed  = $this->guest_order( 40, 'completed', 40 );
		$linked = $this->guest_order( 40, 'on-hold', 40 );
		$recent = $this->guest_order( 40, 'completed', 30 );

		update_user_meta( $this->user_id, '_wc_email_verified_' . rtrim( $GLOBALS['wpdb']->get_blog_prefix(), '_' ), self::EMAIL );
		$this->assertStringContainsString( 'too old', $this->claims()->claim( $this->user_id, (string) $typed->get_id() )['message'] );
		$this->assertStringContainsString( 'too old', $this->claims()->claim_by_key( $this->user_id, $typed->get_order_key() )['message'] );
		$this->assertSame( 0, wc_get_order( $typed->get_id() )->get_customer_id() );

		wc_update_new_customer_past_orders( $this->user_id );
		$awarded = did_action( 'yayloyalty_order_awarded' );
		// Raising the limit later does not bring the order back.
		SettingsHelper::update_settings( [ 'guest_order_days' => null ] );
		wc_get_order( $linked->get_id() )->update_status( 'completed' );

		$this->assertSame( [], $this->earned( $typed ) );
		$this->assertSame( [], $this->earned( $linked ) );
		$this->assertSame( $awarded, did_action( 'yayloyalty_order_awarded' ) );
		$this->assertFalse( EarningService::is_missing_points( wc_get_order( $linked->get_id() ), new LedgerRepository() ) );
		$this->assertCount( 1, $this->earned( $recent ) );
	}

	public function test_an_order_saved_to_the_account_made_on_the_order_page_earns() {
		$order    = $this->guest_order( 40, 'completed', 0, 'new-buyer@example.com' );
		$expected = EarningService::build()->estimate_for_guest( $order );

		// As the "Create an account" block does it.
		$customer_id = wc_create_new_customer( 'new-buyer@example.com', '', 'a-long-password', [ 'source' => 'delayed-account-creation' ] );
		$order->set_customer_id( $customer_id );
		$order->save();

		$this->assertSame( [ $expected ], $this->earned( $order ) );
	}

	public function test_a_link_claims_once_and_the_form_after_it_pays_nothing_more() {
		$order   = $this->guest_order( 40, 'completed' );
		$awarded = did_action( 'yayloyalty_order_awarded' );

		$first  = $this->claims()->claim_by_key( $this->user_id, $order->get_order_key() );
		$second = $this->claims()->claim( $this->user_id, (string) $order->get_id() );

		$this->assertSame( 'success', $first['type'] );
		$this->assertSame( 'error', $second['type'] );
		$this->assertCount( 1, $this->earned( $order ) );
		$this->assertSame( $awarded, did_action( 'yayloyalty_order_awarded' ) );
	}

	public function test_a_link_is_refused_for_another_email_and_another_customers_order() {
		$order = $this->guest_order( 40, 'completed', 0, 'someone-else@example.com' );
		$owned = $this->guest_order( 40, 'on-hold' );
		$owned->set_customer_id( 1 );
		$owned->save();

		$refused = $this->claims()->claim_by_key( $this->user_id, $order->get_order_key() );

		$this->assertSame( 'error', $refused['type'] );
		$this->assertSame( $refused, $this->claims()->claim_by_key( $this->user_id, $owned->get_order_key() ) );
		$this->assertSame( $refused, $this->claims()->claim_by_key( $this->user_id, 'wc_order_unknown' ) );
		$this->assertSame( 0, wc_get_order( $order->get_id() )->get_customer_id() );
		$this->assertSame( 1, wc_get_order( $owned->get_id() )->get_customer_id() );
	}

	public function test_the_order_page_line_promises_what_the_claim_pays() {
		$order = $this->guest_order( 40, 'completed' );
		$html  = $this->order_page( $order );

		$this->claims()->claim_by_key( $this->user_id, $order->get_order_key() );

		$this->assertStringContainsString( 'to earn ' . SettingsHelper::points_text( $this->earned( $order )[0] ) . ' for this order', $html );
		$this->assertStringContainsString( $order->get_order_key(), $html );
		$this->assertSame( '', $this->order_page( $order ), 'the order has a customer now' );
	}

	public function test_the_line_hides_when_the_order_cannot_earn() {
		$this->assertSame( '', $this->order_page( $this->guest_order( 40, 'cancelled' ) ), 'cancelled' );
		$this->assertSame( '', $this->order_page( $this->guest_order( 0, 'completed' ) ), 'zero points' );

		SettingsHelper::update_settings( [ 'guest_order_days' => 30 ] );
		$this->assertSame( '', $this->order_page( $this->guest_order( 40, 'completed', 31 ) ), 'too old' );

		$order = $this->guest_order( 40, 'completed' );
		$this->assertNotSame( '', $this->order_page( $order ) );
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->assertSame( '', $this->order_page( $order ), 'program off' );
	}

	/**
	 * @dataProvider customer_emails
	 */
	public function test_the_customer_emails_carry_the_line_once( string $class, string $type ) {
		$this->restore_mailer_hooks();
		$email             = WC()->mailer()->get_emails()[ $class ];
		$email->object     = $this->guest_order( 40, 'processing' );
		$email->email_type = $type;
		GuestOrderInvite::on_email_sent();
		$body = 'plain' === $type ? $email->get_content_plain() : $email->get_content_html();

		$this->assertSame( 1, substr_count( $body, 'for this order.' ) );
		$this->assertSame( 1, substr_count( $body, $email->object->get_order_key() ) );
	}

	public function customer_emails(): array {
		return [
			'processing'       => [ 'WC_Email_Customer_Processing_Order', 'html' ],
			'processing plain' => [ 'WC_Email_Customer_Processing_Order', 'plain' ],
			'completed'        => [ 'WC_Email_Customer_Completed_Order', 'html' ],
		];
	}

	public function test_the_shop_managers_email_never_carries_the_line() {
		$this->restore_mailer_hooks();
		$email         = WC()->mailer()->get_emails()['WC_Email_New_Order'];
		$email->object = $this->guest_order( 40, 'processing' );
		GuestOrderInvite::on_email_sent();

		$html = $email->get_content_html();

		$this->assertStringContainsString( (string) $email->object->get_order_number(), $html );
		$this->assertStringNotContainsString( 'yayloyalty_claim', $html );
	}

	public function test_a_yaymail_design_carries_the_line_once() {
		$email = WC()->mailer()->get_emails()['WC_Email_Customer_Processing_Order'];
		$order = $this->guest_order( 40, 'processing' );
		$args  = [ 'render_data' => [ 'order' => $order, 'email' => $email ] ];
		GuestOrderInvite::on_email_sent();

		$layout = GuestOrderInvite::add_to_yaymail( '<table></table>', [], $args );
		ob_start();
		do_action( 'woocommerce_email_after_order_table', $order, false, false, $email );

		$this->assertStringStartsWith( '<table></table>', $layout );
		$this->assertSame( 1, substr_count( $layout, $order->get_order_key() ) );
		$this->assertStringNotContainsString( 'yayloyalty_claim', ob_get_clean() );
		$this->assertSame( '<table></table>', GuestOrderInvite::add_to_yaymail( '<table></table>', [], [ 'render_data' => [ 'is_sample' => true ] ] ) );
	}

	public function test_a_refunded_linked_order_is_not_the_customers_history() {
		$order = $this->guest_order( 40, 'completed' );
		wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => 40 ] );
		$this->assertSame( 'refunded', wc_get_order( $order->get_id() )->get_status() );

		wc_update_new_customer_past_orders( $this->user_id );

		$this->assertSame( $this->user_id, wc_get_order( $order->get_id() )->get_customer_id() );
		$this->assertSame( [], AccountClaimOrder::claimed( $this->user_id ) );
	}

	public function test_linked_orders_count_toward_the_daily_limit_on_the_day_they_completed() {
		$orders = [ $this->guest_order( 40, 'completed', 3 ), $this->guest_order( 40, 'completed', 3 ), $this->guest_order( 40, 'completed', 2 ) ];
		$full   = EarningService::build()->estimate_for_guest( $orders[0] );
		SettingsHelper::update_settings( [ 'max_points_per_day' => $full ] );
		$today = EarningService::points_left_today( $this->user_id );

		wc_update_new_customer_past_orders( $this->user_id );

		$earned = array_map( fn( \WC_Order $order ): array => $this->earned( $order ), $orders );
		sort( $earned );
		// Two completed on one day share its limit; the third has its own, and today keeps all of it.
		$this->assertSame( [ [], [ $full ], [ $full ] ], $earned );
		$this->assertSame( [ $full ], $this->earned( $orders[2] ) );
		$this->assertSame( $today, EarningService::points_left_today( $this->user_id ) );
	}

	public function test_linking_past_orders_sends_no_email_per_order_and_a_claim_sends_one() {
		$this->guest_order( 40, 'completed' );
		$this->guest_order( 40, 'completed' );
		$before = did_action( Emails::POINTS_EARNED_ACTION );

		wc_update_new_customer_past_orders( $this->user_id );
		$this->assertCount( 2, AccountClaimOrder::claimed( $this->user_id ) );
		$this->assertSame( $before, did_action( Emails::POINTS_EARNED_ACTION ) );

		$this->claims()->claim_by_key( $this->user_id, $this->guest_order( 40, 'completed' )->get_order_key() );
		$this->assertGreaterThan( $before, did_action( Emails::POINTS_EARNED_ACTION ) );
	}

	public function test_an_order_linked_while_the_program_is_off_earns_when_claimed_later() {
		$order    = $this->guest_order( 40, 'completed' );
		$expected = EarningService::build()->estimate_for_guest( $order );
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		wc_update_new_customer_past_orders( $this->user_id );
		$this->assertSame( [], $this->earned( $order ) );
		SettingsHelper::update_settings( [ 'enabled' => true ] );

		$first  = $this->claims()->claim_by_key( $this->user_id, $order->get_order_key() );
		$second = $this->claims()->claim_by_key( $this->user_id, $order->get_order_key() );

		$this->assertSame( 'success', $first['type'] );
		$this->assertSame( 'error', $second['type'] );
		$this->assertSame( [ $expected ], $this->earned( $order ) );
	}

	public function test_the_customers_own_order_that_earned_nothing_cannot_be_claimed() {
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$order = $this->guest_order( 40, 'pending' );
		$order->set_customer_id( $this->user_id );
		$order->save();
		$order->update_status( 'completed' );
		SettingsHelper::update_settings( [ 'enabled' => true ] );

		$this->assertSame( 'error', $this->claims()->claim_by_key( $this->user_id, $order->get_order_key() )['type'] );
		$this->assertSame( [], $this->earned( $order ) );
	}

	public function test_the_promise_stays_within_the_daily_limit() {
		$order = $this->guest_order( 100, 'processing' );
		$full  = EarningService::build()->estimate_for_guest( $order );
		SettingsHelper::update_settings( [ 'max_points_per_day' => $full - 1 ] );

		$this->assertSame( $full - 1, EarningService::build()->estimate_for_guest( $order ) );
	}

	/** @dataProvider customer_conditions */
	public function test_the_promise_reads_campaign_conditions_as_a_new_account( array $condition, int $expected ) {
		global $wpdb;
		$campaigns = new CampaignRepository();
		$config    = $campaigns->find_by_slug( CampaignRepository::DEFAULT_PURCHASE_SLUG )->get_config();
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'yayloyalty_campaigns' );
		$now = Dates::now();
		$campaigns->insert( new Campaign( null, 'Purchase', 'purchase-' . wp_rand(), CampaignTrigger::PURCHASE, Status::ACTIVE, 0, $config, [ $condition ], null, null, false, null, $now, $now ) );

		$this->assertSame( $expected > 0, EarningService::build()->estimate_for_guest( $this->guest_order( 40, 'processing' ) ) > 0 );
	}

	public static function customer_conditions(): array {
		return [
			'for customers'           => [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'customer' ] ], 1 ],
			'for all but wholesale'   => [ [ 'type' => 'user_role', 'operator' => 'not_in', 'value' => [ 'wholesale' ] ], 1 ],
			'for wholesale'           => [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'wholesale' ] ], 0 ],
			// A returning customer may not be new, so their history is never promised on.
			'for a first order'       => [ [ 'type' => 'order_count', 'operator' => 'eq', 'value' => 0 ], 0 ],
		];
	}

	public function test_signup_points_leave_a_new_accounts_order_its_daily_limit() {
		SettingsHelper::update_settings( [ 'max_points_per_day' => 100 ] );
		$order    = $this->guest_order( 40, 'completed', 0, 'fresh-buyer@example.com' );
		$expected = EarningService::build()->estimate_for_guest( $order );

		// No current user: a self-registration, which pays the seeded 100 signup points.
		$user_id = wc_create_new_customer( 'fresh-buyer@example.com', '', 'a-long-Password-1' );
		$this->assertSame( 0, EarningService::points_left_today( $user_id ) );
		$this->claims()->claim_by_key( $user_id, $order->get_order_key() );
		$own = wc_create_order( [ 'customer_id' => $user_id ] );
		$own->add_product( current( $order->get_items() )->get_product() );
		$own->calculate_totals();
		$own->update_status( 'completed' );

		$this->assertSame( [ $expected ], $this->earned( $order ) );
		$this->assertSame( [], $this->earned( $own ) );
	}

	public function test_an_order_staff_give_a_customer_earns_unless_too_old() {
		SettingsHelper::update_settings( [ 'guest_order_days' => 30 ] );
		$recent = $this->guest_order( 40, 'completed' );
		$old    = $this->guest_order( 40, 'completed', 40 );
		$left   = $this->guest_order( 40, 'completed' );

		$this->staff_save( $recent, $this->user_id );
		$this->staff_save( $recent, $this->user_id );
		$this->staff_save( $old, $this->user_id );
		$this->staff_save( $left, 0 );

		$this->assertCount( 1, $this->earned( $recent ) );
		$this->assertSame( [ $recent->get_id() ], AccountClaimOrder::claimed( $this->user_id ) );
		$this->assertSame( [], $this->earned( $old ) );
		$this->assertTrue( GuestOrders::never_earns( wc_get_order( $old->get_id() ) ) );
		$this->assertSame( [], $this->earned( $left ) );
	}

	/**
	 * @group P-35
	 * @testWith ["processing"]
	 *           ["on-hold"]
	 */
	public function test_an_old_failed_order_staff_give_a_customer_and_reopen_leaves_no_pending( string $status ) {
		SettingsHelper::update_settings( [ 'guest_order_days' => 30 ] );
		$old = $this->guest_order( 40, 'failed', 40 );

		$this->staff_save( $old, $this->user_id, $status );

		$this->assertTrue( GuestOrders::never_earns( wc_get_order( $old->get_id() ) ) );
		$this->assertSame( 0, ( new CustomerRepository() )->find_by_user_id( $this->user_id )->get_pending_points() );
	}

	public function test_a_new_order_staff_create_for_a_customer_is_no_guest_order() {
		$order = $this->guest_order( 40, 'pending' );
		$order->set_status( 'auto-draft' );
		$order->save();

		$this->staff_save( $order, $this->user_id, 'on-hold' );

		$this->assertSame( [], AccountClaimOrder::claimed( $this->user_id ) );
	}

	public function test_no_line_without_a_my_account_page() {
		$order = $this->guest_order( 40, 'completed' );
		$this->assertNotSame( '', $this->order_page( $order ) );

		wp_trash_post( (int) get_option( 'woocommerce_myaccount_page_id' ) );
		$this->assertSame( '', $this->order_page( $order ) );

		update_option( 'woocommerce_myaccount_page_id', 0 );
		$this->assertSame( '', $this->order_page( $order ) );
	}

	/** As the order's edit screen saves it, WooCommerce's own step being at priority 40. */
	private function staff_save( \WC_Order $order, int $customer_id, string $status = '' ): void {
		$save = static function ( $order_id ) use ( $customer_id, $status ): void {
			$saved = wc_get_order( $order_id );
			$saved->set_customer_id( $customer_id );
			if ( '' !== $status ) {
				$saved->set_status( $status );
			}
			$saved->save();
		};

		remove_all_actions( 'woocommerce_process_shop_order_meta', 40 );
		add_action( 'woocommerce_process_shop_order_meta', $save, 40 );
		do_action( 'woocommerce_process_shop_order_meta', $order->get_id(), $order );
		remove_action( 'woocommerce_process_shop_order_meta', $save, 40 );
	}

	/** The mailer outlives the hooks each test resets, so its order table is printed only in the first test that builds it. */
	private function restore_mailer_hooks(): void {
		if ( ! has_action( 'woocommerce_email_order_details', [ WC()->mailer(), 'order_details' ] ) ) {
			add_action( 'woocommerce_email_order_details', [ WC()->mailer(), 'order_details' ], 10, 4 );
		}
	}

	/** A guest's order of one $total line, placed $days_ago store days ago. */
	private function guest_order( float $total, string $status, int $days_ago = 0, string $email = self::EMAIL ): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $total );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => 0 ] );
		$order->add_product( $product );
		$order->set_billing_email( $email );
		$order->set_date_created( time() - $days_ago * DAY_IN_SECONDS );
		$order->calculate_totals();
		$order->save();

		if ( 'pending' !== $status ) {
			$order->update_status( $status );
		}

		$order = wc_get_order( $order->get_id() );

		if ( $days_ago > 0 && 'completed' === $status ) {
			$order->set_date_completed( time() - $days_ago * DAY_IN_SECONDS );
			$order->save();
		}

		return $order;
	}

	/** @return int[] The order's own purchase points, one per ledger row. */
	private function earned( \WC_Order $order ): array {
		$rows = array_filter( ( new LedgerRepository() )->earn_rows_for_order( $order->get_id() ), static fn( LedgerEntry $row ): bool => LedgerSource::ORDER === $row->get_source() && false !== strpos( (string) $row->get_idempotency_key(), CampaignTrigger::PURCHASE ) );

		return array_values( array_map( static fn( LedgerEntry $row ): int => $row->get_points(), $rows ) );
	}

	private function order_page( \WC_Order $order ): string {
		ob_start();
		GuestOrderInvite::render_on_order_page( $order->get_id() );

		return trim( (string) ob_get_clean() );
	}

	/** Built as YayLoyalty::register_earning_listeners() builds it. */
	private function claims(): AccountClaimOrder {
		$ledger   = new LedgerRepository();
		$pending  = new PendingPoints( new CustomerRepository() );
		$reversal = Reversal::build();
		$orders   = new OrderListener( EarningService::build(), $pending, $ledger, new OrderReversalListener( $pending, $reversal, RedemptionService::build( new SessionIntent() )->reversal() ) );

		return new AccountClaimOrder( new GuestOrders( $orders, $ledger ), $ledger );
	}
}
