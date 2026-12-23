<?php
namespace YayLoyalty\Integrations\YayMail;

use YayLoyalty\Engine\Emails\EmailParts;
use YayMail\Abstracts\BaseTemplate;
use YayMail\Elements\Button;
use YayMail\Elements\Column;
use YayMail\Elements\ColumnLayout;
use YayMail\Elements\FeaturedProducts;
use YayMail\Elements\Footer;
use YayMail\Elements\Image;
use YayMail\Elements\Text;

defined( 'ABSPATH' ) || exit;

/**
 * A ready design in YayMail's template library, built from elements the free YayMail prints, plus Featured
 * Products where YayMailIntegration::has_products_block() says so. A subclass sets its id, email type, name and description, and builds its elements.
 */
abstract class LoyaltyLibraryTemplate extends BaseTemplate {

    protected const SANS  = 'Inter, Helvetica, Arial, sans-serif';
    protected const SERIF = 'Playfair Display, Georgia, serif';

    /** Lets a nested element show the panel behind it. */
    protected const CLEAR = '#ffffff00';

    /** @return array[] YayMail elements, top to bottom. */
    abstract protected function build(): array;

    /** Built when read, so registering a design costs nothing. */
    public function get_elements() {
        return $this->build();
    }

    /** The elements as YayMail stores a new email's layout. */
    public function default_elements(): array {
        return $this->get_template_data()['elements'];
    }

    /**
     * YayMail's Featured Products element, without its own title and buy buttons.
     *
     * @param string                $type   'newest' or 'on_sale'.
     * @param array<string, string> $colors The element's own color attributes.
     */
    protected static function products_block( string $type, int $count, int $per_row, array $colors ): array {
        return FeaturedProducts::get_object_data(
            $colors + [
                'product_type'       => $type,
                'number_of_products' => (string) $count,
                'products_per_row'   => (string) $per_row,
                'showing_items'      => [ 'product_image', 'product_name', 'product_price', 'product_original_price' ],
                'font_family'        => self::SANS,
                'padding'            => self::spacing( 0, 20, 0, 20 ),
            ]
        );
    }

    /** @return array{top: string, right: string, bottom: string, left: string} */
    protected static function spacing( int $top, int $right, int $bottom, int $left ): array {
        return array_map( 'strval', compact( 'top', 'right', 'bottom', 'left' ) );
    }

    /** @return array{top_left: string, top_right: string, bottom_right: string, bottom_left: string} */
    protected static function corners( int $top, int $bottom ): array {
        return [
            'top_left'     => (string) $top,
            'top_right'    => (string) $top,
            'bottom_right' => (string) $bottom,
            'bottom_left'  => (string) $bottom,
        ];
    }

    /** @param string $html Escaped HTML, shortcodes included. */
    protected static function text( string $html, string $color, array $padding, string $font = self::SANS, string $background = self::CLEAR ): array {
        return Text::get_object_data(
            [
                'rich_text'        => $html,
                'text_color'       => $color,
                'padding'          => $padding,
                'font_family'      => $font,
                'background_color' => $background,
            ]
        );
    }

    /** A centred, one-line paragraph. */
    protected static function line( string $html, string $style, string $align = 'center' ): string {
        return '<p style="margin: 0;text-align: ' . $align . ';' . $style . '">' . $html . '</p>';
    }

    /**
     * A full-width section.
     *
     * @param array[]              $columns  One list of elements per column.
     * @param array<string, mixed> $settings ColumnLayout's own attributes.
     * @param int[]                $widths   Percent per column; equal when [].
     * @param array[]              $borders  YayMail border per column; none when [].
     */
    protected static function section( array $columns, array $settings, array $widths = [], array $borders = [] ): array {
        $children = [];

        foreach ( $columns as $index => $elements ) {
            $attributes = [ 'children' => $elements ];

            if ( isset( $borders[ $index ] ) ) {
                $attributes['border'] = $borders[ $index ];
            }

            $children[] = Column::get_object_data( $widths[ $index ] ?? 100 / count( $columns ), $attributes );
        }

        return ColumnLayout::get_object_data( count( $columns ), $settings + [ 'children' => $children ] );
    }

    /**
     * A section's background image, filling it.
     *
     * @param string $size A CSS background-size; '100% 100%' stretches a picture saved out of proportion back into shape.
     * @param string $position The part 'cover' keeps in view, as YayMail names it.
     */
    protected static function background( string $file, string $size = 'cover', string $position = 'center_center' ): array {
        return [
            'url'        => EmailParts::IMAGES_URL . $file,
            'position'   => $position,
            'x_position' => 0,
            'y_position' => 0,
            'repeat'     => 'no-repeat',
            'size'       => $size,
        ];
    }

    /** A border on some sides, in pixels: a card made of several columns or sections has only its outer edges. */
    protected static function edges( string $color, int $top, int $right, int $bottom, int $left ): array {
        return [
            'side'   => 'custom',
            'width'  => '1',
            'style'  => 'solid',
            'color'  => $color,
            'custom' => self::spacing( $top, $right, $bottom, $left ),
        ];
    }

    /** A hosted picture that opens the email's button link. */
    protected static function picture( string $file, string $alt, int $width, array $padding ): array {
        return Image::get_object_data(
            [
                'src'              => EmailParts::IMAGES_URL . $file,
                'alt'              => $alt,
                'url'              => LoyaltyEmailShortcodes::tag( 'cta_url' ),
                'width'            => (string) $width,
                'align'            => 'center',
                'background_color' => self::CLEAR,
                'padding'          => $padding,
            ]
        );
    }

    /** Text with the store's plural points label in place of %s, which follows the setting after YayMail stores the design. */
    protected static function labelled( string $text ): string {
        return sprintf( esc_html( $text ), LoyaltyEmailShortcodes::tag( 'points_label_plural' ) );
    }

    /** @param array<string, mixed> $settings Button's own attributes. */
    protected static function button( string $text, string $url, array $settings ): array {
        return Button::get_object_data(
            $settings + [
                'text'             => $text,
                'url'              => $url,
                'align'            => 'center',
                'background_color' => self::CLEAR,
                'font_family'      => self::SANS,
                'font_size'        => '16',
                'weight'           => '600',
            ]
        );
    }

    protected static function footer( string $html, string $color, string $background, array $padding ): array {
        return Footer::get_object_data(
            [
                'rich_text'        => $html,
                'text_color'       => $color,
                'background_color' => $background,
                'padding'          => $padding,
                'font_family'      => self::SANS,
            ]
        );
    }

    /** The span keeps the color: YayMail's editor recolors every <a> to the design's one link color, unreadable on a dark footer. */
    protected static function link( string $text, string $url, string $color ): string {
        return '<a href="' . esc_url( $url ) . '" style="color: ' . $color . ';text-decoration: none;"><span style="color: ' . $color . ';text-decoration: underline;">' . esc_html( $text ) . '</span></a>';
    }
}
