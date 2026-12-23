<?php
namespace YayLoyalty\Pro\Integrations\YayMail\Designs;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;
use YayLoyalty\Integrations\YayMail\LoyaltyLibraryTemplate;
use YayLoyalty\Pro\Emails\BirthdayPointsEmail;

defined( 'ABSPATH' ) || exit;

/** What the Birthday points designs share: the shop's name on top, the balance card with its button, and the product section. */
abstract class BirthdayDesign extends LoyaltyLibraryTemplate {

    protected const INK    = '#331F4D';
    protected const PLUM   = '#4F255F';
    protected const PURPLE = '#5C3580';
    protected const EDGE   = '#E3D7EE';

    public function __construct() {
        parent::__construct();

        $this->email_type        = BirthdayPointsEmail::ID;
        $this->template_settings = [ 'text_link_color' => self::PURPLE ];
        $this->modified_date     = '2026-12-23';
    }

    protected static function masthead( string $background, string $font ): array {
        return self::text( self::line( '[yaymail_site_name]', 'font-size: 20px;font-weight: 600;letter-spacing: 3px;line-height: 28px;' ), self::INK, self::spacing( 16, 30, 16, 30 ), $font, $background );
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
    protected static function balance( string $background, string $button_color ): array {
        $balance = '<div style="text-align: center;">' . EmailParts::figure( __( 'Current balance', 'yayloyalty' ), LoyaltyEmailShortcodes::tag( 'balance_points' ), self::PLUM, self::INK ) . '</div>';
        $value   = LoyaltyEmailShortcodes::tag(
            'reward_value',
            [
                'label_color' => self::PLUM,
                'value_color' => self::INK,
            ]
        );

        return [
            self::section(
                [
                    [ self::text( $balance, self::INK, self::spacing( 18, 10, 16, 10 ) ) ],
                    [ self::text( '<div style="text-align: center;">' . $value . '</div>', self::INK, self::spacing( 18, 10, 16, 10 ) ) ],
                ],
                [
                    'padding'                => self::spacing( 34, 30, 0, 30 ),
                    'background_color'       => $background,
                    'inner_background_color' => '#ffffff',
                    'inner_border_radius'    => self::corners( 8, 8 ),
                ],
                [],
                is_rtl()
                    ? [ self::edges( self::EDGE, 1, 1, 1, 0 ), self::edges( self::EDGE, 1, 0, 1, 1 ) ]
                    : [ self::edges( self::EDGE, 1, 0, 1, 1 ), self::edges( self::EDGE, 1, 1, 1, 0 ) ]
            ),
            self::button(
                LoyaltyEmailShortcodes::tag( 'cta_text' ) . ' &rarr;',
                LoyaltyEmailShortcodes::tag( 'cta_url' ),
                [
                    'padding'                 => self::spacing( 14, 30, 34, 30 ),
                    'button_padding'          => self::spacing( 9, 20, 9, 20 ),
                    'font_size'               => '14',
                    'background_color'        => $background,
                    'button_background_color' => $button_color,
                    'text_color'              => '#ffffff',
                    'border_radius'           => self::corners( 5, 5 ),
                ]
            ),
        ];
    }

    /** Heading, bonus bar, products and the shop link. */
    protected static function products( string $part, string $background, string $tile ): array {
        $products = LoyaltyEmailShortcodes::tag(
            $part,
            [
                'text_color'   => self::INK,
                'price_color'  => self::PURPLE,
                'tile_color'   => $tile,
                'border_color' => self::EDGE,
            ]
        );
        $link     = '<a href="' . LoyaltyEmailShortcodes::tag( 'cta_url' ) . '" style="color: ' . self::PURPLE . ';text-decoration: underline;">' . esc_html__( 'Shop the birthday edit', 'yayloyalty' ) . ' &rarr;</a>';

        return [
            self::text(
                LoyaltyEmailShortcodes::tag(
                    'birthday_heading',
                    [
                        'heading_color' => self::INK,
                        'font'          => self::SERIF,
                    ]
                ),
                self::INK,
                self::spacing( 34, 30, 10, 30 ),
                self::SANS,
                $background
            ),
            self::text( LoyaltyEmailShortcodes::tag( 'bundle_points' ), self::PLUM, self::spacing( 0, 30, 14, 30 ), self::SANS, $background ),
            self::text( $products, self::INK, self::spacing( 0, 30, 0, 30 ), self::SANS, $background ),
            self::text( self::line( $link, 'font-size: 14px;font-weight: 600;line-height: 20px;' ), self::PURPLE, self::spacing( 10, 30, 34, 30 ), self::SANS, $background ),
        ];
    }

    /** The reason, then the store's address for replies. */
    protected static function card_footer( string $color, string $background ): array {
        $contact = self::link( __( 'Contact us', 'yayloyalty' ), 'mailto:' . get_option( 'woocommerce_email_from_address' ), $color );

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
