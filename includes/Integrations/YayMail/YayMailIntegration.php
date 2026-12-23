<?php
namespace YayLoyalty\Integrations\YayMail;

use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Storefront\GuestOrderInvite;
use YayLoyalty\Integrations\YayMail\Designs\PointsSummary;
use YayLoyalty\Integrations\YayMail\Designs\Transactional;
use YayLoyalty\Utils\SingletonTrait;
use YayMail\Abstracts\BaseTemplate;
use YayMail\Models\ProductModel;

defined( 'ABSPATH' ) || exit;

/**
 * Lets merchants design the Points earned, Points adjusted, Confirm a guest order, Points expired and Points expiring soon emails in a licensed YayMail.
 * The expiry emails only while expiry is on, as WooCommerce only knows them then.
 * The adapter classes extend YayMail's own, so they are first named inside
 * YayMail's register hooks: autoloading them earlier, or without YayMail, is a fatal. Other editions' emails
 * register through the yayloyalty_yaymail_register_emails, yayloyalty_yaymail_register_shortcodes and yayloyalty_yaymail_register_library actions.
 */
class YayMailIntegration {

    use SingletonTrait;

    /** The first YayMail that passes the email to its subject's shortcodes. */
    private const MIN_YAYMAIL_VERSION = '4.4.7';

    protected function __construct() {
        // Before the check below, which is for our own templates: this filter fires only when YayMail renders an order table.
        add_filter( 'yaymail_order_details_layout', [ GuestOrderInvite::class, 'add_to_yaymail' ], 10, 3 );

        if ( ! self::is_yaymail_active() ) {
            return;
        }

        add_action( 'yaymail_register_emails', [ $this, 'register_emails' ] );
        add_action( 'yaymail_register_shortcodes', [ $this, 'register_shortcodes' ] );
        add_action( 'yaymail_register_template_library', [ $this, 'register_library' ] );
        add_filter( 'yaymail_validate_element_before_sending', [ $this, 'hide_empty_sale' ], 10, 3 );
    }

    /** Whether this YayMail has the template library, which older ones lack. Asks for the class: 4.4.9 fires the register hook only once the library opens, too late for an email's starting layout. */
    public static function has_library(): bool {
        return class_exists( BaseTemplate::class );
    }

    /** Whether this YayMail can show its Featured Products element: the free build keeps the element's classes but not the method that reads its products, nor its template. */
    public static function has_products_block(): bool {
        return method_exists( ProductModel::class, 'get_product_response' );
    }

    /** Whether YayMail is loaded, at least MIN_YAYMAIL_VERSION and, for a build that checks licences, licensed. */
    private static function is_yaymail_active(): bool {
        if ( ! defined( 'YAYMAIL_VERSION' ) || version_compare( YAYMAIL_VERSION, self::MIN_YAYMAIL_VERSION, '<' ) ) {
            return false;
        }

        if ( ! class_exists( 'YaymailPluginAdapter', false ) ) {
            return false;
        }

        return ! method_exists( 'YaymailPluginAdapter', 'is_licensed' ) || \YaymailPluginAdapter::is_licensed();
    }

    /** @param \YayMail\Emails\YayMailEmails $yaymail_emails */
    public function register_emails( $yaymail_emails ): void {
        $yaymail_emails->register( PointsEarnedYayMailEmail::get_instance() );
        $yaymail_emails->register( PointsAdjustedYayMailEmail::get_instance() );
        $yaymail_emails->register( GuestOrderConfirmYayMailEmail::get_instance() );

        if ( Emails::is_expiry_on() ) {
            $yaymail_emails->register( PointsExpiredYayMailEmail::get_instance() );
            $yaymail_emails->register( PointsExpiringSoonYayMailEmail::get_instance() );
        }

        /**
         * Fires inside YayMail's yaymail_register_emails, only while YayMail is active, at least 4.4.7 and licensed,
         * so a subscriber may name YayMail's classes here to register its own loyalty emails.
         *
         * @param \YayMail\Emails\YayMailEmails $yaymail_emails YayMail's email registry.
         */
        do_action( 'yayloyalty_yaymail_register_emails', $yaymail_emails );
    }

    public function register_shortcodes(): void {
        PointsEarnedShortcodes::get_instance();
        PointsAdjustedShortcodes::get_instance();
        GuestOrderConfirmShortcodes::get_instance();

        if ( Emails::is_expiry_on() ) {
            PointsExpiredShortcodes::get_instance();
            PointsExpiringSoonShortcodes::get_instance();
        }

        /**
         * Fires inside YayMail's yaymail_register_shortcodes, only while YayMail is active, at least 4.4.7 and
         * licensed, so a subscriber may name YayMail's classes here to register its loyalty emails' shortcodes.
         */
        do_action( 'yayloyalty_yaymail_register_shortcodes' );
    }

    /**
     * Drops the on-sale Featured Products of a loyalty email when block_products() has none: YayMail then fills it with full-price products.
     *
     * @param bool                 $is_shown Whether YayMail prints the element.
     * @param array<string, mixed> $element
     * @param array<string, mixed> $args     YayMail's render arguments, `template` included.
     */
    public function hide_empty_sale( $is_shown, $element, $args ): bool {
        $is_sale = 'featured_products' === ( $element['type'] ?? '' ) && 'on_sale' === ( $element['data']['product_type'] ?? '' );

        if ( ! $is_shown || ! $is_sale || ! str_starts_with( (string) $args['template']->get_name(), 'yayloyalty_' ) || ! self::has_products_block() ) {
            return (bool) $is_shown;
        }

        return [] !== LoyaltyEmailShortcodes::block_products( $element['data'] );
    }

    /** @param \YayMail\TemplateLibrary\TemplateLibraryService $library */
    public function register_library( $library ): void {
        $library->register( new Transactional() );
        $library->register( new PointsSummary() );

        /**
         * Fires inside YayMail's yaymail_register_template_library, only while YayMail is active, at least 4.4.7 and
         * licensed, so a subscriber may name YayMail's classes here to register its loyalty emails' ready designs.
         *
         * @param \YayMail\TemplateLibrary\TemplateLibraryService $library YayMail's template library.
         */
        do_action( 'yayloyalty_yaymail_register_library', $library );
    }
}
