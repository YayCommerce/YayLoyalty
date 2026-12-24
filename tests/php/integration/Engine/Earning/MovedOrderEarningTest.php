<?php
namespace YayTests\Integration\Engine\Earning;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Database\Installer;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Privacy\PersonalDataEraser;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Table;

/**
 * An order that staff move from one customer (A) to another (B) earns once. The seeded purchase campaign pays 1 point per $1.
 *
 * @group P-38
 */
final class MovedOrderEarningTest extends WP_UnitTestCase {

	private const NOTE = 'No points earned: this order already earned points for its previous customer.';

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

	public function test_a_paid_order_earns_nothing_for_its_new_customer() {
		$order = $this->paid_order();

		$this->move( $order, $this->b );
		$this->complete_again( $order );

		$this->assertSame( [ 100, 0 ], $this->balances() );
		$this->assertSame( 1, $this->count_notes( $order ) );
	}

	public function test_a_paid_order_moved_back_earns_nothing_more() {
		$order = $this->paid_order();
		$this->move( $order, $this->b );
		$this->complete_again( $order );

		$this->move( $order, $this->a );
		$this->complete_again( $order );

		$this->assertSame( [ 100, 0 ], $this->balances() );
	}

	public function test_the_same_customer_earns_once() {
		$order = $this->paid_order();

		$this->complete_again( $order );

		$this->assertSame( [ 100, 0 ], $this->balances() );
		$this->assertSame( 0, $this->count_notes( $order ) );
	}

	public function test_a_row_from_before_the_column_still_counts() {
		$order = $this->paid_order();
		$this->clear_claims();

		$this->complete_again( $order );
		$this->move( $order, $this->b );
		$this->complete_again( $order );

		$this->assertSame( [ 100, 0 ], $this->balances() );
	}

	public function test_an_order_that_earned_nothing_earns_for_its_new_customer() {
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$order = $this->paid_order();
		SettingsHelper::update_settings( [ 'enabled' => true ] );
		$this->assertSame( [ 0, 0 ], $this->balances() );

		$this->move( $order, $this->b );
		$this->complete_again( $order );
		$this->complete_again( $order );

		$this->assertSame( [ 0, 100 ], $this->balances() );
	}

	public function test_the_admin_cannot_grant_points_for_a_paid_order_that_moved() {
		$order = $this->paid_order();
		$this->move( $order, $this->b );

		do_action( 'rest_api_init' );
		$request = new WP_REST_Request( 'POST', '/yayloyalty/v1/orders/' . $order . '/grant-points' );
		$request->set_body_params( [ 'points' => 40 ] );
		$response = rest_get_server()->dispatch( $request );
		$outcome  = EarningService::build()->grant_for_order( wc_get_order( $order ), 40, 1, 'Grant' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( Outcome::DUPLICATE, $outcome->get_status() );
		$this->assertSame( [ 100, 0 ], $this->balances() );
	}

	public function test_refunds_come_back_from_the_customer_who_earned() {
		$order = $this->paid_order();
		$this->move( $order, $this->b );

		$this->refund( $order, 50 );
		$this->assertSame( [ 50, 0 ], $this->balances() );

		$this->refund( $order, 50 );
		$this->assertSame( [ 0, 0 ], $this->balances() );
	}

	public function test_a_deleted_refund_gives_the_points_back_to_the_customer_who_earned() {
		$order = $this->paid_order();
		$this->move( $order, $this->b );
		$refund = $this->refund( $order, 50 );

		wc_get_order( $refund )->delete( true );
		do_action( 'woocommerce_refund_deleted', $refund, $order );

		$this->assertSame( [ 100, 0 ], $this->balances() );
	}

	public function test_an_order_of_an_erased_customer_earns_nothing_for_its_new_one() {
		$order = $this->paid_order();
		PersonalDataEraser::erase( 'a@example.test' );

		$this->move( $order, $this->b );
		$this->complete_again( $order );

		$this->assertSame( 0, $this->balance( $this->b ) );
		$this->assertCount( 1, ( new LedgerRepository() )->earn_rows_for_order( $order ) );
	}

	/** The other request's row lands after this one looked for it, just before its own insert. */
	public function test_a_row_another_request_wrote_first_is_a_duplicate() {
		$order = $this->paid_order();
		$this->move( $order, $this->b );
		$ledger = Table::name( 'ledger' );
		$hidden = false;
		$hide   = static function ( $query ) use ( $ledger, &$hidden ) {
			if ( false !== strpos( $query, $ledger ) && false !== strpos( $query, 'user_id <> ' ) ) {
				$hidden = true;

				return str_replace( 'WHERE ', 'WHERE 1 = 0 AND ', $query );
			}

			return $query;
		};
		add_filter( 'query', $hide );

		$outcome = EarningService::build()->award( CampaignTrigger::PURCHASE, ContextFactory::from_order( wc_get_order( $order ) ) );

		remove_filter( 'query', $hide );
		$this->assertTrue( $hidden );
		$this->assertSame( Outcome::DUPLICATE, $outcome->get_status() );
		$this->assertSame( $this->a, $outcome->get_entry()->get_user_id() );
		$this->assertSame( [ 100, 0 ], $this->balances() );
	}

	public function test_a_table_without_the_column_still_earns_once_and_warns_once() {
		$logger = $this->getMockBuilder( \WC_Logger::class )->disableOriginalConstructor()->getMock();
		$logged = [];
		$logger->method( 'log' )->willReturnCallback(
			static function ( $level, $message ) use ( &$logged ) {
				if ( false !== strpos( $message, 'order_claim' ) ) {
					$logged[] = $level;
				}
			}
		);
		add_filter( 'woocommerce_logging_class', static fn() => $logger );
		$drop = static fn( $query ) => 0 === strpos( $query, 'INSERT' ) ? str_replace( '`order_claim`', '`yl_no_such_column`', $query ) : $query;
		add_filter( 'query', $drop );

		$order = $this->paid_order();
		$this->complete_again( $order );
		$this->paid_order();

		remove_filter( 'query', $drop );
		$this->assertSame( [ 200, 0 ], $this->balances() );
		$this->assertSame( [ 'warning' ], $logged );
	}

	public function test_installing_again_keeps_the_schema_and_the_rows() {
		global $wpdb;

		$this->paid_order();
		$rows   = 'SELECT * FROM `' . Table::name( 'ledger' ) . '` ORDER BY id';
		$before = $wpdb->get_results( $rows, ARRAY_A );

		Installer::install();
		Installer::install();

		$this->assertSame( [], Installer::verify() );
		$this->assertSame( $before, $wpdb->get_results( $rows, ARRAY_A ) );
		$this->assertNotSame( [], $wpdb->get_results( 'SHOW INDEX FROM `' . Table::name( 'ledger' ) . "` WHERE Key_name = 'uniq_order_claim' AND Non_unique = 0" ) );
	}

	/** A completed $100 order of A. */
	private function paid_order(): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $this->a ] );
		$order->add_product( $product );
		$order->calculate_totals();
		$order->update_status( 'completed' );

		return $order->get_id();
	}

	private function move( int $order_id, int $user_id ): void {
		$order = wc_get_order( $order_id );
		$order->set_customer_id( $user_id );
		$order->save();
	}

	private function complete_again( int $order_id ): void {
		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );
	}

	private function refund( int $order_id, float $amount ): int {
		$items = wc_get_order( $order_id )->get_items();

		return wc_create_refund(
			[
				'order_id'   => $order_id,
				'amount'     => $amount,
				'line_items' => [
					(int) key( $items ) => [
						'qty'          => 0,
						'refund_total' => $amount,
					],
				],
			]
		)->get_id();
	}

	private function clear_claims(): void {
		global $wpdb;

		$wpdb->query( 'UPDATE `' . Table::name( 'ledger' ) . '` SET order_claim = NULL' );
	}

	private function count_notes( int $order_id ): int {
		return count( wp_list_filter( wc_get_order_notes( [ 'order_id' => $order_id ] ), [ 'content' => self::NOTE ] ) );
	}

	/** @return int[] A's balance and B's. */
	private function balances(): array {
		return [ $this->balance( $this->a ), $this->balance( $this->b ) ];
	}

	private function balance( int $user_id ): int {
		$customer = ( new CustomerRepository() )->find_by_user_id( $user_id );

		return null === $customer ? 0 : $customer->get_balance();
	}
}
