<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Integrations\YayCurrency\OrderRateSnapshot;
use YayLoyalty\Utils\CurrencyRate;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * A shopper's milestone standing, read now: completed orders, their spend net of refunds, and whether an earlier order counts.
 * Only the account's own orders count: not one placed before its loyalty data was erased (it belongs to the erased
 * record), or one paid before the account existed (a guest order assigned to it later). A guest order the shopper
 * claimed from My Points is their own, whenever it was paid.
 */
final class MilestoneStanding {

    /**
     * Spend is in the store currency: another currency's order counts at the rate saved on it at checkout, and not at all without one.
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
            // Units of the order's currency per base unit. Never the live rate: it moves, and reads 1.0 once YayCurrency is off.
            $rate = (string) $order->get_currency() === $currency ? 1.0 : OrderRateSnapshot::read( $order );

            if ( ! CurrencyRate::is_usable( $rate ) ) {
                continue;
            }

            // The cached refunded total can still count a deleted refund: read the stored refunds when it shows any.
            $refunded = (float) $order->get_total_refunded() > 0 ? Reversal::refund_state( $order )[1] : 0.0;
            $spend   += ( (float) $order->get_total() - $refunded ) / (float) $rate;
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
        $claimed   = array_diff( AccountClaimOrder::claimed( $user_id ), $exclude );
        $query     = [
            'customer_id' => $user_id,
            'status'      => $statuses,
            'exclude'     => array_merge( $exclude, $claimed ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- one order id and the shopper's few claims, read below.
            'limit'       => $limit,
            'return'      => 'objects',
        ];
        $erased_at = ErasedAccount::erased_at( $user_id );
        $user      = get_userdata( $user_id );

        if ( null !== $erased_at ) {
            $query['date_created'] = '>' . $erased_at;
        }

        // Paid, not created: block checkout creates the order before the account a shopper registers with it.
        if ( $user && Dates::is_valid( (string) $user->user_registered ) ) {
            $query['date_paid'] = '>=' . Dates::to_timestamp( (string) $user->user_registered );
        }

        $orders = (array) wc_get_orders( $query );

        // Read apart from the paid-date rule, which a claim was usually paid before.
        foreach ( $claimed as $order_id ) {
            if ( $limit > 0 && count( $orders ) >= $limit ) {
                break;
            }

            $order = wc_get_order( $order_id );

            if ( $order instanceof \WC_Order && (int) $order->get_customer_id() === $user_id && in_array( $order->get_status(), $statuses, true ) && ! ErasedAccount::predates_erase( $order ) ) {
                $orders[] = $order;
            }
        }

        return $orders;
    }
}
