<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Integrations\YayCurrency\OrderRateSnapshot;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\CurrencyRate;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * A shopper's milestone standing, read now: completed orders, their spend net of refunds, and whether an earlier order counts.
 * Only the account's own orders count: not one placed before its loyalty data was erased (it belongs to the erased
 * record), or one placed at this store's checkout as a guest and paid before the account existed (assigned to it later).
 * An imported or admin-made order counts whenever it was paid, so a store moved from another platform keeps its history.
 * A guest order the shopper claimed from My Points is their own, whenever it was paid.
 * An order that paid its points to another customer before staff moved it here doesn't count: it can pay this one no step.
 */
final class MilestoneStanding {

    /** How orders placed at this store's checkout record it (`created_via`): classic and block. */
    private const CHECKOUT_SOURCES = [ 'checkout', 'store-api' ];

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

        $exclude = $without_order_id ? [ $without_order_id ] : [];
        // TODO(customer-facts-query): count and sum in SQL if long histories get slow.
        $orders = self::orders( $user_id, OrderStatus::paid(), $exclude, -1 );
        $spend  = 0.0;
        $count  = 0;

        foreach ( $orders as $order ) {
            $spend += self::spend_of( $order );
            // One refunded in full and still completed pays no step, so it must not use one up either.
            $count += (float) $order->get_total_refunded() > 0 && Reversal::is_all_refunded( $order ) ? 0 : 1;
        }

        return [
            'count'             => $count,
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

    /**
     * The standing once an open order completes: one more order, its spend, and an order behind the shopper.
     *
     * @param array{count: int, spend: float, has_earlier_order: bool} $standing for_user() without the order.
     * @return array{count: int, spend: float, has_earlier_order: bool}
     */
    public static function with_order( array $standing, \WC_Order $order ): array {
        return [
            'count'             => $standing['count'] + 1,
            'spend'             => $standing['spend'] + self::spend_of( $order ),
            'has_earlier_order' => true,
        ];
    }

    /** Whether a First order step is behind the shopper: one completed or refunded order, read with one row. */
    public static function has_order( int $user_id ): bool {
        return $user_id > 0 && [] !== self::orders( $user_id, array_merge( OrderStatus::paid(), [ 'refunded' ] ), [], 1 );
    }

    /**
     * Whether a guest placed the order at this store's checkout and paid it before the account existed, so it was
     * assigned to the account later. Paid, not created: block checkout creates the order before the account a shopper registers with it.
     *
     * @param int|null $joined When the account was registered, as a timestamp; null when unknown.
     */
    private static function assigned_later( \WC_Order $order, ?int $joined ): bool {
        $paid = $order->get_date_paid();

        return null !== $joined && null !== $paid && $paid->getTimestamp() < $joined && in_array( (string) $order->get_created_via(), self::CHECKOUT_SOURCES, true );
    }

    /** An order's spend net of refunds in the store currency, at the rate saved on it; 0 for another currency without one. */
    private static function spend_of( \WC_Order $order ): float {
        // Units of the order's currency per base unit. Never the live rate: it moves, and reads 1.0 once YayCurrency is off.
        $rate = (string) $order->get_currency() === (string) get_option( 'woocommerce_currency' ) ? 1.0 : OrderRateSnapshot::read( $order );

        if ( ! CurrencyRate::is_usable( $rate ) ) {
            return 0.0;
        }

        // The cached refunded total can still count a deleted refund: read the stored refunds when it shows any.
        $refunded = (float) $order->get_total_refunded() > 0 ? Reversal::refund_state( $order )[1] : 0.0;

        return ( (float) $order->get_total() - $refunded ) / (float) $rate;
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
            // Newest first, as a later order almost always passes the paid-date rule; by id, so pages never overlap on a shared date.
            'orderby'     => 'ID',
            'order'       => 'DESC',
            'return'      => 'objects',
        ];
        $erased_at = ErasedAccount::erased_at( $user_id );
        $user      = get_userdata( $user_id );
        $joined    = $user && Dates::is_valid( (string) $user->user_registered ) ? Dates::to_timestamp( (string) $user->user_registered ) : null;
        $orders    = [];

        if ( null !== $erased_at ) {
            $query['date_created'] = '>' . $erased_at;
        }

        // The paid-date rule can't be a query arg, as it holds for checkout orders only: filter the rows, a page of $limit at a time when few are wanted.
        for ( $page = 1; ; $page++ ) {
            $batch = (array) wc_get_orders( $query + [ 'paged' => $page ] );

            foreach ( self::without_paid_to_another( $user_id, $batch ) as $order ) {
                if ( ! self::assigned_later( $order, $joined ) ) {
                    $orders[] = $order;
                }
            }

            if ( $limit <= 0 || count( $orders ) >= $limit || count( $batch ) < $limit ) {
                break;
            }
        }

        if ( $limit > 0 ) {
            $orders = array_slice( $orders, 0, $limit );
        }

        // Read apart from the paid-date rule, which a claim was usually paid before.
        foreach ( $claimed as $order_id ) {
            if ( $limit > 0 && count( $orders ) >= $limit ) {
                break;
            }

            $order = wc_get_order( $order_id );

            if ( $order instanceof \WC_Order && (int) $order->get_customer_id() === $user_id && in_array( $order->get_status(), $statuses, true ) && ! ErasedAccount::predates_erase( $order ) ) {
                $orders = array_merge( $orders, self::without_paid_to_another( $user_id, [ $order ] ) );
            }
        }

        return $orders;
    }

    /**
     * @param \WC_Order[] $orders
     * @return \WC_Order[]
     */
    private static function without_paid_to_another( int $user_id, array $orders ): array {
        $paid = ( new LedgerRepository() )->orders_paid_to_another( array_map( static fn( \WC_Order $order ) => (int) $order->get_id(), $orders ), $user_id );

        return array_filter( $orders, static fn( \WC_Order $order ) => ! in_array( (int) $order->get_id(), $paid, true ) );
    }
}
