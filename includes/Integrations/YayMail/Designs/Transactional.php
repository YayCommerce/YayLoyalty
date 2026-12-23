<?php
namespace YayLoyalty\Integrations\YayMail\Designs;

use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;

defined( 'ABSPATH' ) || exit;

/** The Points earned email's starting design: the points just earned, then the balance and the way to the next reward. */
final class Transactional extends PointsEarnedDesign {

    public function __construct() {
        parent::__construct();

        $this->id          = 'yayloyalty_points_earned_transactional';
        $this->name        = __( 'Transactional', 'yayloyalty' );
        $this->description = self::describe( __( 'The points just earned on a purple panel, then the balance, the next reward and 3 products.', 'yayloyalty' ) );
    }

    protected function build(): array {
        $label   = SettingsHelper::points_label_plural();
        $account = wc_get_page_permalink( 'myaccount' );
        $ways    = self::link( __( 'Ways to earn', 'yayloyalty' ), $account, '#ffffff' ) . ' &middot; ' . self::link( __( 'Ways to redeem', 'yayloyalty' ), $account, '#ffffff' );

        /* translators: %s: the store's plural points label, e.g. "Points". */
        $heading = sprintf( __( 'Spend your %s on something new', 'yayloyalty' ), $label );

        return array_merge(
            [
                self::masthead(),
                $this->hero(),
                $this->card_top(),
                self::card_bottom( __( 'Explore rewards', 'yayloyalty' ), LoyaltyEmailShortcodes::tag( 'cta_url' ) ),
            ],
            self::products( $heading, __( 'Fresh picks you can redeem at checkout.', 'yayloyalty' ), 'product_trio', __( 'Shop new arrivals', 'yayloyalty' ) ),
            [
                self::dark_footer( __( 'You\'re receiving this email because you\'re a member of our rewards program.', 'yayloyalty' ), self::line( $ways, 'padding: 8px 0 0;font-size: 12px;line-height: 18px;' ) ),
            ]
        );
    }

    private function hero(): array {
        return self::section(
            [
                [
                    self::text( self::badge( 'center' ), '#ffffff', self::spacing( 0, 30, 0, 30 ) ),
                    self::text( self::line( '+' . LoyaltyEmailShortcodes::tag( 'points' ), 'font-size: 96px;line-height: 116px;' ), '#ffffff', self::spacing( 0, 20, 6, 20 ), self::SERIF ),
                    self::text(
                        self::line( LoyaltyEmailShortcodes::tag( 'greeting' ), 'font-size: 18px;line-height: 26px;' )
                            . self::line( LoyaltyEmailShortcodes::tag( 'earned_message' ), 'font-size: 15px;line-height: 24px;color: #DCCDFB;' ),
                        '#ffffff',
                        self::spacing( 0, 60, 0, 60 )
                    ),
                ],
            ],
            [
                'padding'          => self::spacing( 66, 0, 76, 0 ),
                'background_color' => self::ACCENT,
                'background_image' => self::background( 'hero-balance.png' ),
            ]
        );
    }

    private function card_top(): array {
        $balance = '<div style="font-size: 12px;font-weight: 600;line-height: 18px;letter-spacing: 1px;text-transform: uppercase;color: ' . self::MUTED . ';">' . esc_html__( 'Your balance', 'yayloyalty' ) . '</div>'
            . '<div style="font-family: ' . self::SERIF . ';font-size: 24px;font-weight: 600;line-height: 34px;color: ' . self::INK . ';">' . LoyaltyEmailShortcodes::tag( 'balance_points' ) . '</div>';
        $value   = LoyaltyEmailShortcodes::tag(
            'reward_value',
            [
                'label'       => __( 'Worth in rewards', 'yayloyalty' ),
                'value_color' => self::ACCENT,
                'font'        => self::SERIF,
            ]
        );

        return self::section(
            [
                [ self::text( $balance, self::INK, self::spacing( 24, 10, 10, 24 ) ) ],
                [ self::text( $value, self::INK, self::spacing( 24, 24, 10, 10 ) ) ],
            ],
            [
                'padding'                => self::spacing( 24, 30, 0, 30 ),
                'background_color'       => self::PAGE,
                'inner_background_color' => '#ffffff',
                'inner_border_radius'    => self::corners( 16, 0 ),
            ],
            [],
            [ self::edges( self::EDGE, 1, 0, 0, 1 ), self::edges( self::EDGE, 1, 1, 0, 0 ) ]
        );
    }
}
