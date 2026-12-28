<?php
namespace YayTests\Unit\Pro\Birthday;

use YayLoyalty\Pro\Birthday\BirthdayWindow;
use YayTests\Unit\TestCase;

/**
 * The birthday date maths: which birthday comes next, and which days are due today.
 *
 * @group P-45
 */
final class BirthdayWindowTest extends TestCase {

    /** @return array<string, array{0: int, 1: int, 2: string, 3: string|null, 4: string, 5: int}> */
    public function next_birthdays(): array {
        return [
            'today'                                    => [ 10, 19, '2026-10-19', null, '2026-10-19', 0 ],
            'passed, so next year'                     => [ 10, 18, '2026-10-19', null, '2027-10-18', 364 ],
            'across new year'                          => [ 1, 2, '2026-12-29', null, '2027-01-02', 4 ],
            'Feb 29 waits for a leap year'             => [ 2, 29, '2027-02-28', null, '2028-02-29', 366 ],
            'Feb 29 in a leap year'                    => [ 2, 29, '2028-02-29', null, '2028-02-29', 0 ],
            'paid Dec 31, moved to Jan 1'              => [ 1, 1, '2027-01-01', '2026-12-31', '2028-01-01', 365 ],
            'paid Jun 15, moved to Jun 14'             => [ 6, 14, '2027-06-14', '2026-06-15', '2028-06-14', 366 ],
            'exactly 12 months later'                  => [ 6, 15, '2027-06-15', '2026-06-15', '2027-06-15', 0 ],
            'paid on the day, 7 days early now'        => [ 6, 15, '2027-06-08', '2026-06-15', '2027-06-15', 7 ],
            'paid 7 days early, then 7 days early'     => [ 1, 2, '2026-12-26', '2025-12-26', '2027-01-02', 7 ],
            'paid early, the birthday itself'          => [ 1, 2, '2026-01-02', '2025-12-26', '2027-01-02', 365 ],
            'paid in June 2027, moved to Feb 29'       => [ 2, 29, '2027-07-01', '2027-06-10', '2032-02-29', 1704 ],
            'paid on Feb 29, moved to Feb 28'          => [ 2, 28, '2029-02-28', '2028-02-29', '2029-02-28', 0 ],
            'paid on Feb 29, the next one'             => [ 2, 29, '2028-03-01', '2028-02-29', '2032-02-29', 1460 ],
        ];
    }

    /** @dataProvider next_birthdays */
    public function test_next( int $month, int $day, string $today, ?string $last_bonus, string $date, int $days_until ): void {
        $next = BirthdayWindow::next(
            $month,
            $day,
            new \DateTimeImmutable( $today ),
            null === $last_bonus ? null : new \DateTimeImmutable( $last_bonus )
        );

        $this->assertSame( $date, $next['date']->format( 'Y-m-d' ) );
        $this->assertSame( $days_until, $next['days_until'] );
    }

    public function test_a_day_without_midnight_does_not_cost_the_next_birthday(): void {
        // Santiago's clocks go from 00:00 to 01:00 on 6 September 2026.
        $santiago = new \DateTimeZone( 'America/Santiago' );
        $paid     = ( new \DateTimeImmutable( '2026-09-06 12:00', $santiago ) )->setTime( 0, 0 );
        $this->assertSame( '01:00', $paid->format( 'H:i' ) );

        $this->assertSame( 0, BirthdayWindow::next( 9, 6, new \DateTimeImmutable( '2027-09-06', $santiago ), $paid )['days_until'] );
    }

    public function test_due_days_spans_new_year(): void {
        $this->assertSame(
            [
                [
                    'month' => 12,
                    'day'   => 30,
                ],
                [
                    'month' => 12,
                    'day'   => 31,
                ],
                [
                    'month' => 1,
                    'day'   => 1,
                ],
            ],
            BirthdayWindow::due_days( new \DateTimeImmutable( '2026-12-30' ), 2 )
        );
    }

    public function test_feb_29_is_due_only_in_a_leap_year(): void {
        $feb_29 = [
            'month' => 2,
            'day'   => 29,
        ];

        $this->assertNotContains( $feb_29, BirthdayWindow::due_days( new \DateTimeImmutable( '2027-02-28' ), 0 ) );
        $this->assertNotContains( $feb_29, BirthdayWindow::due_days( new \DateTimeImmutable( '2028-02-21' ), 7 ) );
        $this->assertContains( $feb_29, BirthdayWindow::due_days( new \DateTimeImmutable( '2028-02-22' ), 7 ) );
    }
}
