<?php
namespace YayLoyalty\Pro\Integrations\YayMail\Designs;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;
use YayLoyalty\Integrations\YayMail\LoyaltyLibraryTemplate;
use YayLoyalty\Integrations\YayMail\YayMailIntegration;
use YayLoyalty\Pro\Emails\BirthdayPointsEmail;

defined( 'ABSPATH' ) || exit;

/** What the Birthday points designs share: the shop's name on top, the balance card with its button, and the product section. */
abstract class BirthdayDesign extends LoyaltyLibraryTemplate {

    /** Each design's own palette, from its Figma frame. */
    protected const INK    = '';
    protected const TEXT   = '';
    protected const MUTED  = '';
    protected const LABEL  = '';
    protected const PURPLE = '';
    protected const BUTTON = '';
    protected const BAR    = '';
    protected const EDGE   = '';

    public function __construct() {
        parent::__construct();

        $this->email_type        = BirthdayPointsEmail::ID;
        $this->template_settings = [ 'text_link_color' => static::PURPLE ];
        $this->modified_date     = '2026-12-23';
    }

    protected static function masthead( string $background, string $font ): array {
        return self::text( self::line( '[yaymail_site_name]', 'font-size: 20px;font-weight: 600;letter-spacing: 3px;line-height: 28px;' ), static::TEXT, self::spacing( 16, 30, 16, 30 ), $font, $background );
    }

    /** The label under or beside the points. */
    protected static function points_caption(): string {
        /* translators: %s: the store's plural points label, e.g. "Points". */
        return self::labelled( __( 'Birthday %s', 'yayloyalty' ) );
    }

    /** The greeting and the email's own message, closing the hero. */
    protected static function message( string $color ): array {
        return self::text(
            self::line( LoyaltyEmailShortcodes::tag( 'greeting' ), 'font-size: 15px;font-weight: 600;line-height: 24px;' )
                . self::line( LoyaltyEmailShortcodes::tag( 'birthday_message' ), 'font-size: 15px;line-height: 24px;' ),
            $color,
            self::spacing( 16, 110, 0, 110 )
        );
    }

    /** The two-cell balance card and the button under it. */
    protected static function balance( string $background, string $edge ): array {
        $balance = '<div style="text-align: center;">' . EmailParts::figure( __( 'Current balance', 'yayloyalty' ), LoyaltyEmailShortcodes::tag( 'balance_points' ), static::LABEL, static::INK ) . '</div>';
        $value   = LoyaltyEmailShortcodes::tag(
            'reward_value',
            [
                'label_color' => static::LABEL,
                'value_color' => static::INK,
            ]
        );

        return [
            self::section(
                [
                    [ self::text( $balance, static::INK, self::spacing( 18, 10, 16, 10 ) ) ],
                    [ self::text( '<div style="text-align: center;">' . $value . '</div>', static::INK, self::spacing( 18, 10, 16, 10 ) ) ],
                ],
                [
                    'padding'                => self::spacing( 34, 30, 0, 30 ),
                    'background_color'       => $background,
                    'inner_background_color' => '#ffffff',
                    'inner_border_radius'    => self::corners( 8, 8 ),
                ],
                [],
                is_rtl()
                    ? [ self::edges( $edge, 1, 1, 1, 0 ), self::edges( $edge, 1, 0, 1, 1 ) ]
                    : [ self::edges( $edge, 1, 0, 1, 1 ), self::edges( $edge, 1, 1, 1, 0 ) ]
            ),
            self::button(
                LoyaltyEmailShortcodes::tag( 'cta_text' ) . ' &rarr;',
                LoyaltyEmailShortcodes::tag( 'cta_url' ),
                [
                    'padding'                 => self::spacing( 14, 30, 34, 30 ),
                    'button_padding'          => self::spacing( 9, 20, 9, 20 ),
                    'font_size'               => '14',
                    'background_color'        => $background,
                    'button_background_color' => static::BUTTON,
                    'text_color'              => '#ffffff',
                    'border_radius'           => self::corners( 5, 5 ),
                ]
            ),
        ];
    }

    /** Heading, bonus bar, products on sale and the shop link; [] when YayMail can't show products. */
    protected static function products( string $background ): array {
        if ( ! YayMailIntegration::has_products_block() ) {
            return [];
        }

        $products = self::products_block(
            'on_sale',
            2,
            2,
            [
                'background_color'    => $background,
                'text_color'          => static::INK,
                'sale_price_color'    => static::PURPLE,
                'regular_price_color' => static::MUTED,
            ]
        );
        $bonus    = LoyaltyEmailShortcodes::tag(
            'bundle_points',
            [
                'background_color' => static::BAR,
                'text_color'       => static::INK,
                'points_color'     => static::PURPLE,
            ]
        );
        $link     = '<a href="' . LoyaltyEmailShortcodes::tag( 'cta_url' ) . '" style="color: ' . static::PURPLE . ';text-decoration: underline;">' . esc_html__( 'Shop the birthday edit', 'yayloyalty' ) . ' &rarr;</a>';

        return [
            self::text(
                LoyaltyEmailShortcodes::tag(
                    'birthday_heading',
                    [
                        'heading_color' => static::INK,
                        'font'          => self::SERIF,
                    ]
                ),
                static::INK,
                self::spacing( 34, 30, 10, 30 ),
                self::SANS,
                $background
            ),
            self::text( $bonus, static::INK, self::spacing( 0, 30, 14, 30 ), self::SANS, $background ),
            $products,
            self::text( self::line( $link, 'font-size: 14px;font-weight: 600;line-height: 20px;' ), static::PURPLE, self::spacing( 10, 30, 34, 30 ), self::SANS, $background ),
        ];
    }

    /** The reason, then the store's address for replies. */
    protected static function card_footer( string $color, string $link_color, string $background ): array {
        $contact = self::link( __( 'Contact us', 'yayloyalty' ), 'mailto:' . get_option( 'woocommerce_email_from_address' ), $link_color );

        return self::footer(
            '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width: 100%;"><tr>'
                . '<td style="padding: 0;text-align: ' . EmailParts::start() . ';font-size: 12px;line-height: 18px;">' . esc_html__( 'You\'re receiving this as a rewards member.', 'yayloyalty' ) . '</td>'
                . '<td style="padding: 0;text-align: ' . EmailParts::end() . ';font-size: 12px;line-height: 18px;">' . $contact . '</td></tr></table>',
            $color,
            $background,
            self::spacing( 18, 30, 18, 30 )
        );
    }
}
