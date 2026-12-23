<?php
namespace YayLoyalty\Engine\Emails;

use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\LedgerEntry;

defined( 'ABSPATH' ) || exit;

/**
 * The pieces of the ready email designs that need live data: the WooCommerce templates print them, and YayMail
 * designs get each as a shortcode. Every part is escaped, inline-styled HTML, or '' when it has nothing to
 * show, so no label is left alone.
 */
final class EmailParts {

    /** Where the designs' images are hosted. */
    public const IMAGES_URL = 'https://images.wpbrandy.com/uploads/';

    /** Product parts: how many products, and how many in a row; 0 lists them under each other. */
    private const PRODUCT_LAYOUTS = [
        'product_rows' => [ 2, 0 ],
        'product_trio' => [ 3, 3 ],
    ];

    /** The parts that speak about the products under them, and are '' without any. */
    public const PRODUCT_TEXTS = [ 'trio_heading', 'grid_heading', 'birthday_heading', 'bundle_points' ];

    /**
     * What a design may change on a part, with the defaults; [] for a name that isn't a part. Names ending in _color are hex colors.
     *
     * @return array<string, string>
     */
    public static function options( string $part ): array {
        if ( isset( self::PRODUCT_LAYOUTS[ $part ] ) ) {
            return [
                'text_color'      => '#170B33',
                'price_color'     => '#6A6485',
                'old_price_color' => '#6A6485',
                'tile_color'      => '#EEE9FC',
                'border_color'    => '#E4DDF5',
            ];
        }

        $heading = [
            'heading_color' => '#170B33',
            'text_color'    => '#6A6485',
            'font'          => 'inherit',
        ];
        $options = [
            'reward_value'      => [
                'label'       => __( 'Reward value', 'yayloyalty' ),
                'label_color' => '#6A6485',
                'value_color' => '#170B33',
                'font'        => 'inherit',
            ],
            'next_reward'       => [
                'bar_color'   => '#5D19E0',
                'track_color' => '#E6DEFA',
                'text_color'  => '#6A6485',
                'count_color' => '#170B33',
            ],
            'next_reward_offer' => [
                'label_color' => '#6A6485',
                'text_color'  => '#170B33',
            ],
            'bundle_points'     => [
                'background_color' => '#F0E4F9',
                'text_color'       => '#2E1745',
                'points_color'     => '#5D3288',
            ],
            'trio_heading'      => $heading,
            'grid_heading'      => $heading,
            'birthday_heading'  => $heading,
        ];

        return $options[ $part ] ?? [];
    }

    /**
     * @param array<string, mixed>  $values   The email's template values (LoyaltyEmail::get_template_values()).
     * @param array<string, string> $options  Overrides of options().
     * @param \WC_Product[]|null    $products The products a PRODUCT_TEXTS part speaks about; null for the ones the parts show.
     */
    public static function render( string $part, array $values, array $options = [], ?array $products = null ): string {
        if ( ! ( $values['entry'] ?? null ) instanceof LedgerEntry ) {
            return '';
        }

        $options += self::options( $part );

        if ( isset( self::PRODUCT_LAYOUTS[ $part ] ) ) {
            [ $count, $columns ] = self::PRODUCT_LAYOUTS[ $part ];

            return self::products( self::picks( $part, $count ), $columns, $options );
        }

        switch ( $part ) {
            case 'reward_value':
                return self::reward_value( (string) ( $values['balance_value'] ?? '' ), $options );

            case 'next_reward':
                return self::next_reward( $values['next_reward'] ?? null, $options );

            case 'next_reward_offer':
                return self::next_reward_offer( $values['next_reward'] ?? null, $options );

            case 'trio_heading':
            case 'grid_heading':
            case 'birthday_heading':
                return self::heading( $part, $products ?? self::picks( $part, 1 ), isset( $values['next_reward'] ), $options );

            case 'bundle_points':
                return self::bundle_points( $products ?? self::picks( $part, self::PRODUCT_LAYOUTS['product_rows'][0] ), $values['entry']->get_user_id(), $options );
        }

        return '';
    }

    /** @return \WC_Product[] The birthday parts show products on sale, the others the newest. */
    private static function picks( string $part, int $count ): array {
        return in_array( $part, [ 'product_rows', 'birthday_heading', 'bundle_points' ], true ) ? ProductPicks::on_sale( $count ) : ProductPicks::newest( $count );
    }

    /** The side text starts from: designs and parts write it inline, where nothing flips it for a right-to-left store. */
    public static function start(): string {
        return is_rtl() ? 'right' : 'left';
    }

    public static function end(): string {
        return is_rtl() ? 'left' : 'right';
    }

    /**
     * The title over a product part, '' with no product to show. It offers the points as payment only while they are one.
     *
     * @param \WC_Product[] $products
     */
    private static function heading( string $part, array $products, bool $is_redeemable, array $options ): string {
        if ( ! $products ) {
            return '';
        }

        $label = SettingsHelper::points_label_plural();
        $title = __( 'Fresh picks for you', 'yayloyalty' );
        $text  = '';

        if ( 'birthday_heading' === $part ) {
            $title = __( 'The birthday edit', 'yayloyalty' );
        } elseif ( $is_redeemable && 'trio_heading' === $part ) {
            /* translators: %s: the store's plural points label, e.g. "Points". */
            $title = sprintf( __( 'Spend your %s on something new', 'yayloyalty' ), $label );
            $text  = __( 'Fresh picks you can redeem at checkout.', 'yayloyalty' );
        } elseif ( $is_redeemable ) {
            /* translators: %s: the store's plural points label, e.g. "Points". */
            $title = sprintf( __( 'Treat yourself with your %s', 'yayloyalty' ), $label );
            $text  = __( 'Hand-picked pieces you can redeem right now.', 'yayloyalty' );
        }

        return sprintf( '<h2 style="margin:0;text-align:center;font-family:%1$s;font-size:26px;font-weight:400;line-height:34px;color:%2$s;">%3$s</h2>', esc_attr( $options['font'] ), esc_attr( $options['heading_color'] ), esc_html( $title ) )
            . ( '' === $text ? '' : sprintf( '<div style="padding:6px 0 0;text-align:center;font-size:14px;line-height:20px;color:%1$s;">%2$s</div>', esc_attr( $options['text_color'] ), esc_html( $text ) ) );
    }

    /** One cell of the balance card: a small label over a big figure. */
    public static function figure( string $label, string $value_html, string $label_color, string $value_color, string $font = 'inherit' ): string {
        return sprintf(
            '<div style="font-size:12px;font-weight:600;line-height:18px;letter-spacing:1px;text-transform:uppercase;color:%1$s;">%2$s</div><div style="font-family:%5$s;font-size:24px;font-weight:600;line-height:34px;color:%3$s;">%4$s</div>',
            esc_attr( $label_color ),
            esc_html( $label ),
            esc_attr( $value_color ),
            $value_html,
            esc_attr( $font )
        );
    }

    private static function reward_value( string $value_html, array $options ): string {
        return '' === $value_html ? '' : self::figure( $options['label'], $value_html, $options['label_color'], $options['value_color'], $options['font'] );
    }

    /** @param array{balance: int, goal: int, off: string}|null $next */
    private static function next_reward( ?array $next, array $options ): string {
        if ( null === $next ) {
            return '';
        }

        $need    = $next['goal'] - $next['balance'];
        $percent = $need > 0 ? (int) floor( max( 0, $next['balance'] ) / $next['goal'] * 100 ) : 100;
        $text    = $need > 0
            /* translators: 1: a number of points, 2: the store's points label, as "Points". */
            ? sprintf( __( '%1$s more %2$s to your next reward', 'yayloyalty' ), SettingsHelper::format_number( $need ), SettingsHelper::points_label( $need ) )
            : __( 'Your next reward is ready', 'yayloyalty' );
        $fill = '<td style="width:%1$d%%;height:8px;padding:0;font-size:0;line-height:8px;border-radius:4px;%2$s">&nbsp;</td>';
        $bar  = ( $percent > 0 ? sprintf( $fill, $percent, 'background-color:' . esc_attr( $options['bar_color'] ) . ';' ) : '' )
            . ( $percent < 100 ? sprintf( $fill, 100 - $percent, '' ) : '' );

        return sprintf(
            '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%%" style="width:100%%;border-radius:4px;background-color:%1$s;"><tr>%2$s</tr></table>'
            . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%%" style="width:100%%;"><tr>'
            . '<td style="padding:10px 0 0;text-align:' . self::start() . ';font-size:14px;line-height:20px;color:%3$s;">%4$s</td>'
            . '<td style="padding:10px ' . ( is_rtl() ? '10px 0 0' : '0 0 10px' ) . ';text-align:' . self::end() . ';white-space:nowrap;font-size:14px;font-weight:600;line-height:20px;color:%5$s;">%6$s</td></tr></table>',
            esc_attr( $options['track_color'] ),
            $bar,
            esc_attr( $options['text_color'] ),
            esc_html( $text ),
            esc_attr( $options['count_color'] ),
            esc_html( SettingsHelper::format_number( min( $next['balance'], $next['goal'] ) ) . ' / ' . SettingsHelper::format_number( $next['goal'] ) )
        );
    }

    /** @param array{balance: int, goal: int, off: string}|null $next */
    private static function next_reward_offer( ?array $next, array $options ): string {
        if ( null === $next ) {
            return '';
        }

        return sprintf(
            '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="width:100%%;"><tr>'
            . '<td style="width:44px;padding:0;vertical-align:middle;"><div style="display:inline-block;padding:11px;border-radius:22px;background-color:#EDE6FD;font-size:0;line-height:0;"><img src="%1$s" width="22" height="22" alt="" style="width:22px;height:22px;margin:0;"></div></td><td style="width:14px;padding:0;"></td>'
            . '<td style="padding:0;text-align:' . self::start() . ';vertical-align:middle;"><div style="font-size:12px;font-weight:600;line-height:18px;letter-spacing:1px;text-transform:uppercase;color:%2$s;">%3$s</div>'
            . '<div style="font-size:18px;font-weight:600;line-height:26px;color:%4$s;">%5$s</div></td></tr></table>',
            esc_url( self::IMAGES_URL . 'loyalty-tag.png' ),
            esc_attr( $options['label_color'] ),
            esc_html__( 'Next reward', 'yayloyalty' ),
            esc_attr( $options['text_color'] ),
            /* translators: %s: money amount, e.g. "$6.00". */
            sprintf( esc_html__( '%s off your next order', 'yayloyalty' ), $next['off'] )
        );
    }

    /** @param \WC_Product[] $products */
    private static function bundle_points( array $products, int $user_id, array $options ): string {
        $points = count( $products ) > 1 ? ProductPicks::bundle_points( $products, $user_id ) : 0;

        if ( $points <= 0 ) {
            return '';
        }

        $text = 2 === count( $products ) ? __( 'Buy both styles in one order.', 'yayloyalty' ) : __( 'Buy these in one order.', 'yayloyalty' );

        return sprintf(
            '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%%" style="width:100%%;border-radius:8px;background-color:%1$s;"><tr>'
            . '<td style="padding:12px 14px;text-align:' . self::start() . ';font-size:14px;line-height:20px;color:%2$s;">%3$s</td>'
            . '<td style="padding:12px 14px;text-align:' . self::end() . ';font-size:14px;font-weight:600;line-height:20px;color:%4$s;">%5$s</td></tr></table>',
            esc_attr( $options['background_color'] ),
            esc_attr( $options['text_color'] ),
            esc_html( $text ),
            esc_attr( $options['points_color'] ),
            /* translators: %s: points with label, e.g. "45 Points". */
            esc_html( sprintf( __( 'Earn %s', 'yayloyalty' ), SettingsHelper::points_text( $points ) ) )
        );
    }

    /**
     * @param \WC_Product[] $products
     * @param int           $columns 0 lists them under each other.
     */
    private static function products( array $products, int $columns, array $options ): string {
        if ( ! $products ) {
            return '';
        }

        if ( 0 === $columns ) {
            $html = '';

            foreach ( $products as $product ) {
                $html .= self::product_row( $product, $options );
            }

            return $html;
        }

        $html  = '';
        $width = (int) floor( 100 / $columns );

        foreach ( array_chunk( $products, $columns ) as $row ) {
            $html .= '<tr>';

            foreach ( array_pad( $row, $columns, null ) as $product ) {
                $html .= sprintf( '<td style="width:%1$d%%;padding:6px;vertical-align:top;">%2$s</td>', $width, $product ? self::product_cell( $product, $options ) : '&nbsp;' );
            }

            $html .= '</tr>';
        }

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;table-layout:fixed;">' . $html . '</table>';
    }

    /** Image, name, then price, side by side in a bordered box. */
    private static function product_row( \WC_Product $product, array $options ): string {
        return sprintf(
            '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%%" style="width:100%%;margin:0 0 12px;border:1px solid %1$s;border-radius:8px;"><tr>'
            . '<td style="width:96px;padding:10px;vertical-align:middle;">%2$s</td>'
            . '<td style="padding:10px;text-align:' . self::start() . ';vertical-align:middle;font-size:14px;font-weight:600;line-height:20px;">%3$s</td>'
            . '<td style="padding:10px;text-align:' . self::end() . ';vertical-align:middle;font-size:14px;line-height:20px;color:%4$s;">%5$s</td></tr></table>',
            esc_attr( $options['border_color'] ),
            self::product_image( $product, $options, 96 ),
            self::product_name( $product, $options ),
            esc_attr( $options['price_color'] ),
            self::price( $product, '<br>', $options )
        );
    }

    /** Image, name and price under each other. */
    private static function product_cell( \WC_Product $product, array $options ): string {
        return sprintf(
            '<div style="padding:6px;border:1px solid %1$s;border-radius:8px;text-align:' . self::start() . ';">%2$s<div style="padding:10px 0 2px;font-size:14px;font-weight:600;line-height:20px;">%3$s</div><div style="font-size:14px;line-height:20px;color:%4$s;">%5$s</div></div>',
            esc_attr( $options['border_color'] ),
            self::product_image( $product, $options, 260 ),
            self::product_name( $product, $options ),
            esc_attr( $options['price_color'] ),
            self::price( $product, ' ', $options )
        );
    }

    private static function product_image( \WC_Product $product, array $options, int $width ): string {
        $src = $product->get_image_id() ? wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_thumbnail' ) : '';

        return sprintf(
            '<a href="%1$s"><img src="%2$s" width="%3$d" alt="%4$s" style="width:100%%;max-width:%3$dpx;height:auto;margin:0;border-radius:8px;background-color:%5$s;"></a>',
            esc_url( $product->get_permalink() ),
            esc_url( $src ? $src : wc_placeholder_img_src() ),
            $width,
            esc_attr( $product->get_name() ),
            esc_attr( $options['tile_color'] )
        );
    }

    private static function product_name( \WC_Product $product, array $options ): string {
        return sprintf( '<a href="%1$s" style="color:%2$s;font-weight:600;text-decoration:none;">%3$s</a>', esc_url( $product->get_permalink() ), esc_attr( $options['text_color'] ), esc_html( $product->get_name() ) );
    }

    /**
     * The price a shopper pays, then the one it replaces, struck through. Built here, since get_price_html() adds
     * screen-reader sentences that the shop's stylesheet hides and an email shows.
     */
    private static function price( \WC_Product $product, string $separator, array $options ): string {
        if ( $product instanceof \WC_Product_Variable ) {
            $prices = $product->get_variation_prices( true )['price'];
            $low    = (float) reset( $prices );
            $high   = (float) end( $prices );

            /* translators: 1: lowest price, 2: highest price. */
            return $low < $high ? sprintf( esc_html_x( '%1$s – %2$s', 'price range', 'yayloyalty' ), wc_price( $low ), wc_price( $high ) ) : wc_price( $low );
        }

        $price = wc_price( wc_get_price_to_display( $product ) );

        if ( ! $product->is_on_sale() ) {
            return $price;
        }

        $regular = wc_price( wc_get_price_to_display( $product, [ 'price' => $product->get_regular_price() ] ) );

        return '<strong>' . $price . '</strong>' . $separator . '<del style="font-size:12px;color:' . esc_attr( $options['old_price_color'] ) . ';">' . $regular . '</del>';
    }
}
