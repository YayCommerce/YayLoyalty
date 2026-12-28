<?php
namespace YayLoyalty\Pro\Referrals;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the discount again when an existing order is paid: a failed order gave it back, and another order may have used
 * it since. The code comes off and the payment stops once, so the friend sees the new total before paying it.
 */
final class ReferralPayGuard {

    /** Before the points adapters (10), which would spend points on a payment this stops. */
    private const PRIORITY = 5;

    /** Hooked on plugins_loaded. */
    public function register(): void {
        add_action( 'woocommerce_before_pay_action', [ $this, 'before_pay' ], self::PRIORITY );
        add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'on_order_processed' ], self::PRIORITY );
    }

    /** The Pay page: an error notice stops WC_Form_Handler::pay_action() before the gateway. */
    public function before_pay( \WC_Order $order ): void {
        $message = self::take_off_used_discount( $order );

        if ( null !== $message ) {
            wc_add_notice( $message, 'error' );
        }
    }

    /**
     * The Store API, for a new order and for an existing one.
     *
     * @throws RouteException When the discount came off, so no payment is taken.
     */
    public function on_order_processed( \WC_Order $order ): void {
        $message = self::take_off_used_discount( $order );

        if ( null !== $message ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the Store API returns the message as JSON; it is never echoed.
            throw new RouteException( 'yayloyalty_referral_discount_used', $message, 409 );
        }
    }

    /** Removes the referral code when another order already used it. Returns what to tell the friend, or null when nothing changed. */
    private static function take_off_used_discount( \WC_Order $order ): ?string {
        foreach ( array_map( 'wc_format_coupon_code', $order->get_coupon_codes() ) as $code ) {
            if ( null === ReferralCoupon::referral_id( $code ) ) {
                continue;
            }

            foreach ( ReferralDiscountOrders::carrying( $code, (int) $order->get_customer_id(), (int) $order->get_id() ) as $other ) {
                if ( ReferralDiscountOrders::is_unpaid( $other ) ) {
                    continue;
                }

                $order->remove_coupon( $code );

                return sprintf(
                    /* translators: %s: order number. */
                    __( 'The referral discount was already used on order #%s, so it was removed from this order. Check the new total.', 'yayloyalty' ),
                    $other->get_order_number()
                );
            }
        }

        return null;
    }
}
