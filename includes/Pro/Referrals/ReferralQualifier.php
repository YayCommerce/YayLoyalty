<?php
namespace YayLoyalty\Pro\Referrals;

use YayLoyalty\Engine\Earning\KeptLines;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Pro\Models\Referral;
use YayLoyalty\Utils\CurrencyRate;

defined( 'ABSPATH' ) || exit;

/** Whether a friend's first order earns the advocate their points, and the subtotal its minimum is checked against. */
final class ReferralQualifier {

    /**
     * The reason the order doesn't qualify, or null when it does.
     *
     * @param array<string, mixed> $terms         The referral's terms snapshot.
     * @param float                $subtotal_base kept_base() of the order.
     * @param string[]             $coupon_codes  The order's coupon codes.
     * @param string               $own_code      This referral's coupon code.
     */
    public static function check( array $terms, float $subtotal_base, array $coupon_codes, string $own_code, string $billing_email, string $advocate_email ): ?string {
        if ( ! self::meets_minimum( $terms, $subtotal_base ) ) {
            return ReferralRejectReason::NOT_QUALIFYING;
        }

        if ( ! empty( $terms['exclude_other_coupons'] ) ) {
            $others = array_diff( array_map( 'strval', $coupon_codes ), [ $own_code ], Context::loyalty_codes( $coupon_codes ) );

            if ( [] !== $others ) {
                return ReferralRejectReason::NOT_QUALIFYING;
            }
        }

        if ( '' !== $advocate_email && 0 === strcasecmp( trim( $billing_email ), trim( $advocate_email ) ) ) {
            return ReferralRejectReason::SELF_REFERRAL;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $terms         The referral's terms snapshot.
     * @param float                $subtotal_base kept_base() of the order.
     */
    public static function meets_minimum( array $terms, float $subtotal_base ): bool {
        $decimals = CurrencyRate::base_decimals();

        return round( $subtotal_base, $decimals ) >= round( (float) ( $terms['min_order'] ?? 0 ), $decimals );
    }

    /** Whether the order is still live and its refunds left at least the referral's minimum. */
    public static function still_qualifies( \WC_Order $order, Referral $referral ): bool {
        return ! $order->has_status( array_merge( [ 'trash' ], OrderStatus::no_points() ) )
            && ! Reversal::left_nothing_to_earn( $order )
            && self::meets_minimum( $referral->get_terms(), self::kept_base( $order ) );
    }

    /**
     * What refunds left of the order's subtotal, before discounts, in base currency at the order's saved rate: as the cart
     * showed it when the minimum was checked, so with line tax when the cart displays prices with tax.
     */
    public static function kept_base( \WC_Order $order ): float {
        $refunds  = Reversal::refunds( (int) $order->get_id() );
        $kept     = KeptLines::after( $order, $refunds );
        $with_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );
        $subtotal = (float) $order->get_subtotal();

        foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
            $rounded   = self::rounded_off( $item, $refunds );
            $subtotal -= (float) $item->get_subtotal() * ( 1 - self::share( $kept[ $item_id ]['total'] + $rounded['total'], (float) $item->get_total() ) );

            if ( $with_tax ) {
                $subtotal += (float) $item->get_subtotal_tax() * self::share( $kept[ $item_id ]['tax'] + $rounded['tax'], (float) $item->get_total_tax() );
            }
        }

        return CurrencyRate::to_base( $subtotal, (string) $order->get_currency(), $order );
    }

    /**
     * What refunds of whole units took from the line beyond those units' exact part, as the order screen refunds in whole
     * cents: one of two units sold for 90.01 is refunded as 45.01. An amount that isn't its units' part is left as entered.
     *
     * @param \WC_Order_Refund[] $refunds
     * @return array{total: float, tax: float}
     */
    private static function rounded_off( \WC_Order_Item_Product $item, array $refunds ): array {
        $rounded = [
            'total' => 0.0,
            'tax'   => 0.0,
        ];

        foreach ( $refunds as $refund ) {
            foreach ( $refund->get_items( 'line_item' ) as $line ) {
                if ( (int) $line->get_meta( '_refunded_item_id' ) !== (int) $item->get_id() || 0 === (int) $line->get_quantity() ) {
                    continue;
                }

                $part  = abs( $line->get_quantity() ) / $item->get_quantity();
                $total = - (float) $line->get_total() - (float) $item->get_total() * $part;
                $tax   = - (float) $line->get_total_tax() - (float) $item->get_total_tax() * $part;

                if ( max( abs( $total ), abs( $tax ) ) < pow( 10, -wc_get_price_decimals() ) ) {
                    $rounded['total'] += $total;
                    $rounded['tax']   += $tax;
                }
            }
        }

        return $rounded;
    }

    /** The share of a line's amount that is left; all of a free line. */
    private static function share( float $kept, float $ordered ): float {
        return 0.0 === $ordered ? 1.0 : $kept / $ordered;
    }
}
