<?php
/** The two YayWholesale 1.2.4 classes the integration calls, with a 40%-off role for the user the test names. */
namespace YayWholesaleB2B\Helpers {
	final class CustomerHelper {
		/** @var int */
		public static $wholesale_user = 0;

		public static function get_current_user_wholesale_role() {
			return get_current_user_id() === self::$wholesale_user ? [ 'discount' => 40 ] : null;
		}
	}
}

namespace YayWholesaleB2B\Helpers\PricingHelpers {
	final class ShopPricingHelper {
		public static function get_wholesale_price_for_display( $product, $role ) {
			return (float) $product->get_regular_price( 'edit' ) * ( 1 - $role['discount'] / 100 );
		}
	}
}
