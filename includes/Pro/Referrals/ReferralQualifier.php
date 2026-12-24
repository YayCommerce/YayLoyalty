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
        $kept     = KeptLines::after( $order, Reversal::refunds( (int) $order->get_id() ) );
        $with_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );
        $subtotal = (float) $order->get_subtotal();

        foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
            $subtotal -= (float) $item->get_subtotal() * ( 1 - self::share( $kept[ $item_id ]['total'], (float) $item->get_total() ) );

            if ( $with_tax ) {
                $subtotal += (float) $item->get_subtotal_tax() * self::share( $kept[ $item_id ]['tax'], (float) $item->get_total_tax() );
            }
        }

        return CurrencyRate::to_base( $subtotal, (string) $order->get_currency(), $order );
    }

    /** The share of a line's amount that is left; all of a free line. */
    private static function share( float $kept, float $ordered ): float {
        return 0.0 === $ordered ? 1.0 : $kept / $ordered;
    }
}
