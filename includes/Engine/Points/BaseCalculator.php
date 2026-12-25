<?php
namespace YayLoyalty\Engine\Points;

use YayLoyalty\Models\Campaign;

defined( 'ABSPATH' ) || exit;

/**
 * The base-currency amount a purchase campaign earns on: included lines' totals after every
 * discount, merchant coupons and our own points discount and reward coupons alike.
 */
final class BaseCalculator {

    public function compute( Campaign $campaign, Context $ctx ): float {
        $config = $campaign->get_config();

        $included = 0.0; // What we earn on, order currency.

        foreach ( $ctx->get_line_items() as $item ) {
            if ( ! self::includes_line( $campaign, $item ) ) {
                continue;
            }

            $included += $item->get_total();

            if ( ! empty( $config['include_tax'] ) ) {
                $included += $item->get_tax_total();
            }
        }

        $base = max( 0.0, $included * $ctx->get_to_base_factor() );

        /**
         * Base-currency amount a purchase campaign earns on.
         *
         * @param float    $base
         * @param Campaign $campaign
         * @param Context  $ctx
         */
        return (float) apply_filters( 'yayloyalty_earning_base_amount', $base, $campaign, $ctx );
    }

    /**
     * What an award's base counted, for PendingPoints::META_AWARD_BASIS: a later refund is shared by it, not by the campaign as it is then.
     *
     * @return array{counted: array<int, array{product: int, amount: float}>, with_tax: bool} `counted` is order item id => its product and the amount scored; a key below 0 is an item not saved yet (PendingPoints::name_lines_once_saved()).
     */
    public static function basis( Campaign $campaign, Context $ctx ): array {
        $counted  = [];
        $with_tax = ! empty( $campaign->get_config()['include_tax'] );

        foreach ( $ctx->get_line_items() as $item ) {
            if ( null !== $item->get_item_id() && self::includes_line( $campaign, $item ) ) {
                $counted[ $item->get_item_id() > 0 ? $item->get_item_id() : -1 - count( $counted ) ] = [
                    // The item answers 0 once its product is deleted; the stored id stays.
                    'product' => $item->get_product_id() > 0 ? $item->get_product_id() : (int) wc_get_order_item_meta( $item->get_item_id(), '_product_id' ),
                    'amount'  => $item->get_total() + ( $with_tax ? $item->get_tax_total() : 0.0 ),
                ];
            }
        }

        return [
            'counted'  => $counted,
            'with_tax' => $with_tax,
        ];
    }

    /** Whether a line counts toward the campaign's base: not an excluded product, not in an excluded category. */
    public static function includes_line( Campaign $campaign, ContextLineItem $item ): bool {
        $config = $campaign->get_config();

        if ( in_array( $item->get_product_id(), array_map( 'intval', (array) ( $config['excluded_product_ids'] ?? [] ) ), true ) ) {
            return false;
        }

        return ! array_intersect( $item->get_category_ids(), array_map( 'intval', (array) ( $config['excluded_category_ids'] ?? [] ) ) );
    }
}
