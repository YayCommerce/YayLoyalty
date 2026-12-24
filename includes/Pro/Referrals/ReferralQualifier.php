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
        // The store's decimals are its own currency's: another currency's order is refunded to the hundredth.
        $cent = (string) get_option( 'woocommerce_currency' ) === $order->get_currency() ? pow( 10, -CurrencyRate::base_decimals() ) : 0.01;

        foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
            $rounded   = self::rounded_off( $item, $refunds, 'get_total', $cent );
            $subtotal -= (float) $item->get_subtotal() * ( 1 - self::share( $kept[ $item_id ]['total'], $rounded, (float) $item->get_total() ) );

            if ( $with_tax ) {
                $rates     = count( array_filter( $item->get_taxes()['total'] ?? [] ) );
                $rounded   = self::rounded_off( $item, $refunds, 'get_total_tax', $cent * max( 1, $rates ) );
                $subtotal += (float) $item->get_subtotal_tax() * self::share( $kept[ $item_id ]['tax'], $rounded, (float) $item->get_total_tax() );
            }
        }

        return CurrencyRate::to_base( $subtotal, (string) $order->get_currency(), $order );
    }

    /**
     * What refunds that name a quantity took from the line beyond that quantity's exact part, as refunds are often entered
     * to the cent: one of two units sold for 90.01 as 45.01. An amount further off than $tolerance counts as entered.
     *
     * @param \WC_Order_Refund[] $refunds
     * @param string             $getter  The item method that reads the amount: get_total or get_total_tax.
     */
    private static function rounded_off( \WC_Order_Item_Product $item, array $refunds, string $getter, float $tolerance ): float {
        $rounded = 0.0;

        foreach ( $refunds as $refund ) {
            foreach ( $refund->get_items( 'line_item' ) as $line ) {
                $quantity = abs( (float) $line->get_quantity() );

                if ( (int) $line->get_meta( '_refunded_item_id' ) !== (int) $item->get_id() || 0.0 === $quantity * (float) $item->get_quantity() ) {
                    continue;
                }

                $beyond   = - (float) $line->$getter() - (float) $item->$getter() * $quantity / (float) $item->get_quantity();
                $rounded += round( abs( $beyond ), 6 ) < $tolerance ? $beyond : 0.0;
            }
        }

        return $rounded;
    }

    /** The share of a line's amount that is left, with what rounding took of it; all of a free line, and nothing of one refunded whole. */
    private static function share( float $kept, float $rounded, float $ordered ): float {
        if ( 0.0 === $ordered ) {
            return 1.0;
        }

        return 0.0 === round( $kept, 6 ) ? 0.0 : ( $kept + $rounded ) / $ordered;
    }
}
