<?php
namespace YayLoyalty\Pro\Integrations\YayMail;

use YayLoyalty\Pro\Integrations\YayMail\Designs\LavenderCard;
use YayLoyalty\Pro\Integrations\YayMail\Designs\PrintedCard;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Pro loyalty emails with a licensed YayMail, through Lite's yayloyalty_yaymail_register_* actions.
 * The adapters extend YayMail's classes, so they are first named here, inside YayMail's hooks: autoloading them
 * earlier, or without YayMail, is a fatal.
 */
final class ProYayMail {

    /** @param \YayMail\Emails\YayMailEmails $yaymail_emails */
    public static function register_emails( $yaymail_emails ): void {
        $yaymail_emails->register( RewardClaimedYayMailEmail::get_instance() );
        $yaymail_emails->register( BirthdayPointsYayMailEmail::get_instance() );
    }

    public static function register_shortcodes(): void {
        RewardClaimedShortcodes::get_instance();
        BirthdayPointsShortcodes::get_instance();
    }

    /** @param \YayMail\TemplateLibrary\TemplateLibraryService $library */
    public static function register_library( $library ): void {
        $library->register( new PrintedCard() );
        $library->register( new LavenderCard() );
    }
}
