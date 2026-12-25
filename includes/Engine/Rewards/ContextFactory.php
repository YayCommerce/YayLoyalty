<?php
namespace YayLoyalty\Engine\Rewards;

use YayLoyalty\Engine\Points\Context as EarnContext;
use YayLoyalty\Engine\Points\ContextFactory as EarnContextFactory;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\CustomerReader;
use YayLoyalty\Utils\CurrencyRate;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the claim Context from WooCommerce and the customer row — the one
 * class on the quote path allowed to touch either, and it can only read:
 * it depends on CustomerReader, which has no write method. The
 * subtotal it reports is net of every other coupon, so the clamp's cart
 * ceiling is what the customer would actually pay.
 */
final class ContextFactory {

    private CustomerReader $customers;

    public function __construct( CustomerReader $customers ) {
        $this->customers = $customers;
    }

    /**
     * The cart-time Context. Postconditions: balance is the customer row's
     * `balance` (0 for a guest or a missing row); discountable_amount = the items'
     * total minus what every other applied coupon takes, computed here and
     * never read from the cart's stored totals, which are stale while
     * WooCommerce is loading coupons; currency = the one the cart is charged
     * in, with its rate; at = Dates::now(); the cart itself, for a handler
     * that dry-runs a coupon on it.
     */
    public function from_cart( \WC_Cart $cart, ?int $user_id, ?int $points_requested ): Context {
        $customer = null === $user_id ? null : $this->customers->find_by_user_id( $user_id );
        $currency = CurrencyRate::current();
        $now      = Dates::now();

        return new Context(
            $user_id,
            null === $customer ? 0 : $customer->get_balance(),
            $points_requested,
            $this->discountable_amount( $cart ),
            $currency,
            $now,
            static fn() => EarnContextFactory::customer_facts( $user_id, $now ),
            $cart,
            CurrencyRate::rate( $currency )
        );
    }

    /**
     * The commit-time Context, built from the order the cart became.
     * Preconditions: $order was just created from the cart; $balance is the
     * customer row's balance read under the lock (never re-read here).
     * Postconditions: points_requested = points_discount_of() turned back
     * into points by Clamp::points_for(), the inverse of the value the cart
     * quoted; discountable_amount = the line items' subtotal minus every other
     * coupon line, on the basis prices were entered (tax included or not);
     * at = Dates::now(); the rate saved on the order, else the live one.
     */
    public function from_order( \WC_Order $order, Reward $reward, int $balance ): Context {
        $user_id = (int) $order->get_customer_id();
        $rate    = CurrencyRate::rate( $order->get_currency(), $order );

        return new Context(
            $user_id > 0 ? $user_id : null,
            $balance,
            Clamp::points_for( $this->points_discount_of( $order, $reward ), $reward, $rate ),
            max( 0.0, $this->items_subtotal( $order ) - ( $this->coupon_discounts_of( $order ) - $this->line_discount_of( $order, $reward->get_coupon_code() ) ) ),
            $order->get_currency(),
            Dates::now(),
            self::facts_loader( $order ),
            null,
            $rate
        );
    }

    /**
     * The commit-time Context for one reward coupon line of the order.
     * Preconditions as for from_order(). Postconditions: points_requested
     * null (the cost is fixed); discountable_amount = the line items' subtotal minus
     * every coupon line that is not a loyalty one; no cart, so the handler
     * answers the cost and the commit checks the line's own discount.
     */
    public function from_order_line( \WC_Order $order, Reward $reward, int $balance ): Context {
        $user_id = (int) $order->get_customer_id();
        $loyalty = 0.0;

        foreach ( $order->get_coupon_codes() as $code ) {
            if ( EarnContext::is_loyalty_code( (string) $code ) ) {
                $loyalty += $this->line_discount_of( $order, (string) $code );
            }
        }

        return new Context(
            $user_id > 0 ? $user_id : null,
            $balance,
            null,
            max( 0.0, $this->items_subtotal( $order ) - ( $this->coupon_discounts_of( $order ) - $loyalty ) ),
            $order->get_currency(),
            Dates::now(),
            self::facts_loader( $order ),
            null,
            CurrencyRate::rate( $order->get_currency(), $order )
        );
    }

    /** The order's customer's facts as of now, the order itself left out, so the commit re-check sees what the cart saw. */
    private static function facts_loader( \WC_Order $order ): \Closure {
        $user_id  = (int) $order->get_customer_id();
        $order_id = (int) $order->get_id();
        $now      = Dates::now();

        return static fn() => EarnContextFactory::customer_facts( $user_id > 0 ? $user_id : null, $now, $order_id );
    }

    /**
     * What the flexible discount takes off the order. 0 without its line. WooCommerce rounds the line's discount and its
     * tax down apart (7.975 + 1.595 is kept as 7.97 + 1.59), so when that lost the last cent, the amount is the one the
     * cart's coupon had, which WooCommerce keeps on the line.
     */
    public function points_discount_of( \WC_Order $order, Reward $reward ): float {
        $line = $this->line_discount_of( $order, $reward->get_coupon_code() );

        foreach ( $order->get_items( 'coupon' ) as $item ) {
            $info = $reward->get_coupon_code() === $item->get_code() ? (string) $item->get_meta( 'coupon_info' ) : '';

            if ( '' !== $info ) {
                $coupon = new \WC_Coupon();
                $coupon->set_short_info( $info );
                $lost = (float) $coupon->get_amount( 'edit' ) - $line;

                return $line > 0 && $lost > 0 && round( $lost * pow( 10, wc_get_price_decimals() ), 6 ) <= 1 ? $line + $lost : $line;
            }
        }

        return $line;
    }

    /** What one coupon code's lines take off the order, on the basis prices were entered: discount tax included when they include tax. 0 without the line. */
    public function line_discount_of( \WC_Order $order, string $code ): float {
        return $this->coupon_discounts_of( $order, $code );
    }

    /** The line items' subtotal before any coupon, on the basis prices were entered. Each line in whole cents of its unrounded tax, as the cart quotes it: its rounded tax can leave the order under the quote. */
    private function items_subtotal( \WC_Order $order ): float {
        $includes_tax = (bool) $order->get_prices_include_tax();
        $subtotal     = 0.0;

        foreach ( $order->get_items( 'line_item' ) as $item ) {
            if ( $item instanceof \WC_Order_Item_Product ) {
                $subtotal += round( wc_add_number_precision( (float) $item->get_subtotal() + ( $includes_tax ? (float) array_sum( $item->get_taxes()['subtotal'] ) : 0.0 ) ) );
            }
        }

        return (float) wc_remove_number_precision( $subtotal );
    }

    /** The order's coupon lines summed on the basis prices were entered; one code's lines when $code is given. */
    private function coupon_discounts_of( \WC_Order $order, ?string $code = null ): float {
        $includes_tax = (bool) $order->get_prices_include_tax();
        $total        = 0.0;

        foreach ( $order->get_items( 'coupon' ) as $item ) {
            if ( $item instanceof \WC_Order_Item_Coupon && ( null === $code || $code === $item->get_code() ) ) {
                $total += (float) $item->get_discount() + ( $includes_tax ? (float) $item->get_discount_tax() : 0.0 );
            }
        }

        return $total;
    }

    /**
     * What is left of the cart's items after every coupon but the loyalty
     * ones. Never calls $cart->get_coupons(): that loads our own coupons,
     * whose amounts are quoted from this method.
     */
    private function discountable_amount( \WC_Cart $cart ): float {
        $discounts = self::cart_discounts( $cart );
        // A coupon takes each line down by whole cents: WC_Discounts::get_discounted_price_in_cents().
        $items_subtotal = (float) wc_remove_number_precision( array_sum( array_map( 'round', wp_list_pluck( $discounts->get_items(), 'price' ) ) ) );
        $coupons        = [];

        foreach ( $cart->get_applied_coupons() as $code ) {
            if ( ! EarnContext::is_loyalty_code( (string) $code ) ) {
                $coupons[] = new \WC_Coupon( $code );
            }
        }

        if ( empty( $coupons ) ) {
            return max( 0.0, $items_subtotal );
        }

        foreach ( self::in_cart_order( $coupons ) as $coupon ) {
            $discounts->apply_coupon( $coupon );
        }

        return max( 0.0, $items_subtotal - (float) array_sum( $discounts->get_discounts_by_coupon() ) );
    }

    /**
     * The cart's discounts on the prices WC_Cart_Totals discounts, which `new \WC_Discounts( $cart )` does not see: with
     * prices entered with tax, it takes the store's tax off for a VAT-exempt shopper and swaps it for the shopper's own when
     * their rates differ. WC_Cart_Totals is final, so its maths is repeated here, on unrounded taxes as it does.
     */
    public static function cart_discounts( \WC_Cart $cart ): \WC_Discounts {
        $discounts = new \WC_Discounts( $cart );

        if ( ! wc_prices_include_tax() ) {
            return $discounts;
        }

        $customer  = $cart->get_customer();
        $is_exempt = $customer && $customer->get_is_vat_exempt();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as its cart totals apply it.
        $is_adjusted = (bool) apply_filters( 'woocommerce_adjust_non_base_location_prices', true );
        $items       = $discounts->get_items();

        foreach ( $items as $item ) {
            if ( 'taxable' !== $item->product->get_tax_status() ) {
                continue;
            }

            $item->tax_class          = $item->product->get_tax_class();
            $item->taxable            = true;
            $item->price_includes_tax = true;

            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as its cart totals apply it.
            $rates      = apply_filters( 'woocommerce_cart_totals_get_item_tax_rates', \WC_Tax::get_rates( $item->tax_class, $customer ), $item, $cart );
            $base_rates = \WC_Tax::get_base_tax_rates( $item->product->get_tax_class( 'unfiltered' ) );

            if ( $is_exempt ) {
                $item->price = round( $item->price - array_sum( \WC_Tax::calc_tax( $item->price, $is_adjusted ? $base_rates : $rates, true ) ) );
            } elseif ( $is_adjusted && $rates !== $base_rates ) {
                $net         = $item->price - array_sum( \WC_Tax::calc_tax( $item->price, $base_rates, true ) );
                $item->price = $net + array_sum( \WC_Tax::calc_tax( $net, $rates, false ) );
            }
        }

        $discounts->set_items( $items );

        return $discounts;
    }

    /**
     * The order WC_Cart_Totals::get_coupons_from_cart() applies coupons in,
     * which decides what a percentage coupon is a percentage of. Also
     * RewardCoupons::probe()'s order for the merchant coupons.
     *
     * @param \WC_Coupon[] $coupons In the order the cart holds them.
     * @return \WC_Coupon[]
     */
    public static function in_cart_order( array $coupons ): array {
        $weights = [
            'fixed_product' => 1,
            'percent'       => 2,
            'fixed_cart'    => 3,
        ];
        $sorted  = [];

        // Before 11.2, WooCommerce breaks the tie by amount even when discounts are sequential.
        $by_position = version_compare( WC_VERSION, '11.2.0', '>=' ) && 'yes' === get_option( 'woocommerce_calc_discounts_sequentially' );

        foreach ( array_values( $coupons ) as $position => $coupon ) {
            $sorted[] = [
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as its cart totals apply it.
                'sort'     => apply_filters( 'woocommerce_coupon_sort', $weights[ $coupon->get_discount_type() ] ?? 0, $coupon ),
                'coupon'   => $coupon,
                'position' => $by_position ? $position : 0,
            ];
        }

        usort(
            $sorted,
            static function ( array $a, array $b ): int {
                if ( $a['sort'] !== $b['sort'] ) {
                    return $a['sort'] < $b['sort'] ? -1 : 1;
                }

                $limit_a = $a['coupon']->get_limit_usage_to_x_items();
                $limit_b = $b['coupon']->get_limit_usage_to_x_items();

                if ( $limit_a !== $limit_b ) {
                    return $limit_a < $limit_b ? -1 : 1;
                }

                if ( $a['position'] !== $b['position'] ) {
                    return $a['position'] < $b['position'] ? -1 : 1;
                }

                if ( $a['coupon']->get_amount() === $b['coupon']->get_amount() ) {
                    return $b['coupon']->get_id() - $a['coupon']->get_id();
                }

                return $a['coupon']->get_amount() < $b['coupon']->get_amount() ? -1 : 1;
            }
        );

        return array_column( $sorted, 'coupon' );
    }
}
