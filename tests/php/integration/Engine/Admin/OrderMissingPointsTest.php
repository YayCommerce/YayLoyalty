<?php
namespace YayTests\Integration\Engine\Admin;

use WP_UnitTestCase;
use YayLoyalty\Engine\Admin\OrderMissingPoints;
use YayLoyalty\Repositories\LedgerRepository;

/**
 * The Orders list's points column reads the ids of whatever WooCommerce's queries return, refunds included.
 *
 * @group B-13
 */
final class OrderMissingPointsTest extends WP_UnitTestCase {

	public function test_results_holding_a_refund_raise_no_warning() {
		$order = wc_create_order();
		$order->set_total( '50' );
		$order->save();

		$refund = wc_create_refund(
			[
				'order_id' => $order->get_id(),
				'amount'   => '10',
			]
		);

		// The list the column gates on, only after the order is stored: the test site keeps orders as posts.
		add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', static fn() => 'yes' );
		require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		set_current_screen( wc_get_page_screen_id( 'shop-order' ) );

		$results = [ $order, $refund ];

		$this->assertSame( $results, ( new OrderMissingPoints( new LedgerRepository() ) )->prime_from_results( $results ) );
	}
}
