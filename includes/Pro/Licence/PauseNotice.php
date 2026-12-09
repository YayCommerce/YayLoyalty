<?php
namespace YayLoyalty\Pro\Licence;

use YayLoyalty\Access\Capabilities;

defined( 'ABSPATH' ) || exit;

/** A warning on the YayCommerce screens and Plugins while Pro is paused, for those who manage YayLoyalty. Not dismissible. */
final class PauseNotice {

    public static function register(): void {
        add_action( 'admin_notices', [ self::class, 'render' ] );
    }

    public static function render(): void {
        $screen = get_current_screen();

        if ( ! $screen || ! PauseLog::is_paused() || ! Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) {
            return;
        }

        if ( 'plugins' !== $screen->id && false === strpos( $screen->id, 'yaycommerce' ) ) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html__( 'YayLoyalty Pro is paused: activate your licence key. Customers earn no points and get no loyalty emails until then.', 'yayloyalty' ),
            esc_url( admin_url( 'admin.php?page=yaycommerce-licenses' ) ),
            esc_html__( 'Go to Licenses', 'yayloyalty' )
        );
    }
}
