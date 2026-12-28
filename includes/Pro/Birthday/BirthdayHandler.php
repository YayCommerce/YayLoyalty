<?php
namespace YayLoyalty\Pro\Birthday;

use YayLoyalty\Engine\Points\Breakdown;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\Triggers\TriggerHandler;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Flat points once per birthday, at least 12 months apart (BirthdayWindow::next()). The reference is the birthday's
 * full date as a number, e.g. 20280101, so the ledger's idempotency key pays each birthday once however often the
 * run repeats. Rows from before 1.1.2 hold its year.
 */
final class BirthdayHandler implements TriggerHandler {

    /** Context extra: the date of the birthday being paid as Ymd, from BirthdayWindow::next(). */
    public const EXTRA_DATE = 'birthday_date';

    /** Context extra: days from the site's today to that birthday. */
    public const EXTRA_DAYS_UNTIL = 'birthday_days_until';

    public function trigger(): string {
        return CampaignTrigger::BIRTHDAY;
    }

    /** Within this campaign's own early window; the run selects with the widest window of all live campaigns. */
    public function is_eligible( Campaign $campaign, Context $ctx ): bool {
        $days_until = $ctx->get_extra( self::EXTRA_DAYS_UNTIL );

        return null !== $days_until && (int) $days_until <= self::days_before( $campaign );
    }

    /** How many days before the birthday $campaign pays; 0 pays on the day. */
    public static function days_before( Campaign $campaign ): int {
        return (int) ( $campaign->get_config()['days_before'] ?? 0 );
    }

    /**
     * The longest early window of these campaigns, in days.
     *
     * @param Campaign[] $campaigns
     */
    public static function widest_days_before( array $campaigns ): int {
        return max( array_merge( [ 0 ], array_map( [ self::class, 'days_before' ], $campaigns ) ) );
    }

    /**
     * The site-calendar day of the customer's last birthday bonus; null when they never had one. Never after the
     * birthday it paid, so a run that crosses midnight costs nobody the next one.
     */
    public static function last_bonus_day( int $user_id ): ?\DateTimeImmutable {
        $rows = ( new LedgerRepository() )->earn_rows_by_source( $user_id, LedgerSource::BIRTHDAY );

        if ( [] === $rows ) {
            return null;
        }

        $last     = end( $rows );
        $paid_on  = Dates::site_day_start( $last->get_created_at() );
        $birthday = \DateTimeImmutable::createFromFormat( '!Ymd', (string) $last->get_reference_id(), wp_timezone() );

        if ( null === $paid_on || false !== $birthday ) {
            return null === $paid_on ? null : min( $paid_on, $birthday );
        }

        // A row from before 1.1.2 holds only a year, so it can't tell whether its run crossed midnight: allow for that day.
        return $paid_on->modify( '-1 day' );
    }

    public function compute_points( Campaign $campaign, Context $ctx ): Breakdown {
        return Breakdown::flat( $campaign->flat_points() );
    }

    public function advertised_points( Campaign $campaign ): float {
        return (float) $campaign->flat_points();
    }

    public function reference_type(): string {
        return ReferenceType::BIRTHDAY;
    }

    public function reference_id( Context $ctx ): ?int {
        $date = $ctx->get_extra( self::EXTRA_DATE );

        return null !== $date ? (int) $date : null;
    }

    public function source(): string {
        return LedgerSource::BIRTHDAY;
    }
}
