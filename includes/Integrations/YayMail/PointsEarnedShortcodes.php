<?php
namespace YayLoyalty\Integrations\YayMail;

use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayMail\Utils\SingletonTrait;

defined( 'ABSPATH' ) || exit;

/**
 * The Points earned email's YayMail shortcodes, from PointsEarnedEmail's template values.
 *
 * @method static PointsEarnedShortcodes get_instance()
 */
class PointsEarnedShortcodes extends LoyaltyEmailShortcodes {

    use SingletonTrait;

    protected const VALUE_KEYS = [
        'earned_message' => 'earned_text',
        'balance_points' => 'balance_text',
    ];

    protected const HTML_KEYS = [ 'earned_message' ];

    public $available_email_ids = [ PointsEarnedEmail::ID ];

    protected function yaymail_email(): LoyaltyYayMailEmail {
        return PointsEarnedYayMailEmail::get_instance();
    }

    protected function descriptions(): array {
        return [
            'earned_message' => __( 'Points Earned Message', 'yayloyalty' ),
            'points'         => __( 'Points Earned', 'yayloyalty' ),
        ] + self::shared_descriptions( 'greeting', 'points_label', 'points_label_plural', 'balance', 'balance_points', 'balance_value', 'balance_value_text', 'order_number' );
    }

    protected function parts(): array {
        return [
            'reward_value'      => __( 'Reward Value With Label', 'yayloyalty' ),
            'next_reward'       => __( 'Next Reward Progress', 'yayloyalty' ),
            'next_reward_offer' => __( 'Next Reward Discount', 'yayloyalty' ),
            'trio_heading'      => __( 'Heading For 3 Products', 'yayloyalty' ),
            'product_trio'      => __( '3 Newest Products', 'yayloyalty' ),
            'grid_heading'      => __( 'Heading For 4 Products', 'yayloyalty' ),
            'product_grid'      => __( '4 Newest Products', 'yayloyalty' ),
        ];
    }
}
