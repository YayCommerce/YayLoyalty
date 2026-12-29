<?php
namespace YayTests\Integration\Engine\Earning;

use WP_UnitTestCase;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CustomerRepository;

/**
 * The pending points of an order refunded before it is completed. The seeded purchase campaign pays 1 point per $1.
 *
 * @group B-24
 */
final class RefundedPendingTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	/** @var int */
	private $order_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'max_points_per_day' => null ] );
		// As staff, so creating the customer earns no signup points.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );

		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$order->add_product( $this->product( '100' ) );
		$order->add_product( $this->product( '40' ) );
		$order->calculate_totals();
		$order->update_status( 'on-hold' );
		$order->update_status( 'processing' );
		$this->order_id = $order->get_id();
		$this->assertSame( [ 140, 0 ], $this->points() );
	}

	public function test_a_partial_refund_leaves_the_points_the_order_will_award() {
		$this->refund( 1, 40 );
		$this->assertSame( [ 100, 0 ], $this->points() );

		wc_get_order( $this->order_id )->update_status( 'completed' );
		$this->assertSame( [ 0, 100 ], $this->points() );
	}

	public function test_a_deleted_refund_puts_them_back() {
		$refund_id = $this->refund( 1, 40 );
		wc_get_order( $refund_id )->delete( true );
		do_action( 'woocommerce_refund_deleted', $refund_id, $this->order_id );

		$this->assertSame( [ 140, 0 ], $this->points() );
	}

	public function test_a_deleted_refund_of_every_line_puts_them_back() {
		$order    = wc_get_order( $this->order_id );
		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_total( '10' );
		$order->add_item( $shipping );
		$order->calculate_totals();

		$this->refund( 0, 100 );
		$refund_id = $this->refund( 1, 40 );
		$this->assertSame( 'processing', wc_get_order( $this->order_id )->get_status() );
		$this->assertSame( [ 0, 0 ], $this->points() );

		wc_get_order( $refund_id )->delete( true );
		do_action( 'woocommerce_refund_deleted', $refund_id, $this->order_id );

		$this->assertSame( [ 40, 0 ], $this->points() );
	}

	public function test_a_refund_while_the_program_is_off_keeps_them() {
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->refund( 1, 40 );

		$this->assertSame( [ 140, 0 ], $this->points() );
	}

	public function test_a_full_refund_leaves_none() {
		$this->refund( 0, 100 );
		$this->refund( 1, 40 );

		$this->assertSame( 'refunded', wc_get_order( $this->order_id )->get_status() );
		$this->assertSame( [ 0, 0 ], $this->points() );
	}

	public function test_a_refund_after_completion_stages_nothing() {
		wc_get_order( $this->order_id )->update_status( 'completed' );
		$this->refund( 1, 40 );

		$this->assertSame( [ 0, 100 ], $this->points() );
	}

	private function product( string $price ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( $price );
		$product->save();

		return $product;
	}

	/** Refunds the order's line at $index in full. */
	private function refund( int $index, float $amount ): int {
		$item_id = array_keys( wc_get_order( $this->order_id )->get_items() )[ $index ];

		return wc_create_refund(
			[
				'order_id'   => $this->order_id,
				'amount'     => $amount,
				'line_items' => [
					$item_id => [
						'qty'          => 1,
						'refund_total' => $amount,
					],
				],
			]
		)->get_id();
	}

	/** @return int[] The customer's pending points and balance. */
	private function points(): array {
		$customer = ( new CustomerRepository() )->find_by_user_id( $this->user_id );

		return [ $customer->get_pending_points(), $customer->get_balance() ];
	}
}
