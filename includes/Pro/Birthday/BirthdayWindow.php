<?php
namespace YayLoyalty\Pro\Birthday;

defined( 'ABSPATH' ) || exit;

/**
 * Birthday date maths on site-calendar days. A Feb 29 birthday comes in leap years only, never on Feb 28.
 */
final class BirthdayWindow {

    /**
     * The next birthday that can be paid, on or after $site_today: its date and the days to it. Never one less than
     * 12 months after the last bonus.
     *
     * @param \DateTimeImmutable|null $last_bonus_day The site-calendar day of the last bonus; null when there is none.
     * @return array{date: \DateTimeImmutable, days_until: int}
     */
    public static function next( int $month, int $day, \DateTimeImmutable $site_today, ?\DateTimeImmutable $last_bonus_day = null ): array {
        $today = $site_today->setTime( 0, 0 );
        $from  = null === $last_bonus_day ? $today : max( $today, self::a_year_after( $last_bonus_day ) );
        $year  = (int) $from->format( 'Y' );

        while ( ! checkdate( $month, $day, $year ) || $today->setDate( $year, $month, $day ) < $from ) {
            ++$year;
        }

        $date = $today->setDate( $year, $month, $day );

        return [
            'date'       => $date,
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

    /** The same day a year later; Feb 28 after Feb 29, where PHP would roll over to Mar 1. */
    private static function a_year_after( \DateTimeImmutable $day ): \DateTimeImmutable {
        $is_feb_29 = '02-29' === $day->format( 'm-d' );

        // Midnight last: a day whose clocks change at midnight starts at 01:00, which must not carry over.
        return $day->setDate( (int) $day->format( 'Y' ) + 1, (int) $day->format( 'n' ), $is_feb_29 ? 28 : (int) $day->format( 'j' ) )->setTime( 0, 0 );
    }
}
