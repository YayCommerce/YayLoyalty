<?php
namespace YayLoyalty\Pro\Referrals;

defined( 'ABSPATH' ) || exit;

/** The orders a friend already spent the referral discount on. It is for one order only. */
final class ReferralDiscountOrders {

    /** Statuses that give the discount back, or never took it. A trashed order is in no list wc_get_order_statuses() returns. */
    private const NOT_A_USE = [ 'failed', 'cancelled', 'checkout-draft' ];

    /**
     * The friend's orders that carry $code, besides $exclude_order_id and an order $cart is only trying to pay again.
     *
     * @return \WC_Order[]
     */
    public static function carrying( string $code, int $friend_user_id, ?int $exclude_order_id, ?\WC_Cart $cart = null ): array {
        $statuses = array_map(
            static fn( string $status ): string => preg_replace( '/^wc-/', '', $status ),
            array_keys( wc_get_order_statuses() )
        );
        $orders   = wc_get_orders(
            [
                'customer_id' => $friend_user_id,
                'status'      => array_values( array_diff( $statuses, self::NOT_A_USE ) ),
                'limit'       => -1,
            ]
        );

        return array_values(
            array_filter(
                $orders,
                static fn( \WC_Order $order ): bool => (int) $order->get_id() !== $exclude_order_id
                    && in_array( $code, array_map( 'wc_format_coupon_code', $order->get_coupon_codes() ), true )
                    && ( null === $cart || ! self::is_retry( $order, $cart ) )
            )
        );
    }

    /** Whether the friend can still pay or cancel this order, so it only holds the discount. */
    public static function is_unpaid( \WC_Order $order ): bool {
        return $order->has_status( 'pending' );
    }

    /**
     * Whether $cart is $order's own cart, back from an unfinished payment. The total isn't compared: shipping and tax
     * change while the friend fills in the address.
     */
    private static function is_retry( \WC_Order $order, \WC_Cart $cart ): bool {
        $session = WC()->session;

        if ( ! self::is_unpaid( $order ) || ! $session instanceof \WC_Session ) {
            return false;
        }

        $order_id = absint( $session->get( 'order_awaiting_payment' ) );
        $order_id = $order_id > 0 ? $order_id : absint( $session->get( 'store_api_draft_order' ) );

        return (int) $order->get_id() === $order_id && self::order_quantities( $order ) === self::cart_quantities( $cart );
    }

    /** @return array<string, float> Quantity by "product:variation". */
    private static function order_quantities( \WC_Order $order ): array {
        $quantities = [];

        foreach ( $order->get_items() as $item ) {
            if ( $item instanceof \WC_Order_Item_Product ) {
                $key                = $item->get_product_id() . ':' . $item->get_variation_id();
                $quantities[ $key ] = ( $quantities[ $key ] ?? 0.0 ) + (float) $item->get_quantity();
            }
        }

        ksort( $quantities );

        return $quantities;
    }

    /** @return array<string, float> Quantity by "product:variation". */
    private static function cart_quantities( \WC_Cart $cart ): array {
        $quantities = [];

        foreach ( $cart->get_cart() as $item ) {
            $key                = (int) $item['product_id'] . ':' . (int) $item['variation_id'];
            $quantities[ $key ] = ( $quantities[ $key ] ?? 0.0 ) + (float) $item['quantity'];
        }

        ksort( $quantities );

        return $quantities;
    }
}
