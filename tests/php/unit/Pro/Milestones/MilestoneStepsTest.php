<?php
namespace YayTests\Unit\Pro\Milestones;

use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Pro\Milestones\MilestoneSteps;
use YayTests\Unit\TestCase;

/**
 * An order pays each step it takes the shopper to: before < threshold <= after.
 *
 * @group P-13
 */
final class MilestoneStepsTest extends TestCase {

	private const COUNT_REPEAT = [
		'order_count' => 5,
		'repeat'      => true,
	];

	private const SPEND_REPEAT = [
		'spend_amount' => 500,
		'repeat'       => true,
	];

	public function test_an_order_count_with_repeat_pays_every_multiple() {
		$this->assertSame( [ 5 ], $this->orders( 4, 5, self::COUNT_REPEAT ) );
		$this->assertSame( [ 10 ], $this->orders( 9, 10, self::COUNT_REPEAT ) );
		$this->assertSame( [], $this->orders( 5, 6, self::COUNT_REPEAT ) );
	}

	public function test_an_order_count_without_repeat_pays_only_its_count() {
		$config = [
			'order_count' => 5,
			'repeat'      => false,
		];

		$this->assertSame( [ 5 ], $this->orders( 4, 5, $config ) );
		$this->assertSame( [], $this->orders( 9, 10, $config ) );
	}

	public function test_one_order_can_cross_two_spend_steps() {
		$this->assertSame( [ 500000, 1000000 ], $this->spend( 400, 1100, self::SPEND_REPEAT ) );
	}

	public function test_a_spend_already_past_a_one_time_step_pays_nothing() {
		$this->assertSame(
			[],
			$this->spend(
				600,
				700,
				[
					'spend_amount' => 500,
					'repeat'       => false,
				]
			)
		);
	}

	public function test_reaching_a_step_exactly_pays_it() {
		$this->assertSame( [ 500000 ], $this->spend( 499.99, 500.0, self::SPEND_REPEAT ) );
		$this->assertSame( [ 1000000 ], $this->spend( 999.99, 0.1 + 0.2 + 999.7, self::SPEND_REPEAT ) );
	}

	public function test_a_large_step_is_paid_only_when_reached() {
		$config = [ 'spend_amount' => 10000000 ];

		$this->assertSame( [ 10000000000 ], $this->spend( 9999999, 10000000, $config ) );
		$this->assertSame( [], $this->spend( 0, 9999996, $config ) );
		$this->assertSame( [ 300 ], $this->spend( 0.2, 0.3, [ 'spend_amount' => 0.1, 'repeat' => true ] ) );
	}

	public function test_one_order_pays_at_most_the_step_cap() {
		$steps = $this->spend( 0, 5000, [ 'spend_amount' => 1, 'repeat' => true ] );

		$this->assertCount( MilestoneSteps::MAX_PER_ORDER, $steps );
		$this->assertSame( [ 1000, 100000 ], [ $steps[0], end( $steps ) ] );
		$this->assertCount( MilestoneSteps::MAX_PER_ORDER, $this->spend( 0, 1000000000, [ 'spend_amount' => 0.01, 'repeat' => true ] ) );
	}

	public function test_a_first_order_pays_step_one_only_without_an_earlier_order() {
		$this->assertSame( [ 1 ], MilestoneSteps::crossed( CampaignTrigger::FIRST_ORDER, [], 0.0, 1.0 ) );
		$this->assertSame( [], MilestoneSteps::crossed( CampaignTrigger::FIRST_ORDER, [], 1.0, 1.0 ) );
	}

	public function test_a_campaign_without_a_step_size_pays_nothing() {
		$this->assertSame( [], $this->orders( 0, 3, [ 'order_count' => 0 ] ) );
		$this->assertSame( [], $this->spend( 0, 900, [] ) );
	}

	public function test_a_spend_step_is_its_amount_in_thousandths() {
		$this->assertSame( 1000.0, MilestoneSteps::threshold( CampaignTrigger::SPEND_MILESTONE, 1000000 ) );
		$this->assertSame( 0.125, MilestoneSteps::threshold( CampaignTrigger::SPEND_MILESTONE, 125 ) );
		$this->assertSame( [ 125 ], $this->spend( 0, 0.125, [ 'spend_amount' => 0.125 ] ) );
		$this->assertSame( 10.0, MilestoneSteps::threshold( CampaignTrigger::ORDER_COUNT, 10 ) );
	}

	private function orders( float $before, float $after, array $config ): array {
		return MilestoneSteps::crossed( CampaignTrigger::ORDER_COUNT, $config, $before, $after );
	}

	private function spend( float $before, float $after, array $config ): array {
		return MilestoneSteps::crossed( CampaignTrigger::SPEND_MILESTONE, $config, $before, $after );
	}
}
