<?php
namespace YayLoyalty\Pro\Renewals;

use YayLoyalty\Engine\Earning\EarningService;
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
 * points (RenewalFallback) keeps them and never also earns the renewal.
 */
final class RenewalTriggers {

    public function register(): void {
        add_filter( 'yayloyalty_order_award_triggers', [ $this, 'filter' ], 10, 2 );
    }

    /**
     * @param string[]  $triggers CampaignTrigger values.
     * @param \WC_Order $order
     * @return string[]
     */
    public function filter( array $triggers, \WC_Order $order ): array {
        if ( ! function_exists( 'wcs_order_contains_renewal' ) || ! wcs_order_contains_renewal( $order ) ) {
            return $triggers;
        }

        $triggers[] = CampaignTrigger::RENEWAL;

        // Decided by the campaign that would pay this order, so one whose conditions don't match keeps order points.
        $campaigns = new CampaignRepository();
        $result    = PointsEngine::build( $campaigns )->evaluate( CampaignTrigger::RENEWAL, ContextFactory::from_order( $order ) );
        $paying    = $result->is_awarded() ? $result->get_campaign() : null;
        $earned    = ( new LedgerRepository() )->earn_rows_for_order( (int) $order->get_id() );

        if ( null === $paying && [] === $earned && self::has_active_replacing( $campaigns ) && self::pays_order_points( $order ) ) {
            self::note_once( $order, __( 'No renewal campaign applied (its conditions or dates). This renewal earns order points instead.', 'yayloyalty' ) );
        }

        $sources          = array_map( static fn( LedgerEntry $row ): string => $row->get_source(), $earned );
        $has_order_points = in_array( LedgerSource::ORDER, $sources, true );

        // A renewal row without order points replaced them, even if its campaign has changed since.
        if ( ! $has_order_points && in_array( LedgerSource::RENEWAL, $sources, true ) ) {
            $triggers = array_diff( $triggers, [ CampaignTrigger::PURCHASE ] );
        } elseif ( null !== $paying && self::replaces_purchase( $paying ) ) {
            $triggers = array_diff( $triggers, [ $has_order_points ? CampaignTrigger::RENEWAL : CampaignTrigger::PURCHASE ] );
        }

        return array_values( array_unique( $triggers ) );
    }

    /** Whether the purchase award would pay: no gate refuses it, a campaign pays, and the daily limit leaves room. */
    private static function pays_order_points( \WC_Order $order ): bool {
        if ( ! EarningService::build()->preview( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) )->is_awarded() ) {
            return false;
        }

        return 0 !== EarningService::points_left_today( (int) $order->get_customer_id() );
    }

    public static function replaces_purchase( Campaign $campaign ): bool {
        return ! empty( $campaign->get_config()['replace_purchase'] );
    }

    /** Adds $note unless the order already has it, so a re-completed order isn't noted twice. */
    public static function note_once( \WC_Order $order, string $note ): void {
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
