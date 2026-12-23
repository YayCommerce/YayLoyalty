<?php
namespace YayLoyalty\Integrations\YayMail\Designs;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;
use YayMail\Elements\Image;

defined( 'ABSPATH' ) || exit;

/** A Points earned design led by the balance, with the reward it is heading to. */
final class PointsSummary extends PointsEarnedDesign {

    private const PANEL = '#6E2FF2';

    public function __construct() {
        parent::__construct();

        $this->id          = 'yayloyalty_points_earned_points_summary';
        $this->name        = __( 'Points Summary', 'yayloyalty' );
        $this->description = self::describe( __( 'The balance on a purple panel with coins, then the next reward and 4 products.', 'yayloyalty' ) );
    }

    protected function build(): array {
        $label = SettingsHelper::points_label_plural();

        /* translators: %s: the store's plural points label, e.g. "Points". */
        $button = sprintf( __( 'Shop to earn more %s', 'yayloyalty' ), $label );
        /* translators: %s: the store's plural points label, e.g. "Points". */
        $heading = sprintf( __( 'Treat yourself with your %s', 'yayloyalty' ), $label );

        return array_merge(
            [
                self::masthead(),
                $this->hero( $label ),
                $this->card_top(),
                self::card_bottom( $button, wc_get_page_permalink( 'shop' ) ),
            ],
            self::products( $heading, __( 'Hand-picked pieces you can redeem right now.', 'yayloyalty' ), 'product_grid', __( 'Shop all rewards', 'yayloyalty' ) ),
            [
                self::dark_footer( __( 'You\'re receiving this as a rewards member.', 'yayloyalty' ) ),
            ]
        );
    }

    private function hero( string $label ): array {
        /* translators: %s: the store's plural points label, e.g. "Points". */
        $caption = sprintf( __( '%s in your account', 'yayloyalty' ), $label );
        /* translators: %s: the points earned, e.g. "50". */
        $earned = sprintf( esc_html__( '+%s earned', 'yayloyalty' ), LoyaltyEmailShortcodes::tag( 'points' ) );
        $pill   = '<span style="display: inline-block;padding: 5px 14px;border-radius: 20px;background-color: #FFC24B;font-size: 13px;font-weight: 600;line-height: 20px;color: ' . self::INK . ';">' . $earned . '</span>';

        return self::section(
            [
                [
                    self::text( self::badge( 'left' ), '#ffffff', self::spacing( 0, 0, 0, 0 ) ),
                    self::text( self::line( LoyaltyEmailShortcodes::tag( 'balance' ), 'font-size: 76px;line-height: 96px;', 'left' ), '#ffffff', self::spacing( 0, 0, 0, 0 ), self::SERIF ),
                    self::text(
                        self::line( esc_html( $caption ), 'font-size: 17px;line-height: 26px;', 'left' )
                            . self::line( LoyaltyEmailShortcodes::tag( 'greeting' ) . ' ' . LoyaltyEmailShortcodes::tag( 'earned_message' ), 'padding: 6px 0 12px;font-size: 14px;line-height: 22px;color: #DCCDFB;', 'left' )
                            . self::line( $pill, 'line-height: 30px;', 'left' ),
                        '#ffffff',
                        self::spacing( 0, 0, 0, 0 )
                    ),
                ],
                [
                    Image::get_object_data(
                        [
                            'src'              => EmailParts::IMAGES_URL . 'points-summary-coins.png',
                            'alt'              => '',
                            'url'              => LoyaltyEmailShortcodes::tag( 'cta_url' ),
                            'width'            => '220',
                            'align'            => 'center',
                            'background_color' => self::CLEAR,
                            'padding'          => self::spacing( 10, 0, 10, 0 ),
                        ]
                    ),
                ],
            ],
            [
                'padding'              => self::spacing( 36, 30, 36, 36 ),
                'background_color'     => self::PANEL,
                'background_image'     => self::background( 'smooth-ribbons.png' ),
                'border_radius'        => self::corners( 36, 0 ),
                'vertical_align'       => 'middle',
                'responsive_on_mobile' => true,
            ],
            [ 56, 44 ]
        );
    }

    private function card_top(): array {
        return self::section(
            [
                [ self::text( LoyaltyEmailShortcodes::tag( 'next_reward_offer' ), self::INK, self::spacing( 24, 24, 8, 24 ) ) ],
            ],
            [
                'padding'                => self::spacing( 24, 30, 0, 30 ),
                'background_color'       => self::PAGE,
                'inner_background_color' => '#ffffff',
                'inner_border_radius'    => self::corners( 16, 0 ),
            ],
            [],
            [ self::edges( self::EDGE, 1, 1, 0, 1 ) ]
        );
    }
}
