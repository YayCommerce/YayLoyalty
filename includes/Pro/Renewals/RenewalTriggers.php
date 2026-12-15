<?php
namespace YayLoyalty\Pro\Renewals;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\LedgerRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the renewal trigger to a completed renewal order's award triggers, and drops its order points
 * when the renewal campaign that pays it is set to replace them. A renewal order that already earned order
 * points keeps them and never also earns the renewal.
 */
final class RenewalTriggers {

    /** Whether this request's checkout save of an early renewal staged nothing. */
    private bool $is_deferred = false;

    public function register(): void {
        add_filter( 'yayloyalty_order_award_triggers', [ $this, 'filter' ], 10, 2 );
        // Before MilestoneAwards (10) adds its bonuses, so only the order points are dropped.
        add_filter( 'yayloyalty_order_pending_points', [ $this, 'on_pending_points' ], 5, 2 );
        // After every bonus: a staged figure is never corrected, so this save must stage nothing at all.
        add_filter( 'yayloyalty_order_pending_points', [ $this, 'defer_early_renewal' ], PHP_INT_MAX );
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'stage_early_renewal' ], 20, 3 );
    }

    /** Stages no order points for an open renewal order whose campaign will replace them, or already did. */
    public function on_pending_points( int $points, \WC_Order $order ): int {
        if ( $points < 1 || ! self::is_renewal( $order ) ) {
            return $points;
        }

        if ( in_array( LedgerSource::RENEWAL, self::sources( ( new LedgerRepository() )->earn_rows_for_order( (int) $order->get_id() ) ), true ) ) {
            return 0;
        }

        $paying = self::paying_campaign( new CampaignRepository(), $order );

        return null !== $paying && self::replaces_purchase( $paying ) ? 0 : $points;
    }

    /** Classic checkout: WooCommerce Subscriptions saves an early renewal before it marks it, so stage_early_renewal() stages it instead. */
    public function defer_early_renewal( int $points ): int {
        if ( ! doing_action( 'woocommerce_checkout_create_order' ) || ! function_exists( 'wcs_cart_contains_early_renewal' ) || ! wcs_cart_contains_early_renewal() ) {
            return $points;
        }

        $this->is_deferred = true;

        return 0;
    }

    /**
     * Stages the deferred early renewal, marked as a renewal by now and not paid yet.
     *
     * @param int       $order_id
     * @param array     $posted_data
     * @param \WC_Order $order
     */
    public function stage_early_renewal( $order_id, $posted_data, $order ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- WooCommerce passes the order last.
        if ( ! $this->is_deferred || ! $order instanceof \WC_Order ) {
            return;
        }

        $this->is_deferred = false;

        /** Documented on OrderListener::STAGE_ACTION. */
        do_action( OrderListener::STAGE_ACTION, $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
    }

    /**
     * @param string[]  $triggers CampaignTrigger values.
     * @param \WC_Order $order
     * @return string[]
     */
    public function filter( array $triggers, \WC_Order $order ): array {
        if ( ! self::is_renewal( $order ) ) {
            return $triggers;
        }

        $triggers[] = CampaignTrigger::RENEWAL;

        $campaigns = new CampaignRepository();
        $paying    = self::paying_campaign( $campaigns, $order );
        $earned    = ( new LedgerRepository() )->earn_rows_for_order( (int) $order->get_id() );

        if ( null === $paying && [] === $earned && self::has_active_replacing( $campaigns ) && self::pays_order_points( $order ) ) {
            self::note_once( $order, __( 'No renewal campaign applied (its conditions or dates). This renewal earns order points instead.', 'yayloyalty' ) );
        }

        $sources          = self::sources( $earned );
        $has_order_points = in_array( LedgerSource::ORDER, $sources, true );

        // A renewal row without order points replaced them, even if its campaign has changed since.
        if ( ! $has_order_points && in_array( LedgerSource::RENEWAL, $sources, true ) ) {
            $triggers = array_diff( $triggers, [ CampaignTrigger::PURCHASE ] );
        } elseif ( null !== $paying && self::replaces_purchase( $paying ) ) {
            $triggers = array_diff( $triggers, [ $has_order_points ? CampaignTrigger::RENEWAL : CampaignTrigger::PURCHASE ] );
        }

        return array_values( array_unique( $triggers ) );
    }

    private static function is_renewal( \WC_Order $order ): bool {
        return function_exists( 'wcs_order_contains_renewal' ) && wcs_order_contains_renewal( $order );
    }

    /**
     * @param LedgerEntry[] $rows
     * @return string[]
     */
    private static function sources( array $rows ): array {
        return array_map( static fn( LedgerEntry $row ): string => $row->get_source(), $rows );
    }

    /** The renewal campaign that would pay this order; null when none does, so one whose conditions don't match keeps order points. */
    private static function paying_campaign( CampaignRepository $campaigns, \WC_Order $order ): ?Campaign {
        $result = PointsEngine::build( $campaigns )->evaluate( CampaignTrigger::RENEWAL, ContextFactory::from_order( $order ) );

        return $result->is_awarded() ? $result->get_campaign() : null;
    }

    /** Whether the purchase award would pay: no gate refuses it, a campaign pays, and the daily limit leaves room. */
    private static function pays_order_points( \WC_Order $order ): bool {
        if ( ! EarningService::build()->preview( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) )->is_awarded() ) {
            return false;
        }

        return 0 !== EarningService::points_left_today( (int) $order->get_customer_id() );
    }

    private static function replaces_purchase( Campaign $campaign ): bool {
        return ! empty( $campaign->get_config()['replace_purchase'] );
    }

    /** Adds $note unless the order already has it, so a re-completed order isn't noted twice. */
    private static function note_once( \WC_Order $order, string $note ): void {
        foreach ( wc_get_order_notes( [ 'order_id' => $order->get_id() ] ) as $existing ) {
            if ( $note === $existing->content ) {
                return;
            }
        }

        $order->add_order_note( $note );
    }

    /** Whether an active renewal campaign replaces order points; a paused or draft one is not skipped, just off. */
    private static function has_active_replacing( CampaignRepository $campaigns ): bool {
        foreach ( $campaigns->all_non_archived() as $campaign ) {
            if ( CampaignTrigger::RENEWAL === $campaign->get_trigger() && Status::ACTIVE === $campaign->get_status() && self::replaces_purchase( $campaign ) ) {
                return true;
            }
        }

        return false;
    }
}
