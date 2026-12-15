<?php
namespace YayLoyalty\Integrations\PageBuilders;

use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Engine\Storefront\OutputCapture;
use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Engine\Storefront\Placements;
use YayLoyalty\Engine\Storefront\RedeemCard;

defined( 'ABSPATH' ) || exit;

/**
 * The four placements every page builder element prints, once for Elementor, Bricks and Divi.
 *
 * @since 1.1.0
 */
final class PlacementWidgets {

    public const POINTS_BALANCE = PlacementOptions::POINTS_BALANCE;
    public const WAYS_TO_EARN   = PlacementOptions::WAYS_TO_EARN;
    public const WAYS_TO_REDEEM = PlacementOptions::WAYS_TO_REDEEM;
    public const REDEEM_CARD    = PlacementOptions::REDEEM_CARD;

    private const SHORTCODES = [
        self::POINTS_BALANCE => Placements::BALANCE_SHORTCODE,
        self::WAYS_TO_EARN   => Placements::WAYS_TO_EARN_SHORTCODE,
        self::WAYS_TO_REDEEM => Placements::WAYS_TO_REDEEM_SHORTCODE,
        self::REDEEM_CARD    => RedeemCard::SHORTCODE,
    ];

    /**
     * The element's name in the builder's panel.
     *
     * @param string $key One of the class constants.
     */
    public static function title( string $key ): string {
        switch ( $key ) {
            case self::POINTS_BALANCE:
                return __( 'Points balance', 'yayloyalty' );
            case self::WAYS_TO_EARN:
                return __( 'Ways to earn', 'yayloyalty' );
            case self::WAYS_TO_REDEEM:
                return __( 'Ways to redeem', 'yayloyalty' );
            default:
                return __( 'Redeem card', 'yayloyalty' );
        }
    }

    /**
     * The options in a builder's settings, with the value it stores for a switch turned off read as "no".
     *
     * @param string $key      One of the class constants.
     * @param array  $settings The element's settings.
     * @param string $off      What the builder stores for "off".
     * @return array<string, mixed>
     */
    public static function options( string $key, array $settings, string $off ): array {
        $options = array_intersect_key( $settings, PlacementOptions::controls( $key ) );

        foreach ( $options as $name => $value ) {
            if ( 'title' !== $name && $off === $value ) {
                $options[ $name ] = 'no';
            }
        }

        return $options;
    }

    /**
     * The placement's HTML: its shortcode's output, or, when that shows nothing in a builder preview, the placeholder.
     *
     * @param string $key        One of the class constants.
     * @param bool   $is_preview Whether the builder is drawing its editing canvas.
     * @param array  $options    The shortcode's attributes.
     */
    public static function output( string $key, bool $is_preview, array $options = [] ): string {
        $tag      = self::SHORTCODES[ $key ] ?? '';
        $callback = $GLOBALS['shortcode_tags'][ $tag ] ?? null;

        if ( '' === $tag ) {
            return '';
        }

        // Called rather than written as a shortcode: a title may hold quotes or brackets.
        $html = is_callable( $callback ) ? trim( (string) call_user_func( $callback, $options, '', $tag ) ) : '';

        // On an empty cart the redeem card is a wrapper with no text.
        if ( ! $is_preview || '' !== wp_strip_all_tags( $html, true ) ) {
            return $html;
        }

        return self::placeholder( $key );
    }

    /** Both stylesheets the elements use, enqueued up front in a builder's frame, which re-renders an element after the page has loaded. */
    public static function enqueue_preview_styles(): void {
        wp_enqueue_style( ScriptName::ACCOUNT_STYLE );
        RedeemCard::enqueue_assets();
    }

    private static function placeholder( string $key ): string {
        $title = self::title( $key );
        $text  = self::hint( $key );

        $html = OutputCapture::capture(
            static function () use ( $title, $text ): void {
                require dirname( __DIR__, 2 ) . '/Engine/Storefront/templates/account-rewards-state.php';
            },
            'PlacementWidgets'
        );

        wp_enqueue_style( ScriptName::ACCOUNT_STYLE );

        return trim( (string) $html );
    }

    private static function hint( string $key ): string {
        switch ( $key ) {
            case self::POINTS_BALANCE:
                return __( 'Shows the signed-in customer’s points balance, or a sign-in link for guests.', 'yayloyalty' );
            case self::WAYS_TO_EARN:
                return __( 'Lists the ways the signed-in customer can earn points.', 'yayloyalty' );
            case self::WAYS_TO_REDEEM:
                return __( 'Lists the ways the signed-in customer can spend points.', 'yayloyalty' );
            default:
                return __( 'Lets the customer spend points on their cart. Shows when the cart has items.', 'yayloyalty' );
        }
    }
}
