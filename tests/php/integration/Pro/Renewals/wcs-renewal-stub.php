<?php
/**
 * Stand-ins for WooCommerce Subscriptions, which the tests site doesn't install: an order is a renewal
 * when it carries the meta WooCommerce Subscriptions sets on one, and a filter says whether the cart holds an early renewal.
 */

if ( ! function_exists( 'wcs_order_contains_renewal' ) ) {
	/**
	 * @param \WC_Order|int $order
	 */
	function wcs_order_contains_renewal( $order ): bool {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order );

		return $order instanceof \WC_Order && '' !== (string) $order->get_meta( '_subscription_renewal' );
	}
}

if ( ! function_exists( 'wcs_cart_contains_early_renewal' ) ) {
	/** @return bool|array */
	function wcs_cart_contains_early_renewal() {
		return apply_filters( 'yay_tests_cart_contains_early_renewal', false );
	}
}
