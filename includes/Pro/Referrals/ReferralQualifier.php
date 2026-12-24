<?php
namespace YayLoyalty\Pro\Referrals;

use YayLoyalty\Engine\Earning\KeptLines;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Utils\CurrencyRate;

defined( 'ABSPATH' ) || exit;

/** Whether a friend's first order earns the advocate their points, and the subtotal its minimum is checked against. */
final class ReferralQualifier {

    /**
     * The reason the order doesn't qualify, or null when it does.
     *
     * @param array<string, mixed> $terms         The referral's terms snapshot.
     * @param float                $subtotal_base minimum_subtotal() in base currency.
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
     * @param float                $subtotal_base minimum_subtotal() in base currency.
     */
    public static function meets_minimum( array $terms, float $subtotal_base ): bool {
        $decimals = CurrencyRate::base_decimals();

        return round( $subtotal_base, $decimals ) >= round( (float) ( $terms['min_order'] ?? 0 ), $decimals );
    }

    /**
     * What refunds left of the order's subtotal, before discounts, as the cart showed it when the minimum was checked:
     * with line tax when the cart displays prices with tax. A line keeps the share of its subtotal that it keeps of its total.
     */
    public static function minimum_subtotal( \WC_Order $order ): float {
        $kept     = KeptLines::after( $order, Reversal::refunds( (int) $order->get_id() ) );
        $with_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );
        $subtotal = 0.0;

        foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
            $total     = (float) $item->get_total();
            $share     = 0.0 === $total ? 1.0 : $kept[ $item_id ]['total'] / $total;
            $subtotal += ( (float) $item->get_subtotal() + ( $with_tax ? (float) $item->get_subtotal_tax() : 0.0 ) ) * $share;
        }

        return $subtotal;
    }
}
