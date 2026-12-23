<?php
namespace YayLoyalty\Pro\Integrations\YayMail\Designs;

use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;

defined( 'ABSPATH' ) || exit;

/** The Birthday points email's starting design: a cream card with gift boxes. */
final class PrintedCard extends BirthdayDesign {

    private const CREAM = '#FAF2E4';

    public function __construct() {
        parent::__construct();

        $this->id          = 'yayloyalty_birthday_points_printed_card';
        $this->name        = __( 'Printed Card', 'yayloyalty' );
        $this->description = __( 'A cream birthday card with gift boxes, then the balance and 2 products.', 'yayloyalty' );
    }

    protected function build(): array {
        return array_merge(
            [
                self::masthead( self::CREAM, self::SERIF ),
                $this->hero(),
            ],
            self::balance( '#F7F1FC', self::INK ),
            self::products( 'product_rows', '#ffffff', '#F7F1FC' ),
            [ self::card_footer( '#D9CDE4', self::INK ) ]
        );
    }

    private function hero(): array {
        $points = '<div style="width: 240px;margin: 0 auto;padding: 16px 10px;border: 1px solid #DCC9E8;border-radius: 60px;background-color: #F4E9FA;text-align: center;">'
            . '<div style="font-size: 42px;font-weight: 700;line-height: 50px;">+' . LoyaltyEmailShortcodes::tag( 'points' ) . '</div>'
            . '<div style="font-size: 13px;font-weight: 600;letter-spacing: 1px;line-height: 20px;text-transform: uppercase;">' . self::points_caption() . '</div></div>';

        return self::section(
            [
                [
                    self::text( self::line( esc_html__( 'Happy birthday!', 'yayloyalty' ), 'font-size: 56px;line-height: 60px;' ), self::PLUM, self::spacing( 0, 160, 22, 160 ), self::SERIF ),
                    self::text( $points, self::PLUM, self::spacing( 0, 20, 0, 20 ) ),
                    self::message( self::PLUM ),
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
