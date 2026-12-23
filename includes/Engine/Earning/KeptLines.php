<?php
namespace YayLoyalty\Engine\Earning;

defined( 'ABSPATH' ) || exit;

/** What the shopper keeps of each product line after some of an order's refunds. */
final class KeptLines {

    private const LINE_TYPES = [ 'line_item', 'shipping', 'fee' ];

    /**
     * Each line less its own refunded amounts. A refunded amount that names no items, or is more than its line
     * was worth, comes off every line in proportion, shipping and tax taking their share too, as it is a part of the whole order.
     *
     * @param \WC_Order_Refund[] $refunds Those to take off; a line keeps everything without any.
     * @return array<int|string, array{total: float, tax: float}> Order item id => what is left; below 0 only for a line ordered below 0, as a trade-in.
     */
    public static function after( \WC_Order $order, array $refunds ): array {
        $totals   = [];
        $taxes    = [];
        $itemised = 0.0;
        $spread   = 0.0;
        $cent     = pow( 10, -wc_get_price_decimals() );

        foreach ( $refunds as $refund ) {
            $lines = $refund->get_items( self::LINE_TYPES );
            $named = 0.0;

            foreach ( $lines as $line ) {
                // Refund lines carry negative amounts; a refunded discount fee carries a positive one, and lowers the sum.
                $total   = - (float) $line->get_total();
                $tax     = - (float) $line->get_total_tax();
                $named  += $total + $tax;
                $item_id = (int) $line->get_meta( '_refunded_item_id' );

                $totals[ $item_id ] = ( $totals[ $item_id ] ?? 0.0 ) + $total;
                $taxes[ $item_id ]  = ( $taxes[ $item_id ] ?? 0.0 ) + $tax;
            }

            $itemised += $named;
            // The amount is rounded and its lines may not be: up to a cent a line is rounding, not an unnamed amount.
            $spread += self::beyond_rounding( (float) $refund->get_amount() - $named, $cent * count( $lines ) );
        }

        $kept   = [];
        $excess = 0.0;

        foreach ( $order->get_items( self::LINE_TYPES ) as $item_id => $item ) {
            $total = (float) $item->get_total() - ( $totals[ $item_id ] ?? 0.0 );
            $tax   = (float) $item->get_total_tax() - ( $taxes[ $item_id ] ?? 0.0 );
            $over  = 0.0;

            // Only what a refund took is held at 0: a line ordered below 0 stays as it is.
            if ( isset( $totals[ $item_id ] ) && (float) $item->get_total() >= 0 ) {
                // What was entered beyond the line's total comes off its own tax, and beyond its tax off its own total.
                $tax   += min( 0.0, $total );
                $total  = max( 0.0, $total );
                $over   = self::beyond_rounding( -$tax, $cent );
                $tax    = max( 0.0, $tax );
                $own    = min( $over, $total );
                $total -= $own;
                $over  -= $own;
            }

            $excess += $over;

            if ( $item instanceof \WC_Order_Item_Product ) {
                $kept[ $item_id ] = [
                    'total' => $total,
                    'tax'   => $tax,
                ];
            }
        }

        $spread += $excess;
        $left    = (float) $order->get_total() - $itemised + $excess;
        $share   = $spread > 0 && $left > 0 ? max( 0.0, 1 - $spread / $left ) : 1.0;

        return array_map(
            static fn( array $line ): array => [
                'total' => $line['total'] * $share,
                'tax'   => $line['tax'] * $share,
            ],
            $kept
        );
    }

    /** $amount, or 0 when it is no more than $tolerance, float error aside. */
    private static function beyond_rounding( float $amount, float $tolerance ): float {
        $amount = round( $amount, 6 );

        return $amount > round( $tolerance, 6 ) ? $amount : 0.0;
    }
}
