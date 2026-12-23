<?php
namespace YayLoyalty\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Store-supplied names as plain text. WooCommerce and WordPress keep some names with markup or entities
 * ("Côte d&#039;Ivoire"). The SPA renders text, never HTML, so every name it receives passes through here.
 */
final class Text {

    /** $value with tags removed and entities, quotes included, decoded. */
    public static function plain( string $value ): string {
        return html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES );
    }

    /**
     * A name a merchant typed, as one line of plain text: tags removed, `%` and a lone `<` kept, where
     * sanitize_text_field() cuts "10%de" and stores "&lt;". A `<` that could open a tag is dropped.
     */
    public static function name( string $value ): string {
        $value = wp_strip_all_tags( wp_pre_kses_less_than( wp_check_invalid_utf8( $value ) ), true );

        return trim( (string) preg_replace( '/<+(?=[a-z\/!?])/i', '', str_replace( '&lt;', '<', $value ) ) );
    }

    /** The site title as plain text, for copy shown to shoppers ("Adjustment by {store}"). */
    public static function store_name(): string {
        return self::plain( (string) get_bloginfo( 'name' ) );
    }
}
