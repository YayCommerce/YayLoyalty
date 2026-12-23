<?php
namespace YayTests\Integration\Engine\Emails;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Engine\Storefront\LauncherPayload;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\DesignHelper;

require_once __DIR__ . '/ReadyEmailTestCase.php';

/**
 * What the Points earned email tells a customer.
 *
 * @group P-29
 */
final class PointsEarnedDesignTest extends ReadyEmailTestCase {

    public function test_the_greeting_uses_the_first_name_only() {
        $this->assertSame( 'Hi Anna,', $this->values( 150 )['greeting'] );

        update_user_meta( $this->customer, 'first_name', '' );
        $values = $this->values( 150 );
        $this->assertSame( 'Hi there,', $values['greeting'] );
        $this->assertSame( 'anna-login', $values['greeting_name'], 'Saved designs keep the display name.' );
    }

    /** @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: string}> Minimum, step, balance, then the goal and the discount. */
    public static function balances(): array {
        return [
            'below the minimum'                => [ 500, 100, 224, 500, '5.00' ],
            'a minimum off the step'           => [ 250, 100, 0, 300, '3.00' ],
            'under one dollar is not a reward' => [ 10, 10, 50, 100, '1.00' ],
            'at the minimum, the next step'    => [ 500, 100, 500, 600, '6.00' ],
            'between two steps'                => [ 100, 100, 150, 200, '2.00' ],
            'a small step counts whole units'  => [ 10, 10, 150, 200, '2.00' ],
            'a step of several units'          => [ 500, 500, 750, 1000, '10.00' ],
            'a fractional rate'                => [ 1, 1, 301, 452, '3.00', 150.5 ],
        ];
    }

    /** @dataProvider balances */
    public function test_the_next_reward_follows_the_discount( int $min, int $step, int $balance, int $goal, string $off, float $rate = 100 ) {
        $this->discount(
            [
                'points_per_currency_unit' => $rate,
                'min_points'               => $min,
                'increment'                => $step,
            ]
        );

        $next = $this->values( $balance )['next_reward'];

        $this->assertSame( $balance, $next['balance'] );
        $this->assertSame( $goal, $next['goal'] );
        $this->assertStringContainsString( $off, wp_strip_all_tags( $next['off'] ) );

        $unlock = LauncherPayload::for_user( DesignHelper::get_design(), $this->customer )['redeem']['unlock_points'];
        $this->assertSame( $balance < $unlock, $goal === $unlock, 'Until the first discount, the launcher counts to the same balance.' );
    }

    /** @return array<string, array{0: int, 1: int, 2: string}> Balance, then the goal and the discount. */
    public static function capped_balances(): array {
        return [
            'below the most an order takes' => [ 520, 550, '5.50' ],
            'past it, nothing more to earn' => [ 1250, 550, '5.50' ],
        ];
    }

    /** @dataProvider capped_balances */
    public function test_the_next_reward_stops_at_the_most_an_order_takes( int $balance, int $goal, string $off ) {
        $this->discount(
            [
                'min_points'           => 100,
                'increment'            => 50,
                'max_points_per_order' => 560,
            ]
        );

        $values = $this->values( $balance );
        $next   = $values['next_reward'];
        $this->assertSame( $goal, $next['goal'] );
        $this->assertStringContainsString( $off, wp_strip_all_tags( $next['off'] ) );

        $bar = wp_strip_all_tags( EmailParts::render( 'next_reward', $values ) );
        $this->assertStringContainsString( min( $balance, $goal ) . ' / 550', $bar );
        $this->assertSame( $balance >= $goal, false !== strpos( $bar, 'Your next reward is ready' ) );
    }

    public function test_there_is_no_next_reward_while_the_discount_is_off() {
        $this->discount( [], Status::PAUSED );

        $this->assertNull( $this->values( 150 )['next_reward'] );
    }

    public function test_a_cap_that_adds_nothing_counts_as_reached() {
        $this->discount(
            [
                'points_per_currency_unit' => 1000,
                'min_points'               => 1,
                'increment'                => 1,
                'max_points_per_order'     => 1005,
            ]
        );

        $next = $this->values( 1001 )['next_reward'];

        $this->assertSame( 1000, $next['goal'], '1,001 and 1,005 points both buy $1.00.' );
        $this->assertStringContainsString( '1.00', wp_strip_all_tags( $next['off'] ) );
    }

    private function values( int $balance ): array {
        return $this->prepared( PointsEarnedEmail::ID, LedgerSource::ORDER, $balance )->get_template_values();
    }
}
