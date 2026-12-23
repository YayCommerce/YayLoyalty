<?php
namespace YayLoyalty\Integrations\YayMail\Designs;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Integrations\YayMail\LoyaltyEmailShortcodes;

defined( 'ABSPATH' ) || exit;

/** A Points earned design led by the balance, with the reward it is heading to. */
final class PointsSummary extends PointsEarnedDesign {

    private const PANEL = '#6E2FF2';

    public function __construct() {
        parent::__construct();

        $this->id          = 'yayloyalty_points_earned_points_summary';
        $this->name        = __( 'Points Summary', 'yayloyalty' );
        $this->description = self::describe( __( 'The balance on a purple panel with coins, then the next reward and, with YayMail Pro, the 4 newest products.', 'yayloyalty' ) );
    }

    protected function build(): array {
        /* translators: %s: the store's plural points label, e.g. "Points". */
        $button = self::labelled( __( 'Shop to earn more %s', 'yayloyalty' ) );

        return array_merge(
            [
                self::masthead(),
                $this->hero(),
                self::card_top( [ [ self::text( LoyaltyEmailShortcodes::tag( 'next_reward_offer' ), self::INK, self::spacing( 24, 24, 8, 24 ) ) ] ], [ self::edges( self::EDGE, 1, 1, 0, 1 ) ], self::PANEL ),
                self::card_bottom( $button, wc_get_page_permalink( 'shop' ), self::ACCENT ),
            ],
            self::products( 'grid_heading', 4, 2, __( 'Shop all rewards', 'yayloyalty' ) ),
            [
                self::dark_footer( __( 'You\'re receiving this as a rewards member.', 'yayloyalty' ) ),
            ]
        );
    }

    private function hero(): array {
        /* translators: %s: the store's plural points label, e.g. "Points". */
        $caption = self::labelled( __( '%s in your account', 'yayloyalty' ) );
        /* translators: %s: the points earned, e.g. "50". */
        $earned = sprintf( esc_html__( '+%s earned', 'yayloyalty' ), LoyaltyEmailShortcodes::tag( 'points' ) );
        $pill   = '<span style="display: inline-block;padding: 5px 14px;border-radius: 20px;background-color: #F6B342;background-image: linear-gradient(90deg, #FECE69, #EF9926);font-size: 13px;font-weight: 600;line-height: 20px;color: ' . self::INK . ';">' . $earned . '</span>';

        return self::section(
            [
                [
                    self::text( self::badge( EmailParts::start(), '#8B59F5' ), '#ffffff', self::spacing( 0, 0, 0, 0 ) ),
                    self::text( self::line( LoyaltyEmailShortcodes::tag( 'balance' ), 'font-size: 76px;line-height: 96px;', EmailParts::start() ), '#ffffff', self::spacing( 0, 0, 0, 0 ), self::SERIF ),
                    self::text(
                        self::line( $caption, 'font-size: 17px;line-height: 26px;', EmailParts::start() )
                            . self::line( LoyaltyEmailShortcodes::tag( 'greeting' ) . ' ' . LoyaltyEmailShortcodes::tag( 'earned_message' ), 'padding: 6px 0 12px;font-size: 14px;line-height: 22px;color: #DCCDFB;', EmailParts::start() )
                            . self::line( $pill, 'line-height: 30px;', EmailParts::start() ),
                        '#ffffff',
                        self::spacing( 0, 0, 0, 0 )
                    ),
                ],
                [
                    self::picture( 'points-summary-coins.png', '', 220, self::spacing( 10, 0, 10, 0 ) ),
                ],
            ],
            [
                'padding'              => self::spacing( 36, 30, 36, 30 ),
                'background_color'     => self::PANEL,
                'background_image'     => self::background( 'smooth-ribbons.png' ),
                'border_radius'        => self::corners( 36, 0 ),
                'vertical_align'       => 'middle',
                'responsive_on_mobile' => true,
            ],
            [ 56, 44 ]
        );
    }
}
