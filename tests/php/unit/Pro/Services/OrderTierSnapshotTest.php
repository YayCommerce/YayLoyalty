<?php
namespace YayTests\Unit\Pro\Services;

use Mockery;
use YayLoyalty\Pro\Services\OrderTierSnapshot;
use YayTests\Unit\TestCase;

/**
 * Reading an order's tier snapshot: a malformed one is ignored, so the award falls back to the live tier.
 *
 * @group P-16
 */
final class OrderTierSnapshotTest extends TestCase {

	/** @return array<string, array{0: mixed}> */
	public function malformed(): array {
		return [
			'a string'              => [ 'gold' ],
			'no multiplier'         => [ [ 'user_id' => 7, 'tier_id' => 3 ] ],
			'multiplier off a step' => [ [ 'user_id' => 7, 'tier_id' => 3, 'multiplier' => '1.33' ] ],
			'no owner'              => [ [ 'tier_id' => 3, 'multiplier' => '1.50' ] ],
			'a non-numeric tier'    => [ [ 'user_id' => 7, 'tier_id' => 'gold', 'multiplier' => '1.50' ] ],
		];
	}

	/**
	 * @dataProvider malformed
	 * @param mixed $saved
	 */
	public function test_a_malformed_snapshot_reads_as_none_and_logs( $saved ) {
		$logger = Mockery::mock();
		$logger->shouldReceive( 'log' )->once()->with( 'warning', Mockery::type( 'string' ), Mockery::type( 'array' ) );
		\Brain\Monkey\Functions\when( 'wc_get_logger' )->justReturn( $logger );

		$this->assertNull( OrderTierSnapshot::read( $this->order( $saved ), 7 ) );
	}

	public function test_a_snapshot_of_another_customer_reads_as_none() {
		$this->assertNull( OrderTierSnapshot::read( $this->order( [ 'user_id' => 8, 'tier_id' => 3, 'multiplier' => '1.50' ] ), 7 ) );
	}

	public function test_a_tierless_snapshot_reads_as_neutral() {
		$multiplier = OrderTierSnapshot::read( $this->order( [ 'user_id' => 7, 'tier_id' => null, 'multiplier' => '1.00' ] ), 7 );

		$this->assertTrue( $multiplier->is_neutral() );
		$this->assertNull( $multiplier->get_tier_id() );
	}

	public function test_a_tier_snapshot_reads_its_factor_and_tier() {
		$multiplier = OrderTierSnapshot::read( $this->order( [ 'user_id' => 7, 'tier_id' => '3', 'multiplier' => '1.50' ] ), 7 );

		$this->assertSame( '1.50', $multiplier->get_factor() );
		$this->assertSame( 3, $multiplier->get_tier_id() );
	}

	public function test_a_subscription_gets_no_snapshot() {
		$subscription = Mockery::mock( \WC_Order::class );
		$subscription->shouldReceive( 'get_type' )->andReturn( 'shop_subscription' );
		$subscription->shouldNotReceive( 'update_meta_data' );

		$this->assertFalse( OrderTierSnapshot::stage( $subscription ) );
	}

	/** @param mixed $saved */
	private function order( $saved ): \WC_Order {
		$order = Mockery::mock( \WC_Order::class );
		$order->shouldReceive( 'get_meta' )->with( OrderTierSnapshot::META_KEY )->andReturn( $saved );
		$order->shouldReceive( 'get_id' )->andReturn( 42 );

		return $order;
	}
}
