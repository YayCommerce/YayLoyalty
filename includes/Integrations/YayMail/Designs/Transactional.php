<?php
namespace YayLoyalty\Integrations\YayMail\Designs;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;

defined( 'ABSPATH' ) || exit;

/** The Points earned email's starting design: the points just earned, then the balance and the way to the next reward. */
final class Transactional extends PointsEarnedDesign {

    public function __construct() {
        parent::__construct();

        $this->id          = 'yayloyalty_points_earned_transactional';
        $this->name        = __( 'Transactional', 'yayloyalty' );
        $this->description = self::describe( __( 'The points just earned on a purple panel, then the balance, the next reward and, with YayMail Pro, the 3 newest products.', 'yayloyalty' ) );
    }

    protected function build(): array {
        $account = wc_get_page_permalink( 'myaccount' );
        $ways    = self::link( __( 'Ways to earn', 'yayloyalty' ), $account, '#DED4F7' ) . ' &middot; ' . self::link( __( 'Ways to redeem', 'yayloyalty' ), $account, '#DED4F7' );

        return array_merge(
            [
                self::masthead(),
                $this->hero(),
                $this->figures(),
                self::card_bottom( esc_html__( 'Explore rewards', 'yayloyalty' ), LoyaltyEmailShortcodes::tag( 'cta_url' ), self::INK ),
            ],
            self::products( 'trio_heading', 3, 3, __( 'Shop new arrivals', 'yayloyalty' ) ),
            [
                self::dark_footer( __( 'You\'re receiving this email because you\'re a member of our rewards program.', 'yayloyalty' ), self::line( $ways, 'padding: 8px 0 0;font-size: 12px;line-height: 18px;' ) ),
            ]
        );
    }

    private function hero(): array {
        return self::section(
            [
                [
                    self::text( self::badge( 'center', '#7D47E6' ), '#ffffff', self::spacing( 0, 30, 0, 30 ) ),
                    self::text( self::line( '+' . LoyaltyEmailShortcodes::tag( 'points' ), 'font-size: 96px;line-height: 116px;' ), '#ffffff', self::spacing( 0, 20, 6, 20 ), self::SERIF ),
                    self::text(
                        self::line( LoyaltyEmailShortcodes::tag( 'greeting' ), 'font-size: 18px;line-height: 26px;' )
                            . self::line( LoyaltyEmailShortcodes::tag( 'earned_message' ), 'font-size: 15px;line-height: 24px;color: #C4BAE6;' ),
                        self::PAGE,
                        self::spacing( 0, 60, 0, 60 )
                    ),
                ],
            ],
            [
                'padding'          => self::spacing( 66, 0, 48, 0 ),
                'background_color' => self::ACCENT,
                'background_image' => self::background( 'hero-balance.png', 'cover', 'top_center' ),
            ]
        );
    }

    private function figures(): array {
        $balance = EmailParts::figure( __( 'Your balance', 'yayloyalty' ), LoyaltyEmailShortcodes::tag( 'balance_points' ), self::MUTED, self::INK, self::SERIF );
        $value   = LoyaltyEmailShortcodes::tag(
            'reward_value',
            [
                'label'       => __( 'Worth in rewards', 'yayloyalty' ),
                'value_color' => self::ACCENT,
                'font'        => self::SERIF,
            ]
        );

        return self::card_top(
            [
                [ self::text( $balance, self::INK, self::spacing( 24, 24, 10, 24 ) ) ],
                [ self::text( $value, self::INK, self::spacing( 24, 24, 10, 24 ) ) ],
            ],
            is_rtl()
                ? [ self::edges( self::EDGE, 1, 1, 0, 0 ), self::edges( self::EDGE, 1, 0, 0, 1 ) ]
                : [ self::edges( self::EDGE, 1, 0, 0, 1 ), self::edges( self::EDGE, 1, 1, 0, 0 ) ],
            self::ACCENT
        );
    }
}
