<?php
namespace YayLoyalty\Pro\Integrations\YayMail\Designs;

use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;

defined( 'ABSPATH' ) || exit;

/** A Birthday points design in lavender, with a handwritten title and a cake. */
final class LavenderCard extends BirthdayDesign {

    private const PAGE     = '#FDF9FE';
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
            self::balance( self::PAGE, self::PURPLE ),
            self::products( 'product_pair', self::PAGE, self::PAGE ),
            [ self::card_footer( self::PLUM, '#F0E4F9' ) ]
        );
    }

    private function hero(): array {
        $points = '<span style="display: inline-block;padding: 8px 26px;border-radius: 40px;background-color: #ffffff;line-height: 44px;">'
            . '<span style="font-size: 36px;font-weight: 700;vertical-align: middle;">+' . LoyaltyEmailShortcodes::tag( 'points' ) . '</span> '
            . '<span style="font-size: 12px;font-weight: 600;letter-spacing: 1px;text-transform: uppercase;vertical-align: middle;">' . self::points_caption() . '</span></span>';

        return self::section(
            [
                [
                    self::picture( 'birthday-lavender-card-title.png', __( 'Happy birthday!', 'yayloyalty' ), 250, self::spacing( 0, 20, 0, 20 ) ),
                    self::picture( 'birthday-cake.png', '', 110, self::spacing( 0, 20, 0, 20 ) ),
                    self::text( self::line( $points, 'line-height: 60px;' ), self::PURPLE, self::spacing( 12, 20, 0, 20 ) ),
                    self::message( self::PLUM ),
                ],
            ],
            [
                'padding'          => self::spacing( 26, 0, 26, 0 ),
                'background_color' => self::LAVENDER,
                'background_image' => self::background( 'lavender-card.png' ),
            ]
        );
    }
}
