<?php
namespace YayLoyalty\Integrations\YayMail;

use YayLoyalty\Engine\Emails\LoyaltyEmail;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Integrations\YayMail\Designs\Transactional;
use YayMail\Utils\SingletonTrait;

defined( 'ABSPATH' ) || exit;

/**
 * The Points earned email in YayMail.
 *
 * @method static PointsEarnedYayMailEmail get_instance()
 */
class PointsEarnedYayMailEmail extends LoyaltyYayMailEmail {

    use SingletonTrait;

    protected function email_id(): string {
        return PointsEarnedEmail::ID;
    }

    public function get_default_elements() {
        return YayMailIntegration::has_library() ? ( new Transactional() )->default_elements() : parent::get_default_elements();
    }

    /**
     * Its sentences come from LoyaltyEmail, as the `yayloyalty-points-earned.php` templates' do, and from
     * PointsEarnedEmail's template values. Unlike the templates, it prints the greeting even when the
     * customer's name is ''.
     */
    protected function default_body(): string {
        $greeting = LoyaltyEmail::greeting_text( LoyaltyEmailShortcodes::tag( 'customer_name' ) );
        $balance  = LoyaltyEmail::balance_sentence( LoyaltyEmailShortcodes::tag( 'balance_points' ) );

        return '<p>' . $greeting . '</p><p>' . LoyaltyEmailShortcodes::tag( 'earned_message' ) . '</p><p>' . $balance . '</p><p>' . LoyaltyEmailShortcodes::tag( 'balance_value_text' ) . '</p>';
    }
}
