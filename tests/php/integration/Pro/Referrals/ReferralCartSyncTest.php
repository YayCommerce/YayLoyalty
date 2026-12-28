<?php
namespace YayTests\Integration\Pro\Referrals;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use WP_UnitTestCase;
use YayLoyalty\Pro\Referrals\ReferralAttribution;
use YayLoyalty\Pro\Referrals\ReferralCoupon;
use YayLoyalty\Pro\Referrals\ReferralSettings;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;
use YayLoyalty\Utils\WooOrders;

require_once dirname( __DIR__, 2 ) . '/Integrations/Subscriptions/wcs-recurring-cart-stub.php';

/**
 * The friend's discount stays off only when the friend removed it, not when an individual-use coupon displaced it.
 *
 * @group P-6
 */
final class ReferralCartSyncTest extends WP_UnitTestCase {

	/** @var string */
	private $code;

	/** @var string */
	private $solo;

	/** @var int */
	private $referral_id;

	public function set_up() {
		parent::set_up();
		global $wpdb;

		update_option( ReferralSettings::OPTION, [ 'enabled' => true ] );
		$wpdb->query( 'DELETE FROM `' . esc_sql( Table::name( 'referrals' ) ) . '`' ); // phpcs:ignore WordPress.DB

		$friend     = self::factory()->user->create( [ 'role' => 'customer' ] );
		$id         = ( new ReferralRepository() )->insert_pending(
			self::factory()->user->create( [ 'role' => 'customer' ] ),
			$friend,
			'TESTREF1',
			[
				'discount_type'   => 'fixed',
				'discount_amount' => '10',
				'min_order'       => '0',
			],
			Dates::offset( 30 * DAY_IN_SECONDS )
		);
		$this->code        = ReferralCoupon::code_for( $id );
		$this->referral_id = $id;

		wp_set_current_user( $friend );
		wc_load_cart();
		WC()->session->set( 'yayloyalty_referral_declined', null );
		WC()->cart->empty_cart();

		$product = new \WC_Product_Simple();
		$product->set_regular_price( '60' );
		$product->save();
		WC()->cart->add_to_cart( $product->get_id() );
		WC()->cart->calculate_totals();

		$solo = new \WC_Coupon();
		$solo->set_code( 'solo-' . wp_rand() );
		$solo->set_amount( 2 );
		$solo->set_individual_use( true );
		$solo->save();
		$this->solo = $solo->get_code();
	}

	public function test_an_individual_use_coupon_displaces_the_discount_until_it_is_removed() {
		$this->assertContains( $this->code, WC()->cart->get_applied_coupons() );

		WC()->cart->apply_coupon( $this->solo );
		WC()->cart->calculate_totals();

		$this->assertNotContains( $this->code, WC()->cart->get_applied_coupons() );

		WC()->cart->remove_coupon( $this->solo );
		WC()->cart->calculate_totals();

		$this->assertContains( $this->code, WC()->cart->get_applied_coupons() );
	}

	public function test_the_friend_removing_it_keeps_it_off() {
		WC()->cart->remove_coupon( $this->code );
		WC()->cart->calculate_totals();

		$this->assertNotContains( $this->code, WC()->cart->get_applied_coupons() );
	}

	/**
	 * @group P-17
	 */
	public function test_a_new_session_brings_the_removed_discount_back() {
		WC()->cart->remove_coupon( $this->code );
		WC()->cart->calculate_totals();
		$items = array_column( WC()->cart->get_cart(), 'product_id' );

		WC()->session->forget_session();
		WC()->cart->add_to_cart( $items[0] );
		WC()->cart->calculate_totals();

		$this->assertContains( $this->code, WC()->cart->get_applied_coupons() );
	}

	/**
	 * @group B-2
	 */
	public function test_removing_all_coupons_through_the_store_api_keeps_it_off() {
		$this->assertSame( 200, $this->remove_all_coupons()->get_status() );
		$this->assertNotContains( $this->code, WC()->cart->get_applied_coupons() );
	}

	/**
	 * @group B-2
	 */
	public function test_removing_all_coupons_brings_back_a_discount_an_individual_use_coupon_displaced() {
		WC()->cart->apply_coupon( $this->solo );
		WC()->cart->calculate_totals();
		$this->assertNotContains( $this->code, WC()->cart->get_applied_coupons() );

		$this->assertSame( 200, $this->remove_all_coupons()->get_status() );
		$this->assertContains( $this->code, WC()->cart->get_applied_coupons() );
	}

	/**
	 * @group B-21
	 */
	public function test_the_discount_stays_on_a_cart_with_a_subscription_and_off_its_renewals() {
		\WC_Subscriptions_Cart::attach();
		WC()->cart->calculate_totals();
		WC()->cart->calculate_totals();

		$this->assertContains( $this->code, WC()->cart->get_applied_coupons() );
		$this->assertSame( 50.0, (float) WC()->cart->get_total( 'edit' ) );
		$this->assertSame( 60.0, (float) \WC_Subscriptions_Cart::$recurring_cart->get_total( 'edit' ) );
	}

	private function remove_all_coupons(): \WP_REST_Response {
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		$response = rest_get_server()->dispatch( new \WP_REST_Request( 'DELETE', '/wc/store/v1/cart/coupons' ) );
		remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		WC()->cart->calculate_totals();

		return $response;
	}

	public function test_block_checkout_gives_a_friend_who_signed_up_in_it_the_discount_before_payment() {
		do_action( ReferralAttribution::CREATED_ACTION, $this->referral_id, get_current_user_id() );
		$order = $this->signup_order();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$this->assertContains( $this->code, $order->get_coupon_codes() );
		$this->assertEquals( 50, (float) wc_get_order( $order->get_id() )->get_total() );
	}

	public function test_block_checkout_leaves_a_returning_friends_order_alone() {
		$order = $this->signup_order();

		do_action( 'woocommerce_store_api_checkout_order_processed', $order );

		$this->assertNotContains( $this->code, $order->get_coupon_codes() );
	}

	private function signup_order(): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '60' );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => get_current_user_id() ] );
		$order->add_product( $product, 1 );
		$order->calculate_totals();
		$order->set_status( 'pending' );
		$order->save();

		return $order;
	}

	/**
	 * @group P-44
	 * @dataProvider unpaid_order_ends
	 */
	public function test_an_unpaid_order_holds_the_discount_until_it_ends( bool $is_hpos, string $end ) {
		$this->use_storage( $is_hpos );
		$order = $this->leave_unpaid();
		WC()->cart->add_to_cart( $this->product()->get_id() );
		$this->assert_discount( false );

		if ( 'trash' === $end ) {
			$order->delete( false );
		} else {
			$order->update_status( $end );
		}

		$this->assert_discount( true );
	}

	public function unpaid_order_ends(): array {
		return [
			'cancelled, order posts'  => [ false, 'cancelled' ],
			'failed, order posts'     => [ false, 'failed' ],
			'trashed, order posts'    => [ false, 'trash' ],
			'cancelled, order tables' => [ true, 'cancelled' ],
			'failed, order tables'    => [ true, 'failed' ],
			'trashed, order tables'   => [ true, 'trash' ],
		];
	}

	/**
	 * @group P-44
	 */
	public function test_an_abandoned_draft_never_holds_the_discount() {
		$order = $this->leave_unpaid();
		$order->set_status( 'checkout-draft' );
		$order->save();
		WC()->cart->add_to_cart( $this->product()->get_id() );

		$this->assert_discount( true );
	}

	/**
	 * @group P-44
	 */
	public function test_a_refunded_order_keeps_the_use() {
		$this->leave_unpaid()->update_status( 'refunded' );

		$this->assert_discount( false );
	}

	/**
	 * @group P-44
	 */
	public function test_an_unpaid_order_without_the_discount_holds_nothing() {
		$order = $this->leave_unpaid();
		$order->remove_coupon( $this->code );
		WC()->cart->add_to_cart( $this->product()->get_id() );

		$this->assert_discount( true );
	}

	/**
	 * @group P-44
	 * @dataProvider session_keys
	 */
	public function test_the_same_cart_tried_again_keeps_the_discount( string $session_key ) {
		$this->leave_unpaid( $session_key );
		$this->assert_discount( true );

		$key = array_key_first( WC()->cart->get_cart() );
		WC()->cart->set_quantity( $key, 2 );
		$this->assert_discount( false );

		WC()->cart->set_quantity( $key, 1 );
		$this->reopen_order( $session_key );
		$this->assert_discount( true );
	}

	public function session_keys(): array {
		return [
			'classic checkout' => [ 'order_awaiting_payment' ],
			'block checkout'   => [ 'store_api_draft_order' ],
		];
	}

	/**
	 * @group P-44
	 */
	public function test_the_same_cart_in_another_session_gets_no_discount() {
		$this->leave_unpaid();
		WC()->session->set( 'order_awaiting_payment', null );

		$this->assert_discount( false );
	}

	/**
	 * @group P-44
	 */
	public function test_another_variation_is_another_cart() {
		list( $parent, $red, $blue ) = $this->variations();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $parent, 1, $red, [ 'attribute_color' => 'red' ] );
		$this->leave_unpaid();
		$this->assert_discount( true );

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $parent, 1, $blue, [ 'attribute_color' => 'blue' ] );
		$this->reopen_order();
		$this->assert_discount( false );

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $parent, 1, $red, [ 'attribute_color' => 'red' ] );
		$this->reopen_order();
		$this->assert_discount( true );
	}

	/**
	 * @group P-44
	 */
	public function test_a_product_split_over_two_lines_is_the_same_cart() {
		$product = $this->product()->get_id();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product, 2 );
		$this->leave_unpaid();

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product, 1, 0, [], [ 'engraving' => 'A' ] );
		WC()->cart->add_to_cart( $product, 1, 0, [], [ 'engraving' => 'B' ] );
		$this->reopen_order();

		$this->assertCount( 2, WC()->cart->get_cart() );
		$this->assert_discount( true );
	}

	/**
	 * @group P-44
	 */
	public function test_a_guest_with_the_friends_email_gets_no_discount() {
		$email = wp_get_current_user()->user_email;
		wp_set_current_user( 0 );
		WC()->customer->set_billing_email( $email );

		$this->assert_discount( false );
	}

	/**
	 * @group P-44
	 */
	public function test_the_notice_names_the_unpaid_order_and_links_to_it() {
		$order = $this->leave_unpaid();
		$this->assertSame( '', $this->notice() );

		WC()->cart->add_to_cart( $this->product()->get_id() );
		WC()->cart->calculate_totals();
		$notice = $this->notice();

		$this->assertStringContainsString( 'order #' . $order->get_order_number() . ', which isn', $notice );
		$this->assertStringContainsString( esc_url( $order->get_view_order_url() ), $notice );

		foreach ( [ 'cart', 'checkout' ] as $block ) {
			$html = apply_filters( "render_block_woocommerce/$block", '<p>BLOCK</p>', [], null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own hook.
			$this->assertStringContainsString( 'order #' . $order->get_order_number() . ', which isn', $html );
			$this->assertStringEndsWith( '<p>BLOCK</p>', $html );
		}

		$this->assertSame( 0, wc_notice_count(), 'Nothing is queued for another page.' );

		$GLOBALS['wp']->query_vars['order-pay'] = $order->get_id();
		$html                                   = apply_filters( 'render_block_woocommerce/checkout', '<p>BLOCK</p>', [], null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own hook.
		unset( $GLOBALS['wp']->query_vars['order-pay'] );
		$this->assertSame( '<p>BLOCK</p>', $html, 'The Pay page is about another order.' );

		$order->update_status( 'cancelled' );
		$this->assertSame( '', $this->notice() );
	}

	/**
	 * @group P-44
	 * @dataProvider other_reasons
	 */
	public function test_no_notice_when_the_cart_gets_no_discount_anyway( string $reason ) {
		$order = $this->leave_unpaid();
		WC()->cart->add_to_cart( $this->product()->get_id() );
		WC()->cart->calculate_totals();
		$this->assertNotSame( '', $this->notice() );

		if ( 'declined' === $reason ) {
			WC()->session->set( 'yayloyalty_referral_declined', $this->referral_id );
		} elseif ( 'individual use' === $reason ) {
			WC()->cart->apply_coupon( $this->solo );
		} elseif ( 'under the minimum' === $reason ) {
			$this->set_minimum( '500' );
		} else {
			$order->update_status( $reason );
		}

		WC()->cart->calculate_totals();
		$this->assertSame( '', $this->notice() );
	}

	public function other_reasons(): array {
		return [
			'the friend removed it'         => [ 'declined' ],
			'an individual-use coupon'      => [ 'individual use' ],
			'a cart under the minimum'      => [ 'under the minimum' ],
			'an order refunded, not unpaid' => [ 'refunded' ],
			'an order awaiting a transfer'  => [ 'on-hold' ],
			'a paid order'                  => [ 'processing' ],
		];
	}

	/** The referral notice as the classic cart prints it. */
	private function notice(): string {
		ob_start();
		do_action( 'woocommerce_before_cart' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's own hook.
		$printed = (string) ob_get_clean();

		return false === strpos( $printed, 'Your referral discount is on order' ) ? '' : trim( $printed );
	}

	private function set_minimum( string $amount ): void {
		global $wpdb;

		$terms = [
			'discount_type'   => 'fixed',
			'discount_amount' => '10',
			'min_order'       => $amount,
		];
		$wpdb->update( Table::name( 'referrals' ), [ 'terms' => wp_json_encode( $terms ) ], [ 'id' => $this->referral_id ] ); // phpcs:ignore WordPress.DB
	}

	/** @var int */
	private $unpaid_id = 0;

	/** Checks the cart out and leaves at the payment page, as an off-site gateway does. */
	private function leave_unpaid( string $session_key = 'order_awaiting_payment' ): \WC_Order {
		$this->assert_discount( true );
		$this->unpaid_id = WC()->checkout()->create_order( [ 'payment_method' => '' ] );
		WC()->session->set( $session_key, $this->unpaid_id );
		$order = wc_get_order( $this->unpaid_id );
		$this->assertTrue( $order->has_status( 'pending' ) );
		$this->assertContains( $this->code, $order->get_coupon_codes() );

		return $order;
	}

	/** The session's order, which empty_cart() forgets, and so does an earlier test's empty cart that still listens. */
	private function reopen_order( string $session_key = 'order_awaiting_payment' ): void {
		WC()->session->set( $session_key, $this->unpaid_id );
	}

	private function assert_discount( bool $is_on ): void {
		WC()->cart->calculate_totals();
		$this->assertSame( $is_on, in_array( $this->code, WC()->cart->get_applied_coupons(), true ) );
	}

	private function product(): \WC_Product {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '60' );
		$product->save();

		return $product;
	}

	/** @return int[] A variable product, its red and its blue variation. */
	private function variations(): array {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'color' );
		$attribute->set_options( [ 'red', 'blue' ] );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_attributes( [ $attribute ] );
		$ids = [ $parent->save() ];

		foreach ( [ 'red', 'blue' ] as $color ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $ids[0] );
			$variation->set_attributes( [ 'color' => $color ] );
			$variation->set_regular_price( '60' );
			$ids[] = $variation->save();
		}

		return $ids;
	}

	private function use_storage( bool $is_hpos ): void {
		if ( $is_hpos ) {
			add_filter( 'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION, static fn() => 'yes' );
		}

		$this->assertSame( $is_hpos, WooOrders::is_hpos() );
	}
}
