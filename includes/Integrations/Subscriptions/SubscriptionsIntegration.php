<?php
namespace YayLoyalty\Integrations\Subscriptions;

use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Redemption\CommitWriter;
use YayLoyalty\Utils\SingletonTrait;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce Subscriptions totals what later renewals will charge on a clone of the cart, its recurring cart, with
 * every one-time coupon taken off. A loyalty discount is for the first payment only, so nothing here may touch that
 * clone, nor read its coupon removals as the shopper's. It also copies an order's meta to the subscription and on to
 * each renewal, which earns and stages points of its own.
 */
final class SubscriptionsIntegration {

    use SingletonTrait;

    /** One order's points, never another's. */
    private const ORDER_POINTS_META = [
        PendingPoints::META_PENDING,
        PendingPoints::META_PENDING_USER,
        PendingPoints::META_RELEASED_AT,
        PendingPoints::META_EARNED,
        PendingPoints::META_CAMPAIGN,
        PendingPoints::META_COUNTED_REFUNDS,
        PendingPoints::META_AWARD_BASIS,
        CommitWriter::META_POINTS,
        CommitWriter::META_VALUE,
        CommitWriter::META_CLAIM_DUE,
    ];

    protected function __construct() {
        // Each renewal too, not only the subscription: one created before this filter already carries the meta.
        foreach ( [ 'subscription', 'renewal_order', 'resubscribe_order' ] as $type ) {
            add_filter( 'wc_subscriptions_' . $type . '_data', [ self::class, 'without_order_points' ] );
        }
    }

    /**
     * @param mixed $data Meta key to value, as Subscriptions copies it.
     * @return mixed
     */
    public static function without_order_points( $data ) {
        return is_array( $data ) ? array_diff_key( $data, array_flip( self::ORDER_POINTS_META ) ) : $data;
    }

    /** Whether $cart is a recurring cart, not the shopper's. Subscriptions sets the key on the clone. */
    public static function is_recurring_cart( \WC_Cart $cart ): bool {
        return ! empty( $cart->recurring_cart_key );
    }

    /** Whether a recurring cart's totals are running, for a hook that isn't given the cart. */
    public static function is_totalling_recurring_cart(): bool {
        return is_callable( [ 'WC_Subscriptions_Cart', 'get_calculation_type' ] ) && 'recurring_total' === \WC_Subscriptions_Cart::get_calculation_type();
    }
}
