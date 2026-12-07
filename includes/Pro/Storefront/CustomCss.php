<?php
namespace YayLoyalty\Pro\Storefront;

use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Prints Design › Custom CSS on every storefront page that loads a YayLoyalty stylesheet, after them. Checked in
 * the head and again before late styles print, for elements a shortcode adds mid-page.
 */
final class CustomCss {

    private const ELEMENT_STYLES = [
        ScriptName::STOREFRONT_STYLE,
        ScriptName::STOREFRONT_REDEEM_STYLE,
        ScriptName::ACCOUNT_STYLE,
        ScriptName::THANKYOU_STYLE,
        ScriptName::PRODUCT_EARN_STYLE,
    ];

    /** Called once by YayLoyaltyPro::boot(). */
    public function register(): void {
        add_action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue' ], PHP_INT_MAX );
        // wp_print_footer_scripts prints late styles at 20.
        add_action( 'wp_footer', [ $this, 'maybe_enqueue' ], 19 );
    }

    public function maybe_enqueue(): void {
        try {
            if ( wp_style_is( ScriptName::CUSTOM_CSS_STYLE, 'enqueued' ) || ! ProgramGate::storefront_enabled() || ! self::element_on_page() ) {
                return;
            }

            $css = DesignHelper::get_design()['custom_css']['custom_css'] ?? '';

            if ( '' === trim( $css ) ) {
                return;
            }

            wp_register_style( ScriptName::CUSTOM_CSS_STYLE, false, [], YAYLOYALTY_VERSION );
            wp_add_inline_style( ScriptName::CUSTOM_CSS_STYLE, $css );
            wp_enqueue_style( ScriptName::CUSTOM_CSS_STYLE );
        } catch ( \Throwable $e ) {
            Log::warning( 'CustomCss', 'not printed: ' . $e->getMessage() );
        }
    }

    private static function element_on_page(): bool {
        foreach ( self::ELEMENT_STYLES as $handle ) {
            if ( wp_style_is( $handle, 'enqueued' ) ) {
                return true;
            }
        }

        return false;
    }
}
