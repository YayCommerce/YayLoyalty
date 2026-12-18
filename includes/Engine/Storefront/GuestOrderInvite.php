<?php
namespace YayLoyalty\Engine\Storefront;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Utils\Kses;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * "Sign in or create an account with this email to earn 180 points for this order": shown to a guest on the
 * order-received page and in the processing and completed emails, with a link that claims the order (AccountClaimOrder).
 * The line is the same whether or not the email has an account, so it never tells which emails do.
 */
final class GuestOrderInvite {

    /** The customer emails that carry the line. */
    private const EMAILS = [ 'customer_processing_order', 'customer_completed_order' ];

    /** @var array<string, true> Emails being built that already carry the line: a YayMail design can reach it twice. */
    private static array $in_email = [];

    public static function register(): void {
        add_action( 'woocommerce_thankyou', [ self::class, 'render_on_order_page' ], 20 );
        add_action( 'woocommerce_email_after_order_table', [ self::class, 'render_in_email' ], 20, 4 );
        add_action( 'woocommerce_email_sent', [ self::class, 'on_email_sent' ] );
    }

    /** @param int|string $order_id */
    public static function render_on_order_page( $order_id ): void {
        $order = is_user_logged_in() ? null : wc_get_order( (int) $order_id );

        if ( ! $order instanceof \WC_Order || ! DesignHelper::surface_enabled( DesignHelper::get_design(), 'show_thankyou_message' ) ) {
            return;
        }

        $points = self::points( $order );

        if ( $points < 1 ) {
            return;
        }

        $yayloyalty_invite = [
            'line' => self::line( $points ),
            'url'  => AccountClaimOrder::link( $order ),
        ];

        echo wp_kses(
            (string) OutputCapture::capture(
                static function () use ( $yayloyalty_invite ): void {
                    include __DIR__ . '/templates/guest-order-invite.php';
                },
                'GuestOrderInvite'
            ),
            Kses::storefront()
        );
    }

    /**
     * On `woocommerce_email_after_order_table`.
     *
     * @param mixed $order
     * @param mixed $sent_to_admin
     * @param mixed $plain_text
     * @param mixed $email
     */
    public static function render_in_email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
        if ( $sent_to_admin ) {
            return;
        }

        // Plain text is not HTML: plain_text() strips tags itself.
        echo $plain_text ? self::email_plain( $order, $email ) : wp_kses_post( self::email_html( $order, $email ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * On `yaymail_order_details_layout`: a YayMail design prints its own order table and fires none of WooCommerce's
     * order table hooks unless the merchant adds them, so the line follows the table here.
     *
     * @param mixed $layout  The element's HTML.
     * @param mixed $element The element's settings.
     * @param mixed $args    YayMail's render args.
     * @return mixed
     */
    public static function add_to_yaymail( $layout, $element = [], $args = [] ) {
        $data = is_array( $args ) ? (array) ( $args['render_data'] ?? [] ) : [];

        return is_string( $layout ) ? $layout . self::email_html( $data['order'] ?? null, $data['email'] ?? null ) : $layout;
    }

    /** The email is out, so the next one may carry the line again. */
    public static function on_email_sent(): void {
        self::$in_email = [];
    }

    /**
     * @param mixed $order
     * @param mixed $email
     */
    private static function email_html( $order, $email ): string {
        $points = self::email_points( $order, $email, 'html' );

        if ( $points < 1 ) {
            return '';
        }

        $color = (string) get_option( 'woocommerce_email_base_color', '#720eec' );

        return sprintf(
            '<div style="margin:16px 0 24px;padding:16px;border:1px solid #e4e4e7;"><p style="margin:0 0 12px;">%1$s</p><a href="%2$s" style="display:inline-block;padding:10px 18px;background-color:%3$s;color:%4$s;text-decoration:none;font-weight:bold;">%5$s</a></div>',
            esc_html( self::line( $points ) ),
            esc_url( AccountClaimOrder::link( $order ) ),
            esc_attr( $color ),
            esc_attr( wc_light_or_dark( $color, '#202020', '#ffffff' ) ),
            esc_html( self::button() )
        );
    }

    /**
     * @param mixed $order
     * @param mixed $email
     */
    private static function email_plain( $order, $email ): string {
        $points = self::email_points( $order, $email, 'plain' );

        return $points < 1 ? '' : "\n" . wp_strip_all_tags( self::line( $points ) ) . "\n" . esc_url_raw( AccountClaimOrder::link( $order ) ) . "\n\n";
    }

    /**
     * The points to promise in this email, once per email and format; 0 when it doesn't carry the line.
     *
     * @param mixed $order
     * @param mixed $email
     */
    private static function email_points( $order, $email, string $format ): int {
        if ( ! $order instanceof \WC_Order || ! $email instanceof \WC_Email || ! in_array( $email->id, self::EMAILS, true ) ) {
            return 0;
        }

        $key = $email->id . ':' . $order->get_id() . ':' . $format;

        if ( isset( self::$in_email[ $key ] ) ) {
            return 0;
        }

        $points = self::points( $order );

        if ( $points > 0 ) {
            self::$in_email[ $key ] = true;
        }

        return $points;
    }

    /**
     * What claiming the order would pay; 0 when the order shows no line. A partly refunded order shows none:
     * the claim takes the refund's share back, so the figure would promise too much.
     */
    private static function points( \WC_Order $order ): int {
        try {
            if ( $order->get_customer_id() > 0 || in_array( $order->get_status(), GuestOrders::UNCLAIMABLE, true ) || (float) $order->get_total_refunded() > 0 ) {
                return 0;
            }

            // The link lands on My Points, so a store that hides the tab or has no My account page has nowhere to claim.
            if ( ! ProgramGate::storefront_enabled() || 'publish' !== get_post_status( wc_get_page_id( 'myaccount' ) ) || ! DesignHelper::surface_enabled( DesignHelper::get_design(), 'show_my_points' ) ) {
                return 0;
            }

            return GuestOrders::is_too_old( $order ) ? 0 : EarningService::build()->estimate_for_guest( $order );
        } catch ( \Throwable $e ) {
            // A broken line must never take the order page or the email down with it.
            Log::warning( 'GuestOrderInvite', 'order #' . $order->get_id() . ': ' . $e->getMessage() );

            return 0;
        }
    }

    private static function line( int $points ): string {
        $line = 'yes' === get_option( 'woocommerce_enable_myaccount_registration' )
            /* translators: %s: points in the store's format, as "180 points" */
            ? __( 'Sign in or create an account with this email to earn %s for this order.', 'yayloyalty' )
            /* translators: %s: points in the store's format, as "180 points" */
            : __( 'Sign in to your account with this email to earn %s for this order.', 'yayloyalty' );

        return sprintf( $line, SettingsHelper::points_text( $points ) );
    }

    public static function button(): string {
        /* translators: %s: the store's plural points label, as "points" */
        return sprintf( __( 'Get my %s', 'yayloyalty' ), SettingsHelper::points_label_plural() );
    }
}
