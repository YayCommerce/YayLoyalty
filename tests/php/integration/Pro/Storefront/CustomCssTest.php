<?php
namespace YayTests\Integration\Pro\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Pro\Storefront\CustomCss;

/**
 * Design › Custom CSS prints once, after YayLoyalty's own styles, only on pages that show a YayLoyalty element.
 *
 * @group P-15
 */
final class CustomCssTest extends WP_UnitTestCase {

    private const CSS = '.yayloyalty-launcher{bottom:96px}';

    public function set_up() {
        parent::set_up();
        $GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh style queue per test.
        SettingsHelper::update_settings( [ 'enabled' => true ] );
        DesignHelper::update_design( [ 'custom_css' => [ 'custom_css' => self::CSS ] ] );
    }

    public function tear_down() {
        $GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh style queue per test.
        parent::tear_down();
    }

    public function test_a_page_with_the_launcher_prints_the_css_once_after_its_style() {
        wp_enqueue_style( ScriptName::STOREFRONT_STYLE, 'https://example.org/launcher.css', [], '1' );

        ( new CustomCss() )->maybe_enqueue();
        ( new CustomCss() )->maybe_enqueue();
        $html = get_echo( [ wp_styles(), 'do_items' ] );

        $this->assertSame( 1, substr_count( $html, self::CSS ) );
        $this->assertGreaterThan( strpos( $html, 'launcher.css' ), strpos( $html, self::CSS ) );
    }

    public function test_an_element_added_after_the_head_gets_the_css_in_the_footer() {
        $printer = new CustomCss();
        $printer->maybe_enqueue();
        $this->assertFalse( wp_style_is( ScriptName::CUSTOM_CSS_STYLE, 'enqueued' ) );

        wp_enqueue_style( ScriptName::ACCOUNT_STYLE, 'https://example.org/account.css', [], '1' );
        $printer->maybe_enqueue();

        $this->assertStringContainsString( self::CSS, get_echo( 'print_late_styles' ) );
    }

    public function test_a_page_without_a_yayloyalty_element_prints_nothing() {
        ( new CustomCss() )->maybe_enqueue();

        $this->assertFalse( wp_style_is( ScriptName::CUSTOM_CSS_STYLE, 'registered' ) );
    }

    public function test_an_empty_box_prints_no_style_tag() {
        DesignHelper::update_design( [ 'custom_css' => [ 'custom_css' => '   ' ] ] );
        wp_enqueue_style( ScriptName::STOREFRONT_STYLE, 'https://example.org/launcher.css', [], '1' );

        ( new CustomCss() )->maybe_enqueue();

        $this->assertFalse( wp_style_is( ScriptName::CUSTOM_CSS_STYLE, 'registered' ) );
    }

    public function test_without_a_licence_key_nothing_prints() {
        delete_option( 'yayloyalty_license_key' );
        wp_enqueue_style( ScriptName::STOREFRONT_STYLE, 'https://example.org/launcher.css', [], '1' );

        ( new CustomCss() )->maybe_enqueue();

        $this->assertFalse( wp_style_is( ScriptName::CUSTOM_CSS_STYLE, 'registered' ) );
    }
}
