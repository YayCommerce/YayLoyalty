<?php
namespace YayLoyalty\Engine\Admin;

use YayLoyalty\Utils\SingletonTrait;
use YayLoyalty\Helpers\LocalizeHelper;
use YayLoyalty\Engine\Register\ScriptName;

defined( 'ABSPATH' ) || exit;
/** Loads the admin SPA on the plugin's settings page. */
class Settings {
    use SingletonTrait;

    /** The settings page's hook suffix, which is also its screen id. */
    private const HOOK_SUFFIX = 'yaycommerce_page_yayloyalty';

    protected function __construct() {

        add_filter( 'admin_body_class', [ $this, 'admin_body_class' ] );

        add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
    }

    public function admin_body_class( string $classes ): string {
        $screen = get_current_screen();

        if ( null !== $screen && self::HOOK_SUFFIX === $screen->id && strpos( $classes, 'yay-ui' ) === false ) {
            $classes .= ' yay-ui';
        }
        return $classes;
    }

    public function admin_enqueue_scripts( $hook_suffix ) {

        // Hook suffix of the AdminShell submenu page: yaycommerce (parent) + yayloyalty (slug).
        $allow_hook_suffixes = [ self::HOOK_SUFFIX ];

        if ( ! in_array( $hook_suffix, $allow_hook_suffixes, true ) ) {
            return;
        }

        // It swaps emoji for images inside the app's own markup, and React then crashes on a node it no longer finds.
        remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );

        wp_localize_script(
            ScriptName::PAGE_SETTINGS,
            LocalizeHelper::VAR_ADMIN,
            LocalizeHelper::get_admin_data(),
        );

        wp_localize_script(
            ScriptName::PAGE_SETTINGS,
            LocalizeHelper::VAR_META,
            LocalizeHelper::get_meta(),
        );

        wp_enqueue_script( ScriptName::PAGE_SETTINGS );
        wp_enqueue_style( ScriptName::STYLE_SETTINGS );
    }
}
