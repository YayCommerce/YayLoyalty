<?php
namespace YayTests\Integration\Engine\Earning;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Privacy\PersonalDataEraser;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\WooOrders;

/**
 * An open order's pending points follow it from customer A to customer B. The seeded purchase campaign pays 1 point per $1.
 *
 * @group P-38
 */
final class MovedOrderPendingTest extends WP_UnitTestCase {

	/** @var int */
	private $a;

	/** @var int */
	private $b;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'max_points_per_day' => null ] );
		// As staff, so creating the customers earns no signup points.
		wp_set_current_user( 1 );
		$this->a = self::factory()->user->create( [ 'role' => 'customer', 'user_email' => 'a@example.test' ] );
		$this->b = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	/** @dataProvider storages */
	public function test_an_open_orders_points_move_with_it( bool $is_hpos, string $status ) {
		$this->use_storage( $is_hpos );
		$order = $this->order( $this->a, 100, $status );
		$this->assertSame( [ 100, 0 ], $this->pending() );

		$this->move( $order, $this->b );

		$this->assertSame( [ 0, 100 ], $this->pending() );
		$this->assertSame( 100, PendingPoints::unreleased( wc_get_order( $order ) ) );
	}

	public static function storages(): array {
		return [
			'posts, on hold'             => [ false, 'on-hold' ],
			'posts, processing'          => [ false, 'processing' ],
			'order tables, on hold'      => [ true, 'on-hold' ],
			'order tables, processing'   => [ true, 'processing' ],
		];
	}

	public function test_an_order_object_from_before_the_staging_moves_them_too() {
		$order = wc_create_order( [ 'customer_id' => $this->a ] );
		$order->add_product( $this->product( 100 ) );
		$order->calculate_totals();
		wc_get_order( $order->get_id() )->update_status( 'on-hold' );
		$this->assertSame( [ 100, 0 ], $this->pending() );

		$order->set_status( 'on-hold' );
		$order->set_customer_id( $this->b );
		$order->save();

		$this->assertSame( [ 0, 100 ], $this->pending() );
	}

	public function test_completing_the_moved_order_leaves_another_orders_points() {
		$moved = $this->order( $this->a, 100 );
		$this->order( $this->b, 30 );

		$this->move( $moved, $this->b );
		$this->assertSame( [ 0, 130 ], $this->pending() );
		wc_get_order( $moved )->update_status( 'completed' );

		$this->assertSame( [ 0, 30 ], $this->pending() );
		$this->assertSame( [ 0, 100 ], $this->balances() );
	}

	public function test_an_order_moved_to_a_guest_leaves_nothing_behind() {
		$order = $this->order( $this->a, 100 );

		$this->move( $order, 0 );
		$this->assertSame( [ 0, 0 ], $this->pending() );
		wc_get_order( $order )->update_status( 'completed' );

		$this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $order ) );
	}

	/**
	 * @testWith [false]
	 *           [true]
	 */
	public function test_moved_and_completed_in_one_save( bool $is_hpos ) {
		$this->use_storage( $is_hpos );
		$id    = $this->order( $this->a, 100 );
		$order = wc_get_order( $id );
		$order->set_customer_id( $this->b );
		$order->set_status( 'completed' );
		$order->save();

		$this->assertSame( [ 0, 0 ], $this->pending() );
		$this->assertSame( [ 0, 100 ], $this->balances() );
	}

	public function test_an_order_that_held_no_points_gets_them_for_its_new_customer() {
		$order = $this->order( $this->a, 100 );
		$this->move( $order, 0 );
		$this->assertSame( [ 0, 0 ], $this->pending() );

		$this->move( $order, $this->b );
		$this->assertSame( [ 0, 100 ], $this->pending() );

		wc_get_order( $order )->update_status( 'completed' );
		$this->assertSame( [ 0, 0 ], $this->pending() );
		$this->assertSame( [ 0, 100 ], $this->balances() );
	}

	public function test_an_order_in_another_plugins_status_keeps_its_points_when_it_moves() {
		register_post_status( 'wc-packing' );
		$packing = static fn( $statuses ) => $statuses + [ 'wc-packing' => 'Packing' ];
		add_filter( 'wc_order_statuses', $packing );
		$order = $this->order( $this->a, 100, 'packing' );
		$this->assertSame( 'packing', wc_get_order( $order )->get_status() );
		$this->assertSame( [ 100, 0 ], $this->pending() );

		$this->move( $order, $this->b );

		$this->assertSame( [ 0, 100 ], $this->pending() );
	}

	public function test_only_the_last_of_three_customers_holds_the_points() {
		$c     = self::factory()->user->create( [ 'role' => 'customer' ] );
		$order = $this->order( $this->a, 100 );

		$this->move( $order, $this->b );
		$this->move( $order, $c );

		for ( $i = 0; $i < 3; $i++ ) {
			$again = wc_get_order( $order );
			$again->set_billing_city( 'City ' . $i );
			$again->save();
		}

		$this->assertSame( [ 0, 0 ], $this->pending() );
		$this->assertSame( 100, $this->customer( $c )->get_pending_points() );
	}

	/**
	 * @testWith ["cancelled"]
	 *           ["failed"]
	 */
	public function test_a_moved_order_that_ends_leaves_nothing_pending( string $status ) {
		$order = $this->order( $this->a, 100 );
		$this->move( $order, $this->b );

		wc_get_order( $order )->update_status( $status );

		$this->assertSame( [ 0, 0 ], $this->pending() );
	}

	/** Its save bypassed WooCommerce's hooks, so nothing moved the points when the customer changed. */
	public function test_completing_an_order_moved_unseen_takes_the_points_off_the_customer_who_held_them() {
		$order = $this->order( $this->a, 100 );
		$this->order( $this->b, 30 );
		update_post_meta( $order, '_customer_user', $this->b );
		wp_cache_flush();

		wc_get_order( $order )->update_status( 'completed' );

		$this->assertSame( [ 0, 30 ], $this->pending() );
		$this->assertSame( [ 0, 100 ], $this->balances() );
	}

	/** The other customer's lock can't be had: the award must stand without it. */
	public function test_an_award_never_waits_for_the_customer_who_held_the_points() {
		global $wpdb;
		$order = $this->order( $this->a, 100 );
		update_post_meta( $order, '_customer_user', $this->b );
		wp_cache_flush();
		$busy   = $this->a;
		$refuse = static function ( $query ) use ( $busy ) {
			return false !== strpos( $query, 'FOR UPDATE' ) && preg_match( "/user_id\W+{$busy}\b/", $query ) ? 'SELECT refused' : $query;
		};
		add_filter( 'query', $refuse );
		$shown = $wpdb->suppress_errors( true );

		wc_get_order( $order )->update_status( 'completed' );

		$wpdb->suppress_errors( $shown );
		remove_filter( 'query', $refuse );
		$this->assertSame( [ 0, 100 ], $this->balances() );
	}

	public function test_an_erased_customers_later_points_are_not_taken_for_an_order_from_before() {
		$order = $this->order( $this->a, 100 );
		PersonalDataEraser::erase( 'a@example.test' );
		$new = wc_get_order( $this->order( $this->a, 100, 'checkout-draft' ) );
		$new->set_date_created( time() + HOUR_IN_SECONDS );
		$new->set_status( 'on-hold' );
		$new->save();
		$this->assertSame( [ 100, 0 ], $this->pending() );

		$this->move( $order, $this->b );

		$this->assertSame( [ 100, 100 ], $this->pending() );
	}

	public function test_a_save_that_moves_nothing_asks_our_tables_nothing() {
		global $wpdb;

		$order = wc_get_order( $this->order( $this->a, 100 ) );
		$order->set_billing_city( 'Hue' );
		$queries = [];
		$log     = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;

			return $query;
		};
		add_filter( 'query', $log );
		$order->save();
		remove_filter( 'query', $log );

		$this->assertNotSame( [], $queries );
		$this->assertSame( [], preg_grep( '/' . $wpdb->prefix . 'yayloyalty_/', $queries ) );
	}

	private function use_storage( bool $is_hpos ): void {
		if ( $is_hpos ) {
			add_filter( 'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION, static fn() => 'yes' );
		}

		$this->assertSame( $is_hpos, WooOrders::is_hpos() );
	}

	private function product( int $price ): \WC_Product {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $price );
		$product->save();

		return $product;
	}

	/** An order of one $total line that went on hold, and on to $status. */
	private function order( int $user_id, int $total, string $status = 'on-hold' ): int {
		$order = wc_create_order( [ 'customer_id' => $user_id, 'status' => 'checkout-draft' ] );
		$order->add_product( $this->product( $total ) );
		$order->calculate_totals();

		foreach ( 'checkout-draft' === $status ? [] : array_unique( [ 'on-hold', $status ] ) as $next ) {
			wc_get_order( $order->get_id() )->update_status( $next );
		}

		return $order->get_id();
	}

	private function move( int $order_id, int $user_id ): void {
		$order = wc_get_order( $order_id );
		$order->set_customer_id( $user_id );
		$order->save();
	}

	private function customer( int $user_id ): \YayLoyalty\Models\Customer {
		$customers = new CustomerRepository();
		$customers->ensure_row( $user_id );

		return $customers->find_by_user_id( $user_id );
	}

	/** @return int[] A's pending points and B's. */
	private function pending(): array {
		return [ $this->customer( $this->a )->get_pending_points(), $this->customer( $this->b )->get_pending_points() ];
	}

	/** @return int[] */
	private function balances(): array {
		return [ $this->customer( $this->a )->get_balance(), $this->customer( $this->b )->get_balance() ];
	}
}
