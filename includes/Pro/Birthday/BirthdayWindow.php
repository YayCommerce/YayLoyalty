<?php
namespace YayLoyalty\Pro\Birthday;

defined( 'ABSPATH' ) || exit;

/**
 * Birthday date maths on site-calendar days. A Feb 29 birthday comes in leap years only, never on Feb 28.
 */
final class BirthdayWindow {

    /**
     * The next occurrence of a birthday on or after $site_today: its year, which keys the award, and the days to it.
     *
     * @return array{year: int, days_until: int}
     */
    public static function next( int $month, int $day, \DateTimeImmutable $site_today ): array {
        $today = $site_today->setTime( 0, 0 );
        $year  = (int) $today->format( 'Y' );

        while ( ! checkdate( $month, $day, $year ) || $today->setDate( $year, $month, $day ) < $today ) {
            ++$year;
        }

        $date = $today->setDate( $year, $month, $day );

        return [
            'year'       => $year,
            'days_until' => (int) $today->diff( $date )->days,
        ];
    }

    /**
     * Every birthday whose next occurrence is 0 to $days_before days from $site_today.
     *
     * @return array<int, array{month: int, day: int}>
     */
    public static function due_days( \DateTimeImmutable $site_today, int $days_before ): array {
        $today = $site_today->setTime( 0, 0 );
        $days  = [];

        for ( $offset = 0; $offset <= $days_before; $offset++ ) {
            $date = $today->modify( '+' . $offset . ' days' );

            $days[] = [
                'month' => (int) $date->format( 'n' ),
                'day'   => (int) $date->format( 'j' ),
            ];
        }

        return $days;
    }
}
