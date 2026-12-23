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
        return self::pick( $count );
    }

    /** @return \WC_Product[] The newest products on sale that a customer can buy, up to $count. */
    public static function on_sale( int $count ): array {
        $ids = wc_get_product_ids_on_sale();

        return $ids ? self::pick( $count, [ 'include' => $ids ] ) : [];
    }

    /**
     * @param array<string, mixed> $query wc_get_products() arguments that narrow the choice.
     * @return \WC_Product[]
     */
    private static function pick( int $count, array $query = [] ): array {
        $picks = [];
        $ids   = wc_get_products(
            $query + [
                'return'       => 'ids',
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

        // Built one by one: this runs for every email.
        foreach ( $ids as $id ) {
            $product = wc_get_product( $id );

            if ( $product && $product->is_purchasable() ) {
                $picks[] = $product;
            }

            if ( count( $picks ) === $count ) {
                break;
            }
        }

        return $picks;
    }

    /**
     * The points the customer would earn by buying one of each product in one order. A variable product counts at
     * its cheapest variation, and never more than the daily limit leaves today. 0 when one can't be scored, or on failure.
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

            $left_today = EarningService::points_left_today( $user_id );

            if ( ! $lines || 0 === $left_today ) {
                return 0;
            }

            $points = EarningService::build()->preview( CampaignTrigger::PURCHASE, ContextFactory::from_products( $lines, $user_id ) )->get_points();

            return null === $left_today ? $points : min( $points, $left_today );
        } catch ( \Throwable $e ) {
            // A broken estimate must never stop the email.
            Log::warning( 'ProductPicks', 'bundle estimate failed: ' . $e->getMessage() );

            return 0;
        }
    }
}
