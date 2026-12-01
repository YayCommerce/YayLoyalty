<?php
/**
 * One YayLoyalty per request. Lite and the full edition share a namespace, constants and the
 * main file name, so a second copy must stop before it declares anything.
 *
 * Required by every copy's main file, so it uses closures and WP-core functions only: the copy that
 * loaded first owns the plugin's classes and functions.
 *
 * @package yaycommerce/yayloyalty
 * @return bool True when this copy should boot.
 */

defined( 'ABSPATH' ) || exit;

$yayloyalty_main_file = dirname( __DIR__ ) . '/yayloyalty.php';
$yayloyalty_lite      = 'yayloyalty/yayloyalty.php';
$yayloyalty_is_lite   = plugin_basename( $yayloyalty_main_file ) === $yayloyalty_lite;

if ( ! $yayloyalty_is_lite ) {
    // The full edition always wins: it deactivates Lite when it is activated, and on every admin load
    // (Lite activated while this edition is active, or both bulk-activated).
    $yayloyalty_replace_lite = static function () use ( $yayloyalty_main_file, $yayloyalty_lite ) {
        if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $network = is_plugin_active_for_network( $yayloyalty_lite );
        if ( ! $network && ! is_plugin_active( $yayloyalty_lite ) ) {
            return;
        }

        $on_admin_init = 'admin_init' === current_action();
        // A network-wide Lite can't be switched off for one site, and switching it off everywhere would
        // drop it from sites that only run Lite; it steps aside on this site instead.
        $keep_lite = $network && ! is_plugin_active_for_network( plugin_basename( $yayloyalty_main_file ) );

        if ( ! $keep_lite ) {
            // Silent: skips Lite's deactivation hook, so its scheduled jobs keep running for this edition.
            deactivate_plugins( $yayloyalty_lite, true, $network );
        }

        if ( ! $on_admin_init ) {
            // Lite booted this request, so this edition's extra tables were never installed. Same version
            // numbers would make Installer::maybe_upgrade() skip them on the next request. Not deleted: a missing
            // version marks a fresh install, which would switch the program off.
            update_option( 'yayloyalty_db_version', '0' );
        }

        if ( ! $keep_lite ) {
            set_transient( 'yayloyalty_lite_replaced', $on_admin_init ? 'lite_activated' : 'activated', MINUTE_IN_SECONDS );
        }
    };

    $yayloyalty_replaced_notice = static function () use ( $yayloyalty_main_file, $yayloyalty_lite ) {
        $replaced = get_transient( 'yayloyalty_lite_replaced' );
        if ( false === $replaced || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        delete_transient( 'yayloyalty_lite_replaced' );

        if ( 'lite_activated' === $replaced ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only hides core's "Plugin activated." for the Lite copy just deactivated; no input is processed.
            unset( $_GET['activate'] );
        }

        $lite_file = WP_PLUGIN_DIR . '/' . $yayloyalty_lite;
        $lite_name = file_exists( $lite_file ) ? get_file_data( $lite_file, [ 'name' => 'Plugin Name' ] )['name'] : '';
        $this_name = get_file_data( $yayloyalty_main_file, [ 'name' => 'Plugin Name' ] )['name'];

        printf(
            '<div class="notice notice-info is-dismissible"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: 1: Lite plugin name, 2: active plugin name */
                    __( '%1$s was deactivated because %2$s replaces it. Your settings and data are kept.', 'yayloyalty' ),
                    '' !== $lite_name ? $lite_name : 'YayLoyalty Lite',
                    $this_name
                )
            )
        );
    };

    register_activation_hook( $yayloyalty_main_file, $yayloyalty_replace_lite );
    add_action( 'admin_init', $yayloyalty_replace_lite, 0 );
    add_action( 'admin_notices', $yayloyalty_replaced_notice );
    add_action( 'network_admin_notices', $yayloyalty_replaced_notice );
}

if ( defined( 'YAYLOYALTY_FILE' ) ) {
    // Lite against the full edition is settled by the deactivation above, so it needs no notice. Two copies
    // of the same edition can't be told apart, so the second deactivates itself and says so.
    $yayloyalty_pair = $yayloyalty_is_lite || plugin_basename( YAYLOYALTY_FILE ) === $yayloyalty_lite;

    if ( ! $yayloyalty_pair ) {
        add_action(
            'admin_init',
            static function () use ( $yayloyalty_main_file ) {
                deactivate_plugins( plugin_basename( $yayloyalty_main_file ) );
            }
        );
        add_action(
            'admin_notices',
            static function () {
                if ( ! current_user_can( 'activate_plugins' ) ) {
                    return;
                }
                ?>
                <div class="notice notice-error is-dismissible">
                <p>
                    <strong><?php esc_html_e( 'It looks like you have another YayLoyalty version installed, please delete it before activating this new version. All of the settings and data are still preserved.', 'yayloyalty' ); ?>
                    <a href="https://docs.yaycommerce.com/"><?php esc_html_e( 'Read more details.', 'yayloyalty' ); ?></a>
                    </strong>
                </p>
                </div>
                <?php
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only unsets the flag that shows "Plugin activated"; no input is processed.
                if ( isset( $_GET['activate'] ) ) {
                    unset( $_GET['activate'] );
                }
            }
        );
    }

    return false;
}

if ( $yayloyalty_is_lite ) {
    // Lite also steps aside when the full edition is active but loads later (Lite network-activated),
    // so the full edition runs this request and deactivates Lite on the next admin load.
    $yayloyalty_active = array_merge(
        (array) get_option( 'active_plugins', [] ),
        is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) : []
    );

    foreach ( $yayloyalty_active as $yayloyalty_plugin ) {
        if ( $yayloyalty_plugin !== $yayloyalty_lite
            && '/yayloyalty.php' === substr( $yayloyalty_plugin, -15 )
            && file_exists( WP_PLUGIN_DIR . '/' . $yayloyalty_plugin )
        ) {
            return false;
        }
    }
}

return true;
