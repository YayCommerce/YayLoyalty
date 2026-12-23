<?php
namespace YayLoyalty\Integrations\YayMail\Designs;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;
use YayLoyalty\Integrations\YayMail\LoyaltyLibraryTemplate;
use YayLoyalty\Integrations\YayMail\YayMailIntegration;

defined( 'ABSPATH' ) || exit;

/** What the Points earned designs share: the purple palette, the shop's name on top, the product section and the dark footer. */
abstract class PointsEarnedDesign extends LoyaltyLibraryTemplate {

    protected const PAGE   = '#F8F6FF';
    protected const INK    = '#170B33';
    protected const MUTED  = '#6A6485';
    protected const ACCENT = '#5D19E0';
    protected const EDGE   = '#E4DDF5';

    public function __construct() {
        parent::__construct();

        $this->email_type        = PointsEarnedEmail::ID;
        $this->template_settings = [ 'text_link_color' => self::ACCENT ];
        $this->modified_date     = '2026-12-23';
    }

    protected static function masthead(): array {
        return self::text( self::line( '[yaymail_site_name]', 'font-size: 20px;font-weight: 600;letter-spacing: 2px;line-height: 28px;' ), self::INK, self::spacing( 24, 30, 24, 30 ), self::SERIF, self::PAGE );
    }

    /** The label pill on the purple hero. */
    protected static function badge( string $align, string $background ): string {
        /* translators: %s: the store's plural points label, e.g. "Points". */
        $label = self::labelled( __( '%s earned', 'yayloyalty' ) );

        return self::line( '<span style="display: inline-block;padding: 4px 12px;border-radius: 20px;background-color: ' . $background . ';font-size: 12px;font-weight: 600;letter-spacing: 2px;line-height: 18px;text-transform: uppercase;">' . $label . '</span>', 'line-height: 26px;', $align );
    }

    /**
     * The top of the white card, which card_bottom() closes. With the hero's color behind it, the card looks laid over
     * the hero's edge; emails can't really overlap.
     */
    protected static function card_top( array $columns, array $borders, string $hero_color ): array {
        return self::section(
            $columns,
            [
                'padding'                => self::spacing( 0, 30, 0, 30 ),
                'background_color'       => $hero_color,
                'inner_background_color' => '#ffffff',
                'inner_border_radius'    => self::corners( 16, 0 ),
            ],
            [],
            $borders
        );
    }

    /**
     * The bottom of the white card: the way to the next reward and the button.
     *
     * @param string $button_text Escaped.
     * @param string $count_color The color of "150 / 200".
     */
    protected static function card_bottom( string $button_text, string $button_url, string $count_color ): array {
        return self::section(
            [
                [
                    self::text( LoyaltyEmailShortcodes::tag( 'next_reward', [ 'count_color' => $count_color ] ), self::MUTED, self::spacing( 10, 24, 0, 24 ) ),
                    self::button(
                        $button_text,
                        $button_url,
                        [
                            'align'                   => EmailParts::start(),
                            'padding'                 => self::spacing( 18, 24, 24, 24 ),
                            'button_padding'          => self::spacing( 13, 28, 13, 28 ),
                            'button_background_color' => self::ACCENT,
                            'text_color'              => '#ffffff',
                            'border_radius'           => self::corners( 30, 30 ),
                        ]
                    ),
                ],
            ],
            [
                'padding'                => self::spacing( 0, 30, 30, 30 ),
                'background_color'       => self::PAGE,
                'inner_background_color' => '#ffffff',
                'inner_border_radius'    => self::corners( 0, 16 ),
            ],
            [],
            [ self::edges( self::EDGE, 0, 1, 1, 1 ) ]
        );
    }

    /** Heading, the newest products and an outlined button to the shop; [] when YayMail can't show products. */
    protected static function products( string $heading_part, int $count, int $per_row, string $button_text ): array {
        if ( ! YayMailIntegration::has_products_block() ) {
            return [];
        }

        $products = self::products_block(
            'newest',
            $count,
            $per_row,
            [
                'background_color'    => self::PAGE,
                'text_color'          => self::INK,
                'sale_price_color'    => self::MUTED,
                'regular_price_color' => self::MUTED,
            ]
        );

        return [
            self::text(
                LoyaltyEmailShortcodes::tag(
                    $heading_part,
                    [
                        'heading_color' => self::INK,
                        'text_color'    => self::MUTED,
                        'font'          => self::SERIF,
                    ]
                ),
                self::INK,
                self::spacing( 14, 30, 18, 30 ),
                self::SANS,
                self::PAGE
            ),
            $products,
            self::button(
                esc_html( $button_text ),
                wc_get_page_permalink( 'shop' ),
                [
                    'padding'                 => self::spacing( 10, 30, 40, 30 ),
                    'button_padding'          => self::spacing( 13, 28, 13, 28 ),
                    'background_color'        => self::PAGE,
                    'button_background_color' => self::PAGE,
                    'text_color'              => self::INK,
                    'border'                  => [
                        'side'  => 'all',
                        'width' => '1',
                        'style' => 'solid',
                        'color' => self::INK,
                    ],
                    'border_radius'           => self::corners( 30, 30 ),
                ]
            ),
        ];
    }

    /** @param string $extra Escaped HTML between the shop's name and the reason. */
    protected static function dark_footer( string $reason, string $extra = '' ): array {
        $account = wc_get_page_permalink( 'myaccount' );
        $links   = [
            self::link( __( 'Unsubscribe', 'yayloyalty' ), $account, self::PAGE ),
            self::link( __( 'Preferences', 'yayloyalty' ), $account, self::PAGE ),
            self::link( __( 'View in browser', 'yayloyalty' ), $account, self::PAGE ),
        ];

        return self::footer(
            self::line( '[yaymail_site_name]', 'font-family: ' . self::SERIF . ';font-size: 18px;font-weight: 600;letter-spacing: 2px;line-height: 26px;' )
                . $extra
                . self::line( esc_html( $reason ), 'padding: 12px 0;font-size: 12px;line-height: 18px;color: #A59BC9;' )
                . self::line( implode( ' &middot; ', $links ), 'font-size: 12px;line-height: 18px;' ),
            self::PAGE,
            self::INK,
            self::spacing( 32, 30, 32, 30 )
        );
    }

    /** The library card's text. */
    protected static function describe( string $sentence ): string {
        return $sentence . ' ' . __( 'The footer links open My Account: set your own unsubscribe, preferences and browser links before you use it.', 'yayloyalty' );
    }
}
