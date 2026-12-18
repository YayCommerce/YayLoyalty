<?php
namespace YayLoyalty\Pro\Services;

use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Pro\Licence\PauseLog;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Settings → General "Fraud limits", the daily limit per customer: the award-time cap
 * on what one customer earns automatically in a site-calendar day, across
 * every source. Subscribes to EarningService::AWARD_POINTS_FILTER, so it
 * lowers an award to what is left under the cap and never writes itself.
 *
 * Today's total is gross automatic EARN (LedgerRepository::points_earned_on_site_day with no
 * source): manual adjustments and admin grants for a missed order are neither capped nor counted, and a refund
 * does not free up room. An order that completed during a licence pause and earned later (the pause's
 * catch-up), or as a guest's before it joined the account, counts on the day it completed instead. Signup points
 * leave such a guest order's room alone: the guest was promised its points for creating the account. preview() is not capped, so pending points stay
 * the uncapped best case; the storefront reads left_today() instead.
 *
 * The filter runs inside LedgerService::earn(), under the customer's row
 * lock, so two awards for one customer at the same moment queue and the
 * second sees the first's row.
 */
final class DailyEarningLimit {

    private LedgerRepository $ledger;

    /** @var array<int, string|null> Order id to the start of the site day it completed on, when it counts there, for this request. */
    private static array $completion_days = [];

    public function __construct( LedgerRepository $ledger ) {
        $this->ledger = $ledger;
    }

    /**
     * The `yayloyalty_award_points` subscriber: $points lowered to the cap
     * minus today's EARN total, never below 0. Unchanged when the cap is null
     * (no limit), there is no customer, or there is nothing to award.
     *
     * @param int|string $points The evaluated points, as an earlier subscriber left them; non-numeric counts as 0, as in award().
     */
    public function clamp( $points, string $trigger, Context $ctx ): int {
        $points  = is_numeric( $points ) ? (int) $points : 0;
        $user_id = $ctx->get_user_id();
        $left    = null === $user_id || $points <= 0 ? null : $this->left_on( $user_id, $this->earning_day( $ctx ), self::is_claimed( $user_id, $ctx->get_order_id() ) );

        if ( null === $left ) {
            return $points;
        }

        $allowed = min( $points, $left );

        if ( $allowed < $points ) {
            Log::warning(
                'DailyEarningLimit',
                sprintf( 'user #%d %s: evaluated %d, awarded %d, left today %d', $user_id, $trigger, $points, $allowed, $left )
            );
        }

        return $allowed;
    }

    /**
     * The `yayloyalty_points_left_today` subscriber: the cap minus today's EARN total, never below 0, or null with no cap.
     *
     * @param int|null $left An earlier subscriber's answer; the cap replaces it.
     */
    public function left_today( $left, int $user_id ): ?int { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the filter's signature.
        return $this->left_on( $user_id, self::day_start( Dates::now() ) );
    }

    /** Whether the order was a guest's before it joined the customer's account. */
    private static function is_claimed( int $user_id, ?int $order_id ): bool {
        return null !== $order_id && in_array( $order_id, AccountClaimOrder::claimed( $user_id ), true );
    }

    /**
     * The cap minus what $user_id earned on the site day starting at $day, never below 0, or null with no cap.
     *
     * @param bool $skip_signup Whether points for signing up that day don't count.
     */
    private function left_on( int $user_id, string $day, bool $skip_signup = false ): ?int {
        $cap = SettingsHelper::get_settings()['max_points_per_day'];

        if ( null === $cap ) {
            return null;
        }

        $earned = $this->ledger->points_earned_on_site_day( $user_id, $day, null );

        if ( $skip_signup ) {
            $earned -= $this->ledger->points_earned_on_site_day( $user_id, $day, LedgerSource::SIGNUP );
        }

        if ( ! PauseLog::has_paused() && [] === AccountClaimOrder::claimed( $user_id ) ) {
            return max( 0, $cap - $earned );
        }

        foreach ( $this->ledger->order_earn_rows_since( $user_id, $day ) as $row ) {
            $created = self::day_start( $row->get_created_at() );
            $counted = self::counted_day( $row );

            if ( $created === $day && $counted !== $day ) {
                $earned -= $row->get_points();
            } elseif ( $created !== $day && $counted === $day ) {
                $earned += $row->get_points();
            }
        }

        return max( 0, $cap - $earned );
    }

    /** The start of the site day an award for $ctx counts on: its order's late_completion_day() when that was earlier, else today. */
    private function earning_day( Context $ctx ): string {
        $today     = self::day_start( Dates::now() );
        $completed = self::late_completion_day( $ctx->get_order_id() );

        return null !== $completed && $completed < $today ? $completed : $today;
    }

    /** The start of the site day $row counts on: its order's late_completion_day() when it was awarded later, else the day it was written. */
    private static function counted_day( LedgerEntry $row ): string {
        $created   = self::day_start( $row->get_created_at() );
        $completed = self::late_completion_day( $row->get_order_id() );

        return null !== $completed && $completed < $created ? $completed : $created;
    }

    /** The start of the site day the order completed on, for one that earns after it: a pause's catch-up, or a guest order that joined an account. */
    private static function late_completion_day( ?int $order_id ): ?string {
        if ( null === $order_id ) {
            return null;
        }

        if ( ! array_key_exists( $order_id, self::$completion_days ) ) {
            $order     = wc_get_order( $order_id );
            $completed = $order instanceof \WC_Order ? $order->get_date_completed() : null;
            $utc       = null === $completed ? null : gmdate( Dates::MYSQL_FORMAT, $completed->getTimestamp() );

            $is_late = null !== $utc && ( PauseLog::covers( $utc ) || self::is_claimed( (int) $order->get_customer_id(), $order_id ) );

            self::$completion_days[ $order_id ] = $is_late ? self::day_start( $utc ) : null;
        }

        return self::$completion_days[ $order_id ];
    }

    /** UTC MySQL datetime of the start of the site day holding $utc. */
    private static function day_start( string $utc ): string {
        $start = Dates::site_day_start( $utc );

        return null === $start ? $utc : Dates::to_utc( $start );
    }
}
