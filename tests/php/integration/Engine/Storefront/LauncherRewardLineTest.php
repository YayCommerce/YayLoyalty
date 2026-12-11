<?php
namespace YayTests\Integration\Engine\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Storefront\LauncherCopy;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Reward;

/**
 * A catalog reward's line names its minimum order only when it has one.
 *
 * @group B-12
 */
final class LauncherRewardLineTest extends WP_UnitTestCase {

	public function test_a_minimum_order_of_zero_is_no_minimum() {
		$this->assertStringContainsString( 'off your order', $this->line( 0 ) );
		$this->assertSame( $this->line( null ), $this->line( 0 ) );
		$this->assertStringContainsString( 'On orders over', $this->line( 25 ) );
	}

	private function line( ?float $min_order ): string {
		$config = [
			'currency'  => get_woocommerce_currency(),
			'amount'    => 5,
			'min_order' => $min_order,
		];

		return LauncherCopy::coupon_reward_line( new Reward( null, 'QA', '', RewardType::FIXED_COUPON, Status::ACTIVE, 0, 100, $config ) );
	}
}
