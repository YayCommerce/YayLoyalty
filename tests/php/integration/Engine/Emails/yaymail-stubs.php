<?php
/** The YayMail classes the loyalty product block uses; the integration site has no YayMail. */
namespace YayMail\Abstracts {
    if ( ! class_exists( BaseShortcode::class ) ) {
        abstract class BaseShortcode {}
    }
}

namespace YayMail\Models {
    if ( ! class_exists( ProductModel::class ) ) {
        class ProductModel {

            public const DEFAULT_LIMIT = 5;

            /** Marks YayMail Pro. */
            private function get_product_response(): array {
                return [];
            }
        }
    }
}

namespace YayMail\Elements {
    if ( ! class_exists( FeaturedProducts::class ) ) {
        class FeaturedProducts {

            /** The chosen products' ids, in place of YayMail's table. */
            public static function get_layout( array $element ): string {
                return 'product_selections' === $element['data']['product_type'] ? implode( ',', array_column( $element['data']['products'], 'id' ) ) : 'YayMail';
            }
        }
    }
}
