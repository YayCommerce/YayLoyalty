<?php
namespace YayLoyalty\Integrations\YayMail;

use YayLoyalty\Engine\Emails\GuestOrderConfirmEmail;
use YayMail\Utils\SingletonTrait;

defined( 'ABSPATH' ) || exit;

/**
 * The Confirm a guest order email's YayMail shortcodes, from GuestOrderConfirmEmail's template values.
 *
 * @method static GuestOrderConfirmShortcodes get_instance()
 */
class GuestOrderConfirmShortcodes extends LoyaltyEmailShortcodes {

    use SingletonTrait;

    protected const VALUE_KEYS = [
        'confirm_message' => 'message_text',
    ];

    public $available_email_ids = [ GuestOrderConfirmEmail::ID ];

    protected function yaymail_email(): LoyaltyYayMailEmail {
        return GuestOrderConfirmYayMailEmail::get_instance();
    }

    protected function descriptions(): array {
        return [ 'confirm_message' => __( 'Confirm Message', 'yayloyalty' ) ] + self::shared_descriptions( 'order_number' );
    }
}
