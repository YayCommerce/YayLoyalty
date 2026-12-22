<?php
namespace YayLoyalty\Integrations\YayMail;

use YayLoyalty\Engine\Emails\GuestOrderConfirmEmail;
use YayMail\Utils\SingletonTrait;

defined( 'ABSPATH' ) || exit;

/**
 * The Confirm a guest order email in YayMail.
 *
 * @method static GuestOrderConfirmYayMailEmail get_instance()
 */
class GuestOrderConfirmYayMailEmail extends LoyaltyYayMailEmail {

    use SingletonTrait;

    protected function email_id(): string {
        return GuestOrderConfirmEmail::ID;
    }

    /** The `yayloyalty-guest-order-confirm.php` templates' message. */
    protected function default_body(): string {
        return '<p>' . LoyaltyEmailShortcodes::tag( 'confirm_message' ) . '</p>';
    }
}
