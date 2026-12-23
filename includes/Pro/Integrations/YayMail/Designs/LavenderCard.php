<?php
namespace YayLoyalty\Pro\Integrations\YayMail\Designs;

use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;

defined( 'ABSPATH' ) || exit;

/** A Birthday points design in lavender, with a handwritten title and a cake. */
final class LavenderCard extends BirthdayDesign {

    protected const INK    = '#352347';
    protected const TEXT   = '#352347';
    protected const MUTED  = '#614F6F';
    protected const LABEL  = '#614F6F';
    protected const PURPLE = '#5D3878';
    protected const BUTTON = '#5D3878';
    protected const BAR    = '#F0E7F7';
    protected const EDGE   = '#E4D5EC';

    /** Caveat in Figma; most mail apps show the reader's own handwriting font instead. */
    private const SCRIPT   = 'Caveat, Bradley Hand, Segoe Script, cursive';
    private const PAGE     = '#FCF9FE';
    private const LAVENDER = '#E6D7F1';

    public function __construct() {
        parent::__construct();

        $this->id          = 'yayloyalty_birthday_points_lavender_card';
        $this->name        = __( 'Lavender Card', 'yayloyalty' );
        $this->description = __( 'A lavender birthday card with a handwritten title and a cake, then the balance and 2 products.', 'yayloyalty' );
    }

    protected function build(): array {
        return array_merge(
            [
                self::masthead( self::PAGE, self::SANS ),
                $this->hero(),
            ],
            self::balance( self::PAGE, '#F3EBF8' ),
            self::products( 'product_pair', self::PAGE, self::PAGE ),
            [ self::card_footer( self::MUTED, self::PURPLE, self::BAR ) ]
        );
    }

    private function hero(): array {
        $points = '<span style="display: inline-block;padding: 8px 26px;border: 1px solid ' . self::EDGE . ';border-radius: 40px;background-color: #ffffff;line-height: 44px;">'
            . '<span style="font-size: 36px;font-weight: 700;vertical-align: middle;">+' . LoyaltyEmailShortcodes::tag( 'points' ) . '</span> '
            . '<span style="padding-left: 6px;font-size: 12px;font-weight: 600;letter-spacing: 1px;text-transform: uppercase;vertical-align: middle;color: ' . self::INK . ';">' . self::points_caption() . '</span></span>';

        return self::section(
            [
                [
                    self::text( self::line( esc_html_x( 'Happy', 'first line of "Happy Birthday!"', 'yayloyalty' ), 'font-size: 14px;font-weight: 600;letter-spacing: 3px;line-height: 20px;text-transform: uppercase;' ), self::INK, self::spacing( 0, 20, 0, 20 ) ),
                    self::text( self::line( esc_html_x( 'Birthday!', 'second line of "Happy Birthday!"', 'yayloyalty' ), 'font-size: 62px;font-style: italic;line-height: 72px;' ), self::INK, self::spacing( 0, 20, 0, 20 ), self::SCRIPT ),
                    self::picture( 'birthday-cake.png', '', 130, self::spacing( 0, 20, 0, 20 ) ),
                    self::text( self::line( $points, 'line-height: 60px;' ), self::PURPLE, self::spacing( 12, 20, 0, 20 ) ),
                    self::message( self::MUTED ),
                ],
            ],
            [
                'padding'          => self::spacing( 26, 0, 26, 0 ),
                'background_color' => self::LAVENDER,
                'background_image' => self::background( 'lavender-card.png', '100% 100%' ),
            ]
        );
    }
}
