<?php
/**
 * Stand-in for how WooCommerce Subscriptions 9.4.1 totals later renewals, which the tests site doesn't install: while
 * attach() is on, each run of the cart's totals clones the cart, flags the clone, takes its one-time coupons off with
 * WC_Cart::remove_coupon() and totals it.
 */

if ( ! class_exists( 'WC_Subscriptions_Cart' ) ) {
	class WC_Subscriptions_Cart { // phpcs:ignore -- the name WooCommerce Subscriptions uses.

		/** @var string[] The type of each totals run under way, newest first: removing a coupon totals the main cart again inside a recurring run. */
		private static $types = [];

		/** @var \WC_Cart|null The last recurring cart totalled. */
		public static $recurring_cart = null;

		public static function get_calculation_type(): string {
			return self::$types[0] ?? 'none';
		}

		public static function attach(): void {
			self::$recurring_cart = null;
			self::$types          = [];
			add_action( 'woocommerce_before_calculate_totals', [ self::class, 'before' ], 1 );
			add_action( 'woocommerce_before_calculate_totals', [ self::class, 'remove_coupons' ], 10 );
			add_action( 'woocommerce_after_calculate_totals', [ self::class, 'after' ], 1 );
			add_filter( 'woocommerce_calculated_total', [ self::class, 'total_recurring' ], 1000, 2 );
		}

		public static function before( $cart ): void {
			array_unshift( self::$types, empty( $cart->recurring_cart_key ) ? 'none' : 'recurring_total' );
		}

		public static function after(): void {
			array_shift( self::$types );
		}

		public static function remove_coupons( $cart ): void {
			foreach ( 'none' === self::get_calculation_type() ? [] : $cart->get_applied_coupons() as $code ) {
				$cart->remove_coupon( $code );
			}
		}

		public static function total_recurring( $total, $cart ) {
			if ( ! in_array( 'recurring_total', self::$types, true ) ) {
				$recurring                     = clone WC()->cart;
				$recurring->recurring_cart_key = '1_month';
				$recurring->calculate_totals();
				self::$recurring_cart = $recurring;
				WC()->cart->calculate_shipping();
			}

			return $total;
		}
	}
}

if ( ! class_exists( 'WC_Subscriptions_Product' ) ) {
	class WC_Subscriptions_Product { // phpcs:ignore -- the name WooCommerce Subscriptions uses.

		public static function is_subscription( $product ): bool {
			return 'yes' === $product->get_meta( '_yay_tests_subscription' );
		}
	}
}
