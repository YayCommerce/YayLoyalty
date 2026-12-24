<?php
namespace YayTests\Integration\Engine\Earning;

use Automattic\WooCommerce\Caches\OrderCache;
use Automattic\WooCommerce\Caching\WPCacheEngine;
use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use WP_UnitTestCase;
use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Earning\Listeners\OrderReversalListener;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Redemption\SessionIntent;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Table;
use YayLoyalty\Utils\WooOrders;

/**
 * Two requests on one order move its customer's pending total once. The other request is plain SQL, past every cache,
 * run just before this one's lock on the customer's row is granted. The seeded purchase campaign pays 1 point per $1.
 *
 * @group P-36
 */
final class PendingPointsOverlapTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'max_points_per_day' => null ] );
		// As staff, so creating the customer earns no signup points.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	public function test_a_figure_the_other_request_staged_is_not_added_again() {
		$order = $this->order( 'checkout-draft' );
		$this->warm( $order );

		$staged = $this->overlap(
			function () use ( $order ): void {
				$this->write_meta( $order, PendingPoints::META_PENDING, '50' );
				$this->move_total( 50 );
			},
			fn() => $this->pending_points()->stage( $order, $this->user_id, 50 )
		);

		$this->assertFalse( $staged );
		$this->assertSame( 50, $this->total() );
		$this->assertSame( [ '50' ], $this->stored( $order, PendingPoints::META_PENDING ) );
	}

	public function test_a_figure_the_other_request_released_is_not_taken_off_again() {
		$order = $this->order( 'pending' );
		$this->order( 'pending' );
		$this->warm( $order );

		$released = $this->overlap(
			function () use ( $order ): void {
				$this->write_meta( $order, PendingPoints::META_RELEASED_AT, '2026-01-01 00:00:00' );
				$this->move_total( -50 );
			},
			fn() => $this->pending_points()->release( $order )
		);

		$this->assertSame( 0, $released );
		$this->assertSame( 50, $this->total() );
	}

	public function test_a_figure_the_other_request_took_back_is_not_taken_off_again() {
		$order = $this->order( 'pending' );
		$this->order( 'pending' );
		$this->warm( $order );

		$this->overlap(
			function () use ( $order ): void {
				$this->delete_meta( $order, PendingPoints::META_PENDING );
				$this->move_total( -50 );
			},
			fn() => $this->pending_points()->unstage( $order )
		);

		$this->assertSame( 50, $this->total() );
	}

	/**
	 * @testWith ["wc-completed"]
	 *           ["wc-cancelled"]
	 *           ["wc-refunded"]
	 *           ["wc-failed"]
	 *           ["trash"]
	 */
	public function test_an_order_the_other_request_finished_is_not_staged( string $status ) {
		$order = $this->order( 'checkout-draft' );
		$this->warm( $order );

		$staged = $this->overlap(
			fn() => $this->write_status( $order, $status ),
			fn() => $this->pending_points()->stage( $order, $this->user_id, 50 )
		);

		$this->assertFalse( $staged );
		$this->assertSame( 0, $this->total() );
		$this->assertSame( [], $this->stored( $order, PendingPoints::META_PENDING ) );
	}

	public function test_an_order_moved_to_another_customer_is_staged_on_that_one() {
		$order = $this->order( 'checkout-draft' );
		$moved = self::factory()->user->create( [ 'role' => 'customer' ] );
		$this->warm( $order );
		$GLOBALS['wpdb']->delete( Table::name( 'customers' ), [ 'user_id' => $moved ] );

		$this->overlap(
			fn() => $this->write_customer( $order, $moved ),
			fn() => $this->pending_points()->stage( $order, $this->user_id, 50 )
		);

		$this->assertSame( 0, $this->total() );
		$this->assertSame( 50, ( new CustomerRepository() )->find_by_user_id( $moved )->get_pending_points() );
	}

	public function test_a_copy_cached_before_the_commit_is_dropped() {
		$order = $this->order( 'checkout-draft' );
		$depth = null;
		$stale = static function ( $query ) use ( $order, &$depth ) {
			if ( null === $depth && false !== strpos( $query, 'SET pending_points = GREATEST' ) ) {
				$depth = Transaction::depth();
				wp_cache_set( $order, [ 'stale' => [ '1' ] ], 'post_meta' );
				wc_get_container()->get( OrderCache::class )->set( new \WC_Order( $order ) );
			}

			return $query;
		};
		add_filter( 'query', $stale );
		$this->change( 'stage', $order );
		remove_filter( 'query', $stale );

		$this->assertSame( 1, $depth );
		$this->assertFalse( wp_cache_get( $order, 'post_meta' ) );
		$this->assertFalse( wc_get_container()->get( OrderCache::class )->is_cached( $order ) );
	}

	public function test_pending_points_that_cannot_be_released_do_not_stop_the_reversal() {
		$order = $this->order( 'completed' );
		$this->assertSame( 50, ( new CustomerRepository() )->find_by_user_id( $this->user_id )->get_balance() );

		$this->without_pending_lock( fn() => wc_get_order( $order )->update_status( 'cancelled' ) );

		$this->assertSame( 0, ( new CustomerRepository() )->find_by_user_id( $this->user_id )->get_balance() );
	}

	public function test_an_order_too_old_to_earn_is_marked_when_its_pending_cannot_be_released() {
		SettingsHelper::update_settings( [ 'guest_order_days' => 30 ] );
		$order = wc_get_order( $this->order( 'on-hold' ) );
		$order->set_date_created( time() - 40 * DAY_IN_SECONDS );
		$order->save();
		$ledger       = new LedgerRepository();
		$pending      = $this->pending_points();
		$reversals    = new OrderReversalListener( $pending, Reversal::build(), RedemptionService::build( new SessionIntent() )->reversal() );
		$guest_orders = new GuestOrders( new OrderListener( EarningService::build(), $pending, $ledger, $reversals ), $ledger );

		$this->without_pending_lock( fn() => $guest_orders->settle( $order ) );

		$this->assertTrue( GuestOrders::never_earns( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( 50, $this->total() );

		wc_get_order( $order->get_id() )->update_status( 'completed' );

		$this->assertSame( 0, $this->total() );
		$this->assertSame( 0, ( new CustomerRepository() )->find_by_user_id( $this->user_id )->get_balance() );
	}

	public function test_the_request_that_changes_nothing_sees_the_other_ones_figure() {
		$this->use_order_tables();
		$order = $this->order( 'checkout-draft' );
		$this->warm( $order );

		$this->overlap(
			function () use ( $order ): void {
				$this->write_meta( $order, PendingPoints::META_PENDING, '50' );
				$this->move_total( 50 );
			},
			fn() => $this->pending_points()->stage( $order, $this->user_id, 50 )
		);

		$this->assertSame( 50, PendingPoints::unreleased( wc_get_order( $order ) ) );
	}

	public function test_meta_cached_without_its_order_is_not_trusted() {
		$this->use_order_tables();
		update_option( CustomOrdersTableController::HPOS_DATASTORE_CACHING_ENABLED_OPTION, 'yes' );
		$order = $this->order( 'checkout-draft' );
		$this->warm( $order );

		$staged = $this->overlap(
			function () use ( $order ): void {
				$this->write_meta( $order, PendingPoints::META_PENDING, '50' );
				$this->move_total( 50 );
				wc_get_container()->get( WPCacheEngine::class )->delete_cached_object( $order, 'orders_data' );
				$this->assertTrue( wc_get_container()->get( WPCacheEngine::class )->is_cached( $order, 'orders_meta' ) );
			},
			fn() => $this->pending_points()->stage( $order, $this->user_id, 50 )
		);

		$this->assertFalse( $staged );
		$this->assertSame( 50, $this->total() );
	}

	public function test_a_custom_status_still_stages() {
		$order = $this->order( 'checkout-draft' );

		$this->overlap(
			fn() => $this->write_status( $order, 'wc-awaiting' ),
			fn() => $this->pending_points()->stage( $order, $this->user_id, 50 )
		);

		$this->assertSame( 50, $this->total() );
	}

	public function test_two_open_orders_are_summed_and_completing_one_leaves_the_other() {
		$first = $this->order( 'on-hold' );
		$this->order( 'pending' );
		$this->assertSame( 100, $this->total() );

		wc_get_order( $first )->update_status( 'completed' );

		$this->assertSame( 50, $this->total() );
	}

	/** @dataProvider changes */
	public function test_a_change_that_fails_halfway_leaves_both_figures( string $change ) {
		$order  = $this->order( 'stage' === $change ? 'checkout-draft' : 'pending' );
		$before = $this->total();
		$held   = PendingPoints::unreleased( wc_get_order( $order ) );
		$break  = static fn( $query ) => false !== strpos( $query, 'SET pending_points = GREATEST' ) ? 'UPDATE yl_missing_table SET a = 1' : $query;
		$this->quietly( $break, fn() => $this->change( $change, $order ) );

		$this->assertSame( $before, $this->total() );
		$this->assertSame( $held, PendingPoints::unreleased( wc_get_order( $order ) ) );

		$this->change( $change, $order );
		$this->assertSame( 50 - $before, $this->total() );
	}

	/** @dataProvider changes */
	public function test_the_lock_comes_before_any_read( string $change ) {
		$order   = $this->order( 'stage' === $change ? 'checkout-draft' : 'pending' );
		$queries = [];
		$log     = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;

			return $query;
		};
		$this->warm( $order );
		add_filter( 'query', $log );
		$this->change( $change, $order );
		remove_filter( 'query', $log );

		$opened = array_search( 'SAVEPOINT yl_0', $queries, true );
		$locked = key( preg_grep( '/' . Table::name( 'customers' ) . '.*FOR UPDATE/s', $queries ) );
		$this->assertNotFalse( $opened );
		$this->assertNotNull( $locked );
		$between = array_slice( $queries, $opened + 1, $locked - $opened - 1 );
		$this->assertSame( [], preg_grep( '/^\s*SELECT/i', $between ) );
	}

	/** @dataProvider changes */
	public function test_no_change_purges_page_caches( string $change ) {
		$order = $this->order( 'stage' === $change ? 'checkout-draft' : 'pending' );
		$fired = did_action( 'clean_post_cache' );

		$this->change( $change, $order );

		$this->assertSame( $fired, did_action( 'clean_post_cache' ) );
	}

	public static function changes(): array {
		return [
			'stage'   => [ 'stage' ],
			'release' => [ 'release' ],
			'unstage' => [ 'unstage' ],
		];
	}

	public function test_taking_off_creates_no_loyalty_record() {
		global $wpdb;

		$order = $this->order( 'checkout-draft' );
		$wpdb->delete( Table::name( 'customers' ), [ 'user_id' => $this->user_id ] );

		$this->change( 'release', $order );
		$this->change( 'unstage', $order );

		$this->assertNull( ( new CustomerRepository() )->find_by_user_id( $this->user_id ) );
	}

	/** Runs $request with $other's writes landing just before its lock on the customer's row. @return mixed */
	private function overlap( callable $other, callable $request ) {
		$is_done = false;
		$between = static function ( $query ) use ( $other, &$is_done ) {
			if ( ! $is_done && false !== strpos( $query, 'FOR UPDATE' ) && false !== strpos( $query, Table::name( 'customers' ) ) ) {
				$is_done = true;
				$other();
			}

			return $query;
		};
		add_filter( 'query', $between );
		$result = $request();
		remove_filter( 'query', $between );
		$this->assertTrue( $is_done, 'The customer row was locked.' );

		return $result;
	}

	/** Only the order tables keep a loaded order for the rest of the request, and cache order meta apart from the order. */
	private function use_order_tables(): void {
		add_filter( 'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION, static fn() => 'yes' );
		$this->assertTrue( WooOrders::is_hpos() );
	}

	/** Runs $request while no pending change can lock the customer; every other lock works. */
	private function without_pending_lock( callable $request ): void {
		global $wpdb;

		$is_broken = false;
		$break     = static function ( $query ) use ( &$is_broken ) {
			if ( false === strpos( $query, 'FOR UPDATE' ) || ! in_array( PendingPoints::class, array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'class' ), true ) ) {
				return $query;
			}
			$is_broken = true;

			return 'SELECT a FROM yl_missing_table';
		};
		$suppress = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		$request();
		remove_filter( 'query', $break );
		$wpdb->suppress_errors( $suppress );

		$this->assertTrue( $is_broken );
	}

	private function quietly( callable $filter, callable $run ): void {
		global $wpdb;

		$suppress = $wpdb->suppress_errors( true );
		add_filter( 'query', $filter );

		try {
			$run();
			$this->fail( 'The broken update was reported.' );
		} catch ( \YayLoyalty\Database\QueryException $e ) {
			$this->assertNotSame( '', $e->getMessage() );
		} finally {
			remove_filter( 'query', $filter );
			$wpdb->suppress_errors( $suppress );
		}
	}

	private function change( string $change, int $order ): void {
		'stage' === $change ? $this->pending_points()->stage( $order, $this->user_id, 50 ) : $this->pending_points()->$change( $order );
	}

	private function pending_points(): PendingPoints {
		return new PendingPoints( new CustomerRepository() );
	}

	/** Loads the order as the request would have before the overlap. */
	private function warm( int $order ): void {
		wc_get_order( $order )->get_meta( PendingPoints::META_PENDING );
	}

	private function order( string $status ): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '50' );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $this->user_id, 'status' => 'checkout-draft' ] );
		$order->add_product( $product );
		$order->set_total( '50' );
		$order->save();

		if ( 'checkout-draft' !== $status ) {
			wc_get_order( $order->get_id() )->update_status( $status );
		}

		return $order->get_id();
	}

	private function total(): int {
		$customer = ( new CustomerRepository() )->find_by_user_id( $this->user_id );

		return null === $customer ? 0 : $customer->get_pending_points();
	}

	private function move_total( int $delta ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE `' . Table::name( 'customers' ) . '` SET pending_points = pending_points + %d WHERE user_id = %d', $delta, $this->user_id ) );
	}

	/** @return array{0: string, 1: string} The order meta table and its order id column. */
	private static function meta_table(): array {
		global $wpdb;

		return WooOrders::is_hpos() ? [ $wpdb->prefix . 'wc_orders_meta', 'order_id' ] : [ $wpdb->postmeta, 'post_id' ];
	}

	private function write_meta( int $order, string $key, string $value ): void {
		global $wpdb;

		list( $table, $column ) = self::meta_table();
		$wpdb->insert( $table, [ $column => $order, 'meta_key' => $key, 'meta_value' => $value ] );
	}

	private function write_status( int $order, string $status ): void {
		global $wpdb;

		WooOrders::is_hpos()
			? $wpdb->update( $wpdb->prefix . 'wc_orders', [ 'status' => $status ], [ 'id' => $order ] )
			: $wpdb->update( $wpdb->posts, [ 'post_status' => $status ], [ 'ID' => $order ] );
	}

	private function write_customer( int $order, int $user_id ): void {
		global $wpdb;

		WooOrders::is_hpos()
			? $wpdb->update( $wpdb->prefix . 'wc_orders', [ 'customer_id' => $user_id ], [ 'id' => $order ] )
			: $wpdb->update( $wpdb->postmeta, [ 'meta_value' => $user_id ], [ 'post_id' => $order, 'meta_key' => '_customer_user' ] );
	}

	private function delete_meta( int $order, string $key ): void {
		global $wpdb;

		list( $table, $column ) = self::meta_table();
		$wpdb->delete( $table, [ $column => $order, 'meta_key' => $key ] );
	}

	/** @return string[] */
	private function stored( int $order, string $key ): array {
		global $wpdb;

		list( $table, $column ) = self::meta_table();

		return $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM `$table` WHERE `$column` = %d AND meta_key = %s", $order, $key ) );
	}
}
