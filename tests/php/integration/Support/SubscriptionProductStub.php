<?php
namespace YayTests\Integration\Support;

/**
 * A product of a WooCommerce Subscriptions type, which the tests site doesn't have installed.
 */
final class SubscriptionProductStub extends \WC_Product_Simple {

	/** Makes a saved product one of $type, registered the way WooCommerce Subscriptions registers its types. */
	public static function turn( int $product_id, string $type ): void {
		wp_set_object_terms( $product_id, $type, 'product_type' );
		clean_post_cache( $product_id );
		\WC_Cache_Helper::invalidate_cache_group( 'product_' . $product_id );

		add_filter(
			'product_type_selector',
			static function ( $types ) use ( $type ) {
				return $types + [ $type => $type ];
			}
		);
		add_filter(
			'woocommerce_product_class',
			static function ( $class_name, $product_type ) use ( $type ) {
				return $type === $product_type ? self::class : $class_name;
			},
			10,
			2
		);
	}

	public function get_type() {
		return current( wp_get_object_terms( $this->get_id(), 'product_type', [ 'fields' => 'names' ] ) );
	}
}
