<?php
namespace YayTests\Integration\Pro\Milestones;

use WP_UnitTestCase;
use YayLoyalty\Engine\Privacy\PersonalDataEraser;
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
 * Milestones of an order that staff move from customer A to customer B after it earned. The seeded purchase campaign pays 1 point per $1.
 *
 * @group P-38
 */
final class MovedOrderMilestoneTest extends WP_UnitTestCase {

	/** @var int */
	private $a;

	/** @var int */
	private $b;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'max_points_per_day' => null ] );
		// As staff, so creating the customers earns no signup points.
		wp_set_current_user( 1 );
		$this->a = self::factory()->user->create( [ 'role' => 'customer' ] );
		$this->b = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	public function test_one_order_pays_order_points_and_a_milestone() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 500 ] );

		$order = $this->paid_order( 100 );

		$this->assertCount( 2, ( new LedgerRepository() )->earn_rows_for_order( $order ) );
		$this->assertSame( [ 600, 0 ], $this->balances() );
	}

	public function test_a_milestone_the_first_customer_never_got_is_not_paid_to_the_new_one() {
		$order = $this->paid_order( 100 );
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 500 ] );

		$this->move( $order, $this->b );
		wc_get_order( $order )->update_status( 'processing' );
		wc_get_order( $order )->update_status( 'completed' );

		$this->assertSame( [ 100, 0 ], $this->balances() );
	}

	/** @dataProvider new_customers */
	public function test_a_refund_checks_the_milestone_of_the_customer_who_earned_it( bool $is_guest ) {
		$this->campaign( CampaignTrigger::SPEND_MILESTONE, [ 'points' => 500, 'spend_amount' => 100, 'repeat' => false ] );
		$order = $this->paid_order( 120 );
		$this->assertSame( [ 620, 0 ], $this->balances() );
		$this->move( $order, $is_guest ? 0 : $this->b );

		$this->refund( $order, 12 );
		$this->assertSame( [ 608, 0 ], $this->balances(), 'Spend 108 still reaches the step.' );

		$this->refund( $order, 12 );
		$this->assertSame( [ 96, 0 ], $this->balances(), 'Spend 96 does not.' );

		$this->refund( $order, 96 );
		$this->assertSame( [ 0, 0 ], $this->balances() );
	}

	public static function new_customers(): array {
		return [
			'another customer' => [ false ],
			'a guest'          => [ true ],
		];
	}

	public function test_cancelling_the_moved_order_takes_everything_from_the_customer_who_earned() {
		$this->campaign( CampaignTrigger::SPEND_MILESTONE, [ 'points' => 500, 'spend_amount' => 100, 'repeat' => false ] );
		$order = $this->paid_order( 120 );
		$this->move( $order, $this->b );

		wc_get_order( $order )->update_status( 'cancelled' );

		$this->assertSame( [ 0, 0 ], $this->balances() );
	}

	public function test_a_small_refund_leaves_an_erased_records_milestone() {
		$this->campaign( CampaignTrigger::ORDER_COUNT, [ 'points' => 500, 'order_count' => 3, 'repeat' => false ] );
		$orders = [ $this->paid_order( 100 ), $this->paid_order( 100 ), $this->paid_order( 100 ) ];
		$this->assertSame( [ 800, 0 ], $this->balances() );
		PersonalDataEraser::erase( get_userdata( $this->a )->user_email );

		$this->refund( $orders[1], 1 );

		$this->assertSame( [], $this->reversed_milestones( $orders[2] ) );
	}

	public function test_every_moved_order_keeps_counting_for_who_earned_it() {
		$this->campaign( CampaignTrigger::ORDER_COUNT, [ 'points' => 500, 'order_count' => 3, 'repeat' => false ] );
		$orders = [ $this->paid_order( 100 ), $this->paid_order( 100 ), $this->paid_order( 100 ) ];
		$this->move( $orders[1], $this->b );
		$this->move( $orders[2], $this->b );

		$this->refund( $orders[1], 10 );

		$this->assertSame( [ 790, 0 ], $this->balances() );
	}

	public function test_a_moved_order_refunded_in_full_but_still_completed_counts_no_more() {
		add_filter( 'woocommerce_order_fully_refunded_status', '__return_empty_string' );
		$this->campaign( CampaignTrigger::ORDER_COUNT, [ 'points' => 500, 'order_count' => 3, 'repeat' => false ] );
		$orders = [ $this->paid_order( 100 ), $this->paid_order( 100 ), $this->paid_order( 100 ) ];
		$this->move( $orders[1], $this->b );

		$this->refund( $orders[1], 100 );

		$this->assertSame( 'completed', wc_get_order( $orders[1] )->get_status() );
		$this->assertSame( [ 200, 0 ], $this->balances() );
	}

	/**
	 * BL-83. B's third own order is the third, not the fourth, so the step is paid.
	 *
	 * @testWith [false]
	 *           [true]
	 */
	public function test_an_order_that_paid_another_uses_up_no_step_of_its_new_customer( bool $is_completed_again ) {
		$this->campaign( CampaignTrigger::ORDER_COUNT, [ 'points' => 500, 'order_count' => 3, 'repeat' => false ] );
		$moved = $this->paid_order( 100 );
		$this->paid_order( 100, $this->b );
		$this->paid_order( 100, $this->b );
		$this->move( $moved, $this->b );

		if ( $is_completed_again ) {
			wc_get_order( $moved )->update_status( 'processing' );
			wc_get_order( $moved )->update_status( 'completed' );
		}

		$this->assertSame( [ 100, 200 ], $this->balances() );

		$this->paid_order( 100, $this->b );
		$this->assertSame( [ 100, 800 ], $this->balances() );

		$this->paid_order( 100, $this->b );
		$this->assertSame( [ 100, 900 ], $this->balances(), 'The step is paid once.' );
	}

	/** BL-83. */
	public function test_an_order_that_paid_another_adds_no_spend_and_is_no_first_order() {
		$this->campaign( CampaignTrigger::SPEND_MILESTONE, [ 'points' => 500, 'spend_amount' => 100, 'repeat' => false ] );
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 50 ] );
		$moved = $this->paid_order( 60 );
		$this->move( $moved, $this->b );

		$this->paid_order( 50, $this->b );
		$this->assertSame( [ 110, 100 ], $this->balances(), 'Its own first order, and spend 50.' );

		$this->paid_order( 50, $this->b );
		$this->assertSame( [ 110, 650 ], $this->balances(), 'Spend 100.' );
	}

	/** BL-83. */
	public function test_a_moved_order_that_paid_nobody_still_counts_for_its_new_customer() {
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$moved = $this->paid_order( 100 );
		SettingsHelper::update_settings( [ 'enabled' => true ] );
		$this->campaign( CampaignTrigger::ORDER_COUNT, [ 'points' => 500, 'order_count' => 2, 'repeat' => false ] );
		$this->move( $moved, $this->b );

		$this->paid_order( 100, $this->b );

		$this->assertSame( [ 0, 600 ], $this->balances() );
	}

	/** BL-83. */
	public function test_an_order_moved_back_counts_for_who_earned_it() {
		$this->campaign( CampaignTrigger::ORDER_COUNT, [ 'points' => 500, 'order_count' => 2, 'repeat' => false ] );
		$moved = $this->paid_order( 100 );
		$this->move( $moved, $this->b );
		$this->move( $moved, $this->a );

		$this->paid_order( 100 );

		$this->assertSame( [ 700, 0 ], $this->balances() );
	}

	/** @return LedgerEntry[] The milestone rows of the order that were taken back. */
	private function reversed_milestones( int $order_id ): array {
		$ledger = new LedgerRepository();
		$rows   = array_filter( $ledger->earn_rows_for_order( $order_id ), static fn( $row ) => LedgerSource::MILESTONE === $row->get_source() );
		$this->assertCount( 1, $rows );

		return array_filter( $rows, static fn( $row ) => $ledger->sum_refunded_for( $row, false ) > 0 );
	}

	private function campaign( string $trigger, array $config ): void {
		$now = Dates::now();

		( new CampaignRepository() )->insert(
			new Campaign( null, $trigger, $trigger . '-' . wp_rand(), $trigger, Status::ACTIVE, 0, $config, [], null, null, false, null, $now, $now )
		);
	}

	/** A completed order of A, or of $user_id, with one $total line. */
	private function paid_order( int $total, ?int $user_id = null ): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $total );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $user_id ?? $this->a ] );
		$order->add_product( $product );
		$order->calculate_totals();
		$order->set_date_created( time() );
		$order->save();
		$order->update_status( 'completed' );

		return $order->get_id();
	}

	private function move( int $order_id, int $user_id ): void {
		$order = wc_get_order( $order_id );
		$order->set_customer_id( $user_id );
		$order->save();
	}

	private function refund( int $order_id, float $amount ): void {
		$items = wc_get_order( $order_id )->get_items();

		wc_create_refund(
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
		);
	}

	/** @return int[] A's balance and B's. */
	private function balances(): array {
		$balance = static function ( int $user_id ): int {
			$customer = ( new CustomerRepository() )->find_by_user_id( $user_id );

			return null === $customer ? 0 : $customer->get_balance();
		};

		return [ $balance( $this->a ), $balance( $this->b ) ];
	}
}
