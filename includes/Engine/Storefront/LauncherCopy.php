<?php
namespace YayLoyalty\Engine\Storefront;

use YayLoyalty\Enums\RewardType;
use YayLoyalty\Enums\TierMode;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Reward;
use YayLoyalty\Utils\CurrencyRate;
use YayLoyalty\Utils\PointsMath;
use YayLoyalty\Utils\Text;

defined( 'ABSPATH' ) || exit;

/**
 * The launcher's numbers and sentences, formatted for the store: plain text, escaped by the template.
 *
 * Money goes through wc_price() so currency position, symbol and separators follow WooCommerce; the
 * markup it returns is stripped because these strings also land in attributes and aria labels.
 */
final class LauncherCopy {

    public static function points( int $points ): string {
        return SettingsHelper::format_number( $points );
    }

    /**
     * "Create an account", or "… at checkout" where shoppers can only register there.
     *
     * @param string|null $route LauncherPayload::register_route().
     */
    public static function create_account( ?string $route ): string {
        return 'checkout' === $route ? __( 'Create an account at checkout', 'yayloyalty' ) : __( 'Create an account', 'yayloyalty' );
    }

    /** The guest panel's signup step, by register route (LauncherPayload::register_route()). */
    public static function join_free( ?string $route ): string {
        return 'checkout' === $route ? __( 'Join for free at checkout', 'yayloyalty' ) : __( 'Join for free', 'yayloyalty' );
    }

    /** The guest panel's signup step value: "+100 welcome Points". */
    public static function welcome_points( int $points ): string {
        /* translators: 1: number of points with a plus sign, as "+100", 2: the store's points label, as "Points". */
        return sprintf( __( '%1$s welcome %2$s', 'yayloyalty' ), self::signed_points( $points ), SettingsHelper::points_label( $points ) );
    }

    /** The guest panel's purchase step: "Earn Points", with the store's label. */
    public static function earn_points(): string {
        /* translators: %s: the store's plural points label, as "Points". */
        return sprintf( __( 'Earn %s', 'yayloyalty' ), SettingsHelper::points_label_plural() );
    }

    /** "+270" / "−120": signed, with a real minus sign. */
    public static function signed_points( int $points ): string {
        return ( $points < 0 ? '−' : '+' ) . SettingsHelper::format_number( abs( $points ) );
    }

    /** A way to earn's fixed award with its label: "+50 Points". */
    public static function points_gain( int $points ): string {
        /* translators: 1: number of points with a plus sign, as "+50", 2: the store's points label, as "Points". */
        return sprintf( _x( '%1$s %2$s', 'points amount', 'yayloyalty' ), self::signed_points( $points ), SettingsHelper::points_label( $points ) );
    }

    /**
     * A percentage like 15 or 12.5, with every decimal the merchant entered. At most 10 places, which drops float noise.
     * The separators are the store's, as for money ("12,5" with a comma decimal separator). Points rates are
     * never printed with it: earn_rate() and redeem_rate() read them as whole points.
     */
    public static function rate( float $rate ): string {
        $fixed = rtrim( sprintf( '%.10F', $rate ), '0' );

        return SettingsHelper::format_number( $rate, strlen( $fixed ) - strpos( $fixed, '.' ) - 1 );
    }

    /**
     * A catalog reward's one line: what it takes off, or the minimum it needs; what it gives for free shipping and a free product.
     * The config's amounts are in the base currency, so each converts to the shopper's before money().
     */
    public static function coupon_reward_line( Reward $reward ): string {
        $config = $reward->get_config();

        if ( RewardType::FREE_SHIPPING === $reward->get_type() ) {
            return __( 'Free shipping on your order', 'yayloyalty' );
        }

        if ( RewardType::FREE_PRODUCT === $reward->get_type() ) {
            return self::free_product_line( $config );
        }

        if ( RewardType::PERCENT_COUPON === $reward->get_type() ) {
            if ( isset( $config['max_discount'] ) ) {
                /* translators: %s: money amount, as "$10". */
                return sprintf( __( 'Up to %s off your order', 'yayloyalty' ), self::money( self::from_base( (float) $config['max_discount'] ) ) );
            }

            /* translators: %s: a percentage number, as "15". */
            return sprintf( __( '%s%% off your order', 'yayloyalty' ), self::rate( (float) ( $config['percent'] ?? 0 ) ) );
        }

        if ( (float) ( $config['min_order'] ?? 0 ) > 0 ) {
            /* translators: %s: money amount, as "$25". */
            return sprintf( __( 'On orders over %s', 'yayloyalty' ), self::money( self::from_base( (float) $config['min_order'] ) ) );
        }

        /* translators: %s: money amount, as "$5". */
        return sprintf( __( '%s off your order', 'yayloyalty' ), self::money( self::from_base( (float) ( $config['amount'] ?? 0 ) ) ) );
    }

    /** "Free Beanie", or "Free Beanie × 2" for more than one; "Free product" when the product is gone. */
    private static function free_product_line( array $config ): string {
        $id      = (int) ( $config['variation_id'] ?? 0 );
        $product = wc_get_product( $id > 0 ? $id : (int) ( $config['product_id'] ?? 0 ) );
        $name    = $product instanceof \WC_Product ? Text::plain( $product->get_name() ) : __( 'product', 'yayloyalty' );
        $qty     = max( 1, (int) ( $config['qty'] ?? 1 ) );

        if ( $qty > 1 ) {
            /* translators: 1: product name, 2: how many, as "Free Beanie × 2". */
            return sprintf( __( 'Free %1$s × %2$d', 'yayloyalty' ), $name, $qty );
        }

        /* translators: %s: product name, as "Free Beanie". */
        return sprintf( __( 'Free %s', 'yayloyalty' ), $name );
    }

    /** "$98.50", or "$1" for a whole amount. Formats an amount already in the current currency; never converts. */
    public static function money( float $amount ): string {
        $args = floor( $amount ) === $amount ? [ 'decimals' => 0 ] : [];

        return Text::plain( wc_price( $amount, $args ) );
    }

    /**
     * The purchase earn rate in whole points, PointsMath::rate_pair() under the campaign's $rounding: "1 Point / $1",
     * "3 Points / 2 ₫", "1 Point / 25,000 ₫", or for an uneven rate what a round spend earns, "253 Points / $10".
     * A campaign minimum is appended, since an order under it earns nothing.
     */
    public static function earn_rate( float $points_per_unit, float $min_subtotal, string $rounding = PointsMath::ROUND_DOWN ): string {
        list( $points, $amount ) = PointsMath::rate_pair( $points_per_unit, wc_get_price_decimals(), $rounding );

        $line = strtr(
            /* translators: keep every {…} placeholder as it is; each is filled in when the line is shown. */
            __( '{points} {points_label} / {amount}', 'yayloyalty' ),
            [
                '{points}'       => self::points( $points ),
                '{points_label}' => SettingsHelper::points_label( $points ),
                '{amount}'       => self::money( $amount ),
            ]
        );

        if ( $min_subtotal <= 0 ) {
            return $line;
        }

        /* translators: 1: earn-rate sentence, 2: minimum order amount. */
        return sprintf( __( '%1$s on orders of %2$s or more', 'yayloyalty' ), $line, self::money( $min_subtotal ) );
    }

    /**
     * A line with {points} and a {points_label} that agrees with the count, as escaped HTML: the
     * figure in <strong>, with its label when they sit together, and with a leading "+" too ("+{points} {points_label}").
     * For the product-page line and the thank-you card.
     */
    public static function points_sentence_html( string $template, int $points ): string {
        $number = esc_html( self::points( $points ) );
        $label  = esc_html( SettingsHelper::points_label( $points ) );

        // strtr() tries the longest key first, so the widest phrase is bolded as one.
        return strtr(
            esc_html( $template ),
            [
                '+{points} {points_label}' => '<strong>+' . $number . ' ' . $label . '</strong>',
                '{points} {points_label}'  => '<strong>' . $number . ' ' . $label . '</strong>',
                '{points}'                 => '<strong>' . $number . '</strong>',
                '{points_label}'           => $label,
            ]
        );
    }

    /** The launcher button's accessible name and the panel's title. */
    public static function launcher_label(): string {
        return __( 'Rewards', 'yayloyalty' );
    }

    /** The points card's heading: "Your Points". */
    public static function balance_heading(): string {
        /* translators: %s: the store's points label, as "Points". */
        return sprintf( __( 'Your %s', 'yayloyalty' ), SettingsHelper::points_label_plural() );
    }

    /**
     * A member's progress to the next tier, in the launcher's tier line and on My Points: "Top tier" without a next
     * tier, "{n} Points to {next}" while points are needed, else "{next} unlocks with your next earn".
     *
     * @param array{name: string, threshold: int}|null $next The next tier; null at the top tier.
     */
    public static function tier_progress_text( ?array $next, int $needed ): string {
        if ( null === $next ) {
            return __( 'Top tier', 'yayloyalty' );
        }

        if ( $needed > 0 ) {
            /* translators: 1: points with the store's label, as "120 Points", 2: the next tier's name. */
            return sprintf( __( '%1$s to %2$s', 'yayloyalty' ), SettingsHelper::points_text( $needed ), $next['name'] );
        }

        /* translators: %s: the next tier's name. */
        return sprintf( __( '%s unlocks with your next earn', 'yayloyalty' ), $next['name'] );
    }

    /** The progress bar's fill, 0–100. A threshold of 0 is already reached: a full bar, and no division by zero. */
    public static function tier_progress_percent( int $progress, int $threshold ): int {
        return 0 === $threshold ? 100 : min( 100, intdiv( $progress * 100, $threshold ) );
    }

    /** The qualifying window's caption: "Counts Points earned in the last 6 months." */
    public static function tier_window_caption( int $window_months ): string {
        /* translators: 1: the store's points label, as "Points", 2: number of months. */
        return sprintf( __( 'Counts %1$s earned in the last %2$d months.', 'yayloyalty' ), SettingsHelper::points_label_plural(), $window_months );
    }

    /** The calendar period's caption: "Counts Points earned this year." One full sentence per period. */
    public static function tier_period_caption( string $period ): string {
        $label = SettingsHelper::points_label_plural();

        if ( TierMode::CALENDAR_MONTH === $period ) {
            /* translators: %s: the store's points label, as "Points". */
            return sprintf( __( 'Counts %s earned this month.', 'yayloyalty' ), $label );
        }

        if ( TierMode::CALENDAR_QUARTER === $period ) {
            /* translators: %s: the store's points label, as "Points". */
            return sprintf( __( 'Counts %s earned this quarter.', 'yayloyalty' ), $label );
        }

        /* translators: %s: the store's points label, as "Points". */
        return sprintf( __( 'Counts %s earned this year.', 'yayloyalty' ), $label );
    }

    /**
     * A tier's earn multiplier: "1.5× Points" for "1.50", "2× Points" for "2.00".
     *
     * @param string $multiplier Tier's decimal string.
     */
    public static function tier_multiplier( string $multiplier ): string {
        /* translators: 1: the multiplier, as "1.5", 2: the store's points label, as "Points". */
        return sprintf( __( '%1$s× %2$s', 'yayloyalty' ), self::multiplier_number( $multiplier ), SettingsHelper::points_label_plural() );
    }

    /** A tier's decimal multiplier without trailing zeros: "1.5" for "1.50", "2" for "2.00". */
    public static function multiplier_number( string $multiplier ): string {
        return false === strpos( $multiplier, '.' ) ? $multiplier : rtrim( rtrim( $multiplier, '0' ), '.' );
    }

    /** The guest card's heading off a product page. */
    public static function signed_out_prompt(): string {
        /* translators: %s: the store's points label, as "Points". */
        return sprintf( __( 'Sign in to earn %s on this order', 'yayloyalty' ), SettingsHelper::points_label_plural() );
    }

    /** The empty points history, in the launcher and on the account tab. */
    public static function no_activity(): string {
        /* translators: %s: the store's points label, as "Points". */
        return sprintf( __( 'No %s activity yet.', 'yayloyalty' ), SettingsHelper::points_label_plural() );
    }

    /** The daily earning limit under the ways to earn: '' with no limit, "You can earn 40 Points more today." below it, a reached line at 0. */
    public static function daily_limit_line( ?int $left_today ): string {
        if ( null === $left_today ) {
            return '';
        }

        if ( 0 === $left_today ) {
            /* translators: %s: the store's plural points label, e.g. "Points". */
            return sprintf( __( 'You\'ve reached today\'s earning limit. Earn more %s tomorrow.', 'yayloyalty' ), SettingsHelper::points_label_plural() );
        }

        /* translators: %s: points with label, e.g. "40 Points". */
        return sprintf( __( 'You can earn %s more today.', 'yayloyalty' ), SettingsHelper::points_text( $left_today ) );
    }

    /**
     * "100 points = $1" in whole points, with the merchant's label: PointsMath::rate_pair() rounded up, the points
     * that money costs as Clamp::points_for() charges them. A rate below 1 reads per point: "1 Point = 25,000 ₫".
     */
    public static function redeem_rate( float $points_per_unit ): string {
        list( $points, $amount ) = PointsMath::rate_pair( $points_per_unit, wc_get_price_decimals(), PointsMath::ROUND_UP );

        /* translators: 1: points per unit of currency, 2: the store's points label, 3: money amount. */
        return sprintf( __( '%1$s %2$s = %3$s', 'yayloyalty' ), self::points( $points ), SettingsHelper::points_label( $points ), self::money( $amount ) );
    }

    /**
     * A points rate in the shopper's currency, for the payload; $conversion_factor is the factor that converted it,
     * in either direction (a currency rate or a to-base factor). In the base currency (1.0) it stays as the merchant
     * set it. Converted, at 1 or more it is rounded to 4 significant digits; below 1 it stays exact, because
     * earn_rate() and redeem_rate() print its inverse, which must land on the currency's own amount (1 / 0.00003636… is 27,500, but 1 / 0.00003636 is not).
     */
    public static function converted_rate( float $rate, float $conversion_factor ): float {
        return 1.0 === $conversion_factor || $rate < 1 ? $rate : PointsMath::round_significant( $rate );
    }

    /**
     * A base-currency amount in the shopper's currency, floored once to its decimals as RewardCoupons::in_currency()
     * floors the coupon, so the text shows what WooCommerce enforces and a whole amount prints whole.
     */
    public static function from_base( float $amount ): float {
        return PointsMath::floor_to_decimals( CurrencyRate::from_base( $amount ), wc_get_price_decimals() );
    }

    /**
     * The limits under the redeem rate, as Clamp applies them: "From 100 Points, up to the full order value."
     * Both caps named when both are set, since the lower one binds.
     *
     * @param array{min_points: int, max_points: ?int, max_percent: ?float} $redeem LauncherPayload's `redeem`.
     */
    public static function redeem_limits( array $redeem ): string {
        $max_points  = $redeem['max_points'];
        $max_percent = null === $redeem['max_percent'] ? null : self::rate( $redeem['max_percent'] );

        if ( null !== $max_points && null !== $max_percent ) {
            /* translators: 1: points amount with the store's label, as "5,000 Points", 2: a percentage number, as "50". */
            $cap = sprintf( __( '%1$s or %2$s%% of the order total after other discounts', 'yayloyalty' ), SettingsHelper::points_text( $max_points ), $max_percent );
        } elseif ( null !== $max_points ) {
            /* translators: %s: points amount with the store's label, as "5,000 Points". */
            $cap = sprintf( __( '%s per order', 'yayloyalty' ), SettingsHelper::points_text( $max_points ) );
        } elseif ( null !== $max_percent ) {
            /* translators: %s: a percentage number, as "50". */
            $cap = sprintf( __( '%s%% of the order total after other discounts', 'yayloyalty' ), $max_percent );
        } else {
            $cap = __( 'the full order value', 'yayloyalty' );
        }

        if ( $redeem['min_points'] <= 0 ) {
            /* translators: %s: the most one order can take, as "the full order value" or "5,000 Points per order". */
            return sprintf( __( 'Up to %s.', 'yayloyalty' ), $cap );
        }

        /* translators: 1: points amount with the store's label, as "100 Points", 2: the most one order can take, as "the full order value". */
        return sprintf( __( 'From %1$s, up to %2$s.', 'yayloyalty' ), SettingsHelper::points_text( $redeem['min_points'] ), $cap );
    }
}
