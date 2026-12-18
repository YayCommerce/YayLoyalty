<?php
namespace YayTests\Unit\Engine\Earning;

use Brain\Monkey\Functions;
use YayLoyalty\Engine\Earning\GuestOrders;
use YayTests\Unit\TestCase;

/**
 * The merchant's limit on how old a guest order may be, in store-calendar days.
 *
 * @group P-24
 */
final class GuestOrdersTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'Asia/Ho_Chi_Minh' ) );
	}

	public function test_the_whole_day_exactly_the_limit_ago_counts_and_the_second_before_does_not() {
		$this->given_settings( [ 'guest_order_days' => 30 ] );
		$first = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-30 days' );

		$this->assertFalse( GuestOrders::is_past_limit( $this->utc( $first ) ) );
		$this->assertTrue( GuestOrders::is_past_limit( $this->utc( $first->modify( '-1 second' ) ) ) );
	}

	public function test_no_limit_takes_any_order() {
		$this->given_settings( [] );

		$this->assertFalse( GuestOrders::is_past_limit( '2001-01-01 00:00:00' ) );
	}

	private function utc( \DateTimeImmutable $at ): string {
		return $at->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
}
