<?php
namespace YayLoyalty\Engine\Earning;

defined( 'ABSPATH' ) || exit;

/** What the shopper keeps of each product line after some of an order's refunds. */
final class KeptLines {

    /**
     * Each line less its own refunded amounts. A refunded amount that names no items comes off every line in
     * proportion, shipping and tax taking their share too, as it is a part of the whole order.
     *
     * @param \WC_Order_Refund[] $refunds Those to take off; a line keeps everything without any.
     * @return array<int|string, array{total: float, tax: float}> Order item id => what is left, never below 0.
     */
    public static function after( \WC_Order $order, array $refunds ): array {
        $totals   = [];
        $taxes    = [];
        $itemised = 0.0;
        $unnamed  = 0.0;

        foreach ( $refunds as $refund ) {
            $named = 0.0;

            foreach ( $refund->get_items( [ 'line_item', 'shipping', 'fee' ] ) as $line ) {
                // Refund lines carry negative amounts; a refunded discount fee carries a positive one, and lowers the sum.
                $total   = - (float) $line->get_total();
                $tax     = - (float) $line->get_total_tax();
                $named  += $total + $tax;
                $item_id = (int) $line->get_meta( '_refunded_item_id' );

                $totals[ $item_id ] = ( $totals[ $item_id ] ?? 0.0 ) + $total;
                $taxes[ $item_id ]  = ( $taxes[ $item_id ] ?? 0.0 ) + $tax;
            }

            $itemised += $named;
            // Rounded: float error between the amount and its lines is no unnamed amount.
            $unnamed += max( 0.0, round( (float) $refund->get_amount() - $named, wc_get_price_decimals() ) );
        }

        $left  = (float) $order->get_total() - $itemised;
        $share = $unnamed > 0 && $left > 0 ? max( 0.0, 1 - $unnamed / $left ) : 1.0;
        $kept  = [];

        foreach ( $order->get_items() as $item_id => $item ) {
            if ( $item instanceof \WC_Order_Item_Product ) {
                $kept[ $item_id ] = [
                    'total' => max( 0.0, (float) $item->get_total() - ( $totals[ $item_id ] ?? 0.0 ) ) * $share,
                    'tax'   => max( 0.0, (float) $item->get_total_tax() - ( $taxes[ $item_id ] ?? 0.0 ) ) * $share,
                ];
            }
        }

        return $kept;
    }
}
