<?php
namespace YayLoyalty\Pro\Integrations\YayMail\Designs;

use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;

defined( 'ABSPATH' ) || exit;

/** The Birthday points email's starting design: a cream card with gift boxes. */
final class PrintedCard extends BirthdayDesign {

    protected const INK    = '#2E1745';
    protected const TEXT   = '#301D39';
    protected const MUTED  = '#655774';
    protected const LABEL  = '#635173';
    protected const PURPLE = '#5D3288';
    protected const BUTTON = '#35204D';
    protected const BAR    = '#F0E4F9';
    protected const EDGE   = '#E7DFF0';

    private const CREAM = '#FBF3E5';

    public function __construct() {
        parent::__construct();

        $this->id          = 'yayloyalty_birthday_points_printed_card';
        $this->name        = __( 'Printed Card', 'yayloyalty' );
        $this->description = __( 'A cream birthday card with gift boxes, then the balance and, with YayMail Pro, 2 products on sale.', 'yayloyalty' );
    }

    protected function build(): array {
        return array_merge(
            [
                self::masthead( self::CREAM, self::SERIF ),
                $this->hero(),
            ],
            self::balance( '#F7F1FC', '#ffffff' ),
            self::products( '#ffffff' ),
            [ self::card_footer( '#9A90A6', '#C2BCCA', self::BUTTON ) ]
        );
    }

    private function hero(): array {
        $points = '<div style="width: 240px;margin: 0 auto;padding: 16px 10px;border-radius: 60px;background-color: #F4E9F4;text-align: center;">'
            . '<div style="font-size: 42px;font-weight: 700;line-height: 50px;">+' . LoyaltyEmailShortcodes::tag( 'points' ) . '</div>'
            . '<div style="font-size: 13px;font-weight: 600;letter-spacing: 1px;line-height: 20px;text-transform: uppercase;">' . self::points_caption() . '</div></div>';

        return self::section(
            [
                [
                    self::text( self::line( esc_html__( 'Happy birthday!', 'yayloyalty' ), 'font-size: 56px;line-height: 60px;' ), '#4F255F', self::spacing( 0, 160, 22, 160 ), self::SERIF ),
                    self::text( $points, '#512563', self::spacing( 0, 20, 0, 20 ) ),
                    self::message( self::TEXT ),
                ],
            ],
            [
                'padding'          => self::spacing( 48, 0, 48, 0 ),
                'background_color' => self::CREAM,
                'background_image' => self::background( 'printed-card.png' ),
            ]
        );
    }
}
