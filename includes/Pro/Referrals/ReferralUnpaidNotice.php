<?php
namespace YayLoyalty\Pro\Referrals;

use YayLoyalty\Engine\Redemption\RedemptionService;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the friend, on the cart and checkout pages, which unpaid order has their discount. Printed as the page renders:
 * queued on a totals run, it would repeat or show on another page.
 */
final class ReferralUnpaidNotice {

    private ReferralCartSync $sync;

    public function __construct( ReferralCartSync $sync ) {
        $this->sync = $sync;
    }

    /** Hooked on plugins_loaded. */
    public function register(): void {
        add_action( 'woocommerce_before_cart', [ $this, 'render' ] );
        add_action( 'woocommerce_before_checkout_form', [ $this, 'render' ] );
        add_filter( 'render_block_woocommerce/cart', [ $this, 'prepend' ] );
        add_filter( 'render_block_woocommerce/checkout', [ $this, 'prepend' ] );
    }

    public function render(): void {
        echo wc_kses_notice( $this->markup() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by wc_kses_notice().
    }

    /** The Checkout block also draws the order-pay and order-received pages, which are about another order. */
    public function prepend( string $content ): string {
        return is_wc_endpoint_url() ? $content : $this->markup() . $content;
    }

    private function markup(): string {
        $cart  = RedemptionService::cart();
        $order = null === $cart ? null : $this->sync->unpaid_order_with_discount( $cart );

        if ( null === $order ) {
            return '';
        }

        $text = sprintf(
            /* translators: %s: order number. */
            __( 'Your referral discount is on order #%s, which isn\'t paid yet. Pay for that order, or cancel it to use the discount here.', 'yayloyalty' ),
            $order->get_order_number()
        );
        /* translators: %s: order number. */
        $link = sprintf( __( 'View order #%s', 'yayloyalty' ), $order->get_order_number() );

        return (string) wc_print_notice(
            esc_html( $text ) . ' <a href="' . esc_url( $order->get_view_order_url() ) . '">' . esc_html( $link ) . '</a>',
            'notice',
            [],
            true
        );
    }
}
