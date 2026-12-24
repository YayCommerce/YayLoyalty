<?php
namespace YayTests\Integration\Engine\Earning;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;

/**
 * A failed payment takes the order's pending points back, and they count again only if the order comes back unearned.
 * The seeded purchase campaign pays 1 point per $1.
 *
 * @group P-35
 */
final class FailedOrderPendingTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'max_points_per_day' => null ] );
		// As staff, so creating the customer earns no signup points.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	public function test_a_retry_with_a_new_order_is_not_counted_twice() {
		$failed = $this->order( 50 );
		$this->assertSame( 50, $this->pending() );

		$this->move( $failed, 'failed' );
		$this->assertSame( 0, $this->pending() );

		$this->order( 50 );
		$this->assertSame( 50, $this->pending() );
	}

	/** @dataProvider ways_back */
	public function test_an_order_that_comes_back_is_pending_again_and_earns_once( string $status ) {
		$order = $this->order( 50 );
		$this->move( $order, 'failed', $status );
		$this->assertSame( 50, $this->pending() );

		$this->move( $order, 'completed' );
		$this->assertSame( 0, $this->pending() );
		$this->assertSame( [ 50 ], $this->rows( $order ) );
	}

	/** @dataProvider ways_back */
	public function test_failing_twice_counts_the_order_once( string $status ) {
		$order = $this->order( 50 );
		$this->move( $order, 'failed', $status, 'failed' );
		$this->assertSame( 0, $this->pending() );

		$this->move( $order, $status );
		$this->assertSame( 50, $this->pending() );
	}

	/**
	 * Failed to Completed leaves no release flag, so only the earn row tells that the order is done.
	 *
	 * @dataProvider ways_back
	 */
	public function test_an_order_that_earned_after_failing_is_never_pending_again( string $status ) {
		$order = $this->order( 50 );
		$this->move( $order, 'failed', 'completed', 'failed', $status );

		$this->assertSame( 0, $this->pending() );
		$this->assertSame( 0, PendingPoints::unreleased( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( [ 50 ], $this->rows( $order ) );
	}

	/** @dataProvider ways_back */
	public function test_an_order_that_earned_then_failed_is_never_pending_again( string $status ) {
		$order = $this->order( 50 );
		$this->move( $order, 'completed', 'failed', $status );

		$this->assertSame( 0, $this->pending() );
		$this->assertSame( [ 50 ], $this->rows( $order ) );
	}

	public static function ways_back(): array {
		return [
			'processing' => [ 'processing' ],
			'on hold'    => [ 'on-hold' ],
			'pending'    => [ 'pending' ],
		];
	}

	public function test_an_order_changed_while_failed_stages_its_new_figure() {
		$order = $this->order( 50 );
		$this->move( $order, 'failed' );

		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[0];
		$item->set_subtotal( '30' );
		$item->set_total( '30' );
		$item->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_total( '30' );
		$order->save();
		$this->move( $order, 'processing' );

		$this->assertSame( 30, $this->pending() );
	}

	/** @dataProvider final_releases */
	public function test_other_releases_stay_final( string $status ) {
		$order = $this->order( 50 );
		$this->move( $order, $status );
		$this->assertSame( 0, $this->pending() );

		$this->move( $order, 'pending' );
		$this->assertSame( 0, $this->pending() );
	}

	public static function final_releases(): array {
		return [
			'cancelled' => [ 'cancelled' ],
			'refunded'  => [ 'refunded' ],
			'trash'     => [ 'trash' ],
		];
	}

	/**
	 * A fraud check or an auto-complete plugin moves the order on before OrderListener hears of `processing`.
	 *
	 * @testWith ["cancelled"]
	 *           ["completed"]
	 */
	public function test_an_order_another_plugin_moves_on_at_processing_keeps_no_pending( string $status ) {
		$order = $this->order( 50 );
		$this->move( $order, 'failed' );
		// Nothing is awarded, so no earn row stops the staging either.
		add_filter( 'yayloyalty_award_points', '__return_zero' );
		add_action( 'woocommerce_order_status_processing', static fn( $id ) => wc_get_order( $id )->update_status( $status ) );

		$this->move( $order, 'processing' );

		$this->assertSame( $status, wc_get_order( $order->get_id() )->get_status() );
		$this->assertSame( [], $this->rows( $order ) );
		$this->assertSame( 0, $this->pending() );
	}

	/** A guest order stages nothing until it has an account. */
	public function test_a_failed_guest_order_is_pending_once_its_new_owner_pays() {
		$order = $this->order( 50, 0 );
		$this->move( $order, 'failed' );
		$this->assertSame( 0, PendingPoints::unreleased( wc_get_order( $order->get_id() ) ) );

		$claimed = wc_get_order( $order->get_id() );
		$claimed->set_customer_id( $this->user_id );
		$claimed->save();
		$this->move( $order, 'processing' );

		$this->assertSame( 50, $this->pending() );
	}

	/** An order placed and waiting for payment. */
	private function order( float $price, ?int $user_id = null ): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $price );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $user_id ?? $this->user_id, 'status' => 'checkout-draft' ] );
		$order->add_product( $product );
		$order->set_total( (string) $price );
		$order->save();
		$this->move( $order, 'pending' );

		return $order;
	}

	/** Each status through a fresh read, as separate requests would. */
	private function move( \WC_Order $order, string ...$statuses ): void {
		foreach ( $statuses as $status ) {
			wc_get_order( $order->get_id() )->update_status( $status );
		}
	}

	private function pending(): int {
		$customer = ( new CustomerRepository() )->find_by_user_id( $this->user_id );

		return null === $customer ? 0 : $customer->get_pending_points();
	}

	/** @return int[] */
	private function rows( \WC_Order $order ): array {
		return array_map( static fn( $row ): int => $row->get_points(), array_values( ( new LedgerRepository() )->earn_rows_for_order( $order->get_id() ) ) );
	}
}
