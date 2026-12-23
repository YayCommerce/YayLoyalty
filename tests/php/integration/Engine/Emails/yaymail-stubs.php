<?php
/** The two YayMail classes the loyalty product block reads; the integration site has no YayMail. */
namespace YayMail\Abstracts {
    if ( ! class_exists( BaseShortcode::class ) ) {
        abstract class BaseShortcode {}
    }
}

namespace YayMail\Models {
    if ( ! class_exists( ProductModel::class ) ) {
        class ProductModel {

            public const DEFAULT_LIMIT = 5;

            /** @var int[] */
            public static $ids = [];

            public static function get_instance(): self {
                return new self();
            }

            public function get_featured_products(): array {
                return array_map( [ $this, 'get_product_response' ], self::$ids );
            }

            private function get_product_response( int $id ): array {
                return [ 'id' => $id ];
            }
        }
    }
}
