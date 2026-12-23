<?php
namespace YayLoyalty\Engine\Emails;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/** The products the loyalty emails suggest, and what buying them together would earn. */
final class ProductPicks {

    /** Read past $count, since a product with no price can't be bought and is skipped. */
    private const SPARE = 10;

    /** @return \WC_Product[] The newest products a customer can buy, up to $count. */
    public static function newest( int $count ): array {
        $products = wc_get_products(
            [
                'status'       => 'publish',
                'visibility'   => 'catalog',
                'stock_status' => 'instock',
                // The id breaks ties: imported products share a date, and every read must pick the same ones.
                'orderby'      => [
                    'date' => 'DESC',
                    'ID'   => 'DESC',
                ],
                'limit'        => $count + self::SPARE,
            ]
        );
        $buyable  = array_filter(
            $products,
            static function ( \WC_Product $product ): bool {
                return $product->is_purchasable();
            }
        );

        return array_slice( $buyable, 0, $count );
    }

    /**
     * The points the customer would earn by buying one of each product in one order. A variable product counts at
     * its cheapest variation. 0 when one can't be scored, or on failure.
     *
     * @param \WC_Product[] $products
     */
    public static function bundle_points( array $products, int $user_id ): int {
        $lines = [];

        try {
            foreach ( $products as $product ) {
                $line = $product instanceof \WC_Product_Variable ? wc_get_product( (int) key( $product->get_variation_prices()['price'] ) ) : $product;

                if ( ! $line || ! $line->is_purchasable() ) {
                    return 0;
                }

                $lines[] = $line;
            }

            return $lines ? EarningService::build()->preview( CampaignTrigger::PURCHASE, ContextFactory::from_products( $lines, $user_id ) )->get_points() : 0;
        } catch ( \Throwable $e ) {
            // A broken estimate must never stop the email.
            Log::warning( 'ProductPicks', 'bundle estimate failed: ' . $e->getMessage() );

            return 0;
        }
    }
}
