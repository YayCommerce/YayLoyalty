<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\OrderStatus;

defined( 'ABSPATH' ) || exit;

/**
 * A shopper's milestone standing, read now: completed orders, their spend net of refunds, and whether an earlier order counts.
 * Orders placed before the account's loyalty data was erased belong to the erased record and never count.
 */
final class MilestoneStanding {

    /**
     * Spend counts only orders in the store currency.
     *
     * @param int|null $without_order_id An order left out, to read the standing before it.
     * @return array{count: int, spend: float, has_earlier_order: bool}
     */
    public static function for_user( int $user_id, ?int $without_order_id ): array {
        if ( $user_id <= 0 ) {
            return [
                'count'             => 0,
                'spend'             => 0.0,
                'has_earlier_order' => false,
            ];
        }

        $exclude  = $without_order_id ? [ $without_order_id ] : [];
        $currency = (string) get_option( 'woocommerce_currency' );
        // TODO(customer-facts-query): count and sum in SQL if long histories get slow.
        $orders = self::orders( $user_id, OrderStatus::paid(), $exclude, -1 );
        $spend  = 0.0;

        foreach ( $orders as $order ) {
            if ( (string) $order->get_currency() === $currency ) {
                // The cached refunded total can still count a deleted refund: read the stored refunds when it shows any.
                $refunded = (float) $order->get_total_refunded() > 0 ? Reversal::refund_state( $order )[1] : 0.0;
                $spend   += (float) $order->get_total() - $refunded;
            }
        }

        return [
            'count'             => count( $orders ),
            'spend'             => $spend,
            'has_earlier_order' => [] !== $orders || [] !== self::orders( $user_id, [ 'refunded' ], $exclude, 1 ),
        ];
    }

    /**
     * A trigger's standing as MilestoneSteps compares it; a first order's is 1 once another order counts.
     *
     * @param array{count: int, spend: float, has_earlier_order: bool} $standing for_user().
     */
    public static function of( string $trigger, array $standing ): float {
        switch ( $trigger ) {
            case CampaignTrigger::SPEND_MILESTONE:
                return $standing['spend'];
            case CampaignTrigger::ORDER_COUNT:
                return (float) $standing['count'];
            default:
                return $standing['has_earlier_order'] ? 1.0 : 0.0;
        }
    }

    /** Whether a First order step is behind the shopper: one completed or refunded order, read with one row. */
    public static function has_order( int $user_id ): bool {
        return $user_id > 0 && [] !== self::orders( $user_id, array_merge( OrderStatus::paid(), [ 'refunded' ] ), [], 1 );
    }

    /**
     * @param string[] $statuses
     * @param int[]    $exclude
     * @return \WC_Order[]
     */
    private static function orders( int $user_id, array $statuses, array $exclude, int $limit ): array {
        $query     = [
            'customer_id' => $user_id,
            'status'      => $statuses,
            'exclude'     => $exclude, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- at most one order id.
            'limit'       => $limit,
            'return'      => 'objects',
        ];
        $erased_at = ErasedAccount::erased_at( $user_id );

        if ( null !== $erased_at ) {
            $query['date_created'] = '>' . $erased_at;
        }

        return (array) wc_get_orders( $query );
    }
}
