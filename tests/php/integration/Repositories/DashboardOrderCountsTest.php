<?php
namespace YayTests\Integration\Repositories;

use WP_UnitTestCase;
use YayLoyalty\Repositories\DashboardRepository;

/**
 * The dashboard's order counts hold orders only, never refunds.
 *
 * @group B-9
 */
final class DashboardOrderCountsTest extends WP_UnitTestCase {

	public function test_refunds_are_not_counted_as_orders() {
		$this->completed_order( true );
		$this->completed_order( false );

		$repository = new DashboardRepository();
		$from       = time() - HOUR_IN_SECONDS;
		$to         = time() + HOUR_IN_SECONDS;

		$this->assertSame( 2, $repository->count_orders( $from, $to ) );
		$this->assertSame( 2, $repository->count_paid_orders( $from, $to ) );
	}

	private function completed_order( bool $refunded ): void {
		$order = wc_create_order();
		$order->set_total( '50' );
		$order->set_status( 'completed' );
		$order->save();

		if ( $refunded ) {
			wc_create_refund(
				[
					'order_id' => $order->get_id(),
					'amount'   => '10',
				]
			);
		}
	}
}
