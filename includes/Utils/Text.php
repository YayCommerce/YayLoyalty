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
     * A name a merchant typed, as one line of plain text: tags removed, and `%` and any `<` that can't open a tag
     * kept, where sanitize_text_field() cuts "10%de" and stores "&lt;". An unclosed `<b` loses only its `<`.
     */
    public static function name( string $value ): string {
        // strip_tags() takes "<50 or >" for a tag, so a harmless `<` waits as a control character.
        $value = (string) preg_replace( '/<(?![a-z\/!?])/i', "\x02", wp_check_invalid_utf8( $value ) );
        $value = (string) preg_replace( '/<(?![^<]*>)/', '', $value );
        $value = str_replace( "\x02", '<', wp_strip_all_tags( $value, true ) );

        // Removing a tag can put a kept `<` right before a letter.
        return trim( (string) preg_replace( '/<+(?=[a-z\/!?])/i', '', $value ) );
    }

    /** The site title as plain text, for copy shown to shoppers ("Adjustment by {store}"). */
    public static function store_name(): string {
        return self::plain( (string) get_bloginfo( 'name' ) );
    }
}
