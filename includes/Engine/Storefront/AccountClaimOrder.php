<?php
namespace YayLoyalty\Engine\Storefront;

use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\LedgerRepository;

defined( 'ABSPATH' ) || exit;

/**
 * The My Points tab's "claim an order" form and the claim link guests get (GuestOrderInvite): a signed-in shopper links a guest order placed with their account email,
 * and it earns as if it had been theirs all along (GuestOrders::settle()).
 */
final class AccountClaimOrder {

    public const NONCE_ACTION = 'yayloyalty_claim_order';

    /** The form's order number field; its presence marks the request as a claim. */
    public const FIELD = 'yayloyalty_claim_order';

    /** The claim link's query arg. It carries the order key, which only the buyer has. */
    private const LINK_ARG = 'yayloyalty_claim';

    /** User meta: the ids of the guest orders that joined the account, claimed or linked by WooCommerce. */
    public const CLAIMED_META = '_yayloyalty_claimed_orders';

    private GuestOrders $guest_orders;

    /** For the duplicate guard and the points the claim earned. */
    private LedgerRepository $ledger;

    public function __construct( GuestOrders $guest_orders, LedgerRepository $ledger ) {
        $this->guest_orders = $guest_orders;
        $this->ledger       = $ledger;
    }

    public function register(): void {
        add_action( 'template_redirect', [ $this, 'maybe_claim' ] );
    }

    /** The address that claims $order. Signed out, My Account asks to sign in or register there, then comes back to it. */
    public static function link( \WC_Order $order ): string {
        return add_query_arg( self::LINK_ARG, rawurlencode( $order->get_order_key() ), AccountMyPoints::url() );
    }

    /** The order key of the claim link being opened, or '' when the request is none. */
    public static function requested_key(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order key in the link is the proof; an email can carry no nonce.
        return sanitize_text_field( wp_unslash( $_GET[ self::LINK_ARG ] ?? '' ) );
    }

    /** On `template_redirect`: handles a posted claim or a claim link, then redirects back to the tab with a notice. */
    public function maybe_claim(): void {
        $key = self::requested_key();

        if ( '' !== $key && is_user_logged_in() && is_wc_endpoint_url( AccountMyPoints::ENDPOINT ) ) {
            self::redirect( $this->claim_by_key( get_current_user_id(), $key ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified below, once the request is known to be a claim.
        if ( ! isset( $_POST[ self::FIELD ] ) || ! is_user_logged_in() || ! is_wc_endpoint_url( AccountMyPoints::ENDPOINT ) ) {
            return;
        }

        if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), self::NONCE_ACTION ) ) {
            $result = [
                'type'    => 'error',
                'message' => __( 'This form has expired. Reload the page and try again.', 'yayloyalty' ),
            ];
        } else {
            $result = $this->claim( get_current_user_id(), sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) );
        }

        self::redirect( $result );
    }

    /** @param array{type: string, message: string} $result */
    private static function redirect( array $result ): void {
        wc_add_notice( $result['message'], $result['type'] );
        wp_safe_redirect( AccountMyPoints::url() );
        exit;
    }

    /**
     * Links the guest order $input names to $user_id when its billing email is the account's, and awards or stages it.
     * Not found, another customer's order and an email mismatch answer alike, so the form reveals no one's orders.
     *
     * @return array{type: string, message: string} A wc_add_notice() type and its message.
     */
    public function claim( int $user_id, string $input ): array {
        return $this->claim_order( $user_id, $this->find_order( $input ), __( 'We could not find a guest order with that number for your email address.', 'yayloyalty' ) );
    }

    /**
     * claim() for the order a claim link's key names.
     *
     * @return array{type: string, message: string}
     */
    public function claim_by_key( int $user_id, string $key ): array {
        $order = wc_get_order( wc_get_order_id_by_order_key( $key ) );

        return $this->claim_order( $user_id, $order instanceof \WC_Order ? $order : null, __( 'This link is for an order placed with another email address. Sign in with that address to get its points.', 'yayloyalty' ) );
    }

    /**
     * @param string $not_yours The one answer for no order, another customer's order and another email's.
     * @return array{type: string, message: string}
     */
    private function claim_order( int $user_id, ?\WC_Order $order, string $not_yours ): array {
        $user = get_userdata( $user_id );

        if ( ! $user || ! ProgramGate::storefront_enabled() || ! Launcher::viewer_can_earn( $user_id ) ) {
            return self::error( __( 'Your account cannot earn points right now.', 'yayloyalty' ) );
        }

        if ( null === $order || ( $order->get_customer_id() > 0 && $order->get_customer_id() !== $user_id ) || 0 !== strcasecmp( trim( (string) $order->get_billing_email() ), trim( (string) $user->user_email ) ) ) {
            return self::error( $not_yours );
        }

        $is_own     = $order->get_customer_id() === $user_id;
        $has_earned = [] !== $this->ledger->earn_rows_for_order( (int) $order->get_id() );
        // Joined the account while earning was paused, as when WooCommerce linked it then: this claim pays it.
        $is_unpaid = $is_own && ! $has_earned && OrderStatus::AWARD === $order->get_status() && in_array( (int) $order->get_id(), self::claimed( $user_id ), true );

        if ( ( $is_own || $has_earned ) && ! $is_unpaid ) {
            return self::error( __( 'This order is already in your account.', 'yayloyalty' ) );
        }

        if ( in_array( $order->get_status(), GuestOrders::UNCLAIMABLE, true ) ) {
            return self::error( __( 'This order cannot earn points.', 'yayloyalty' ) );
        }

        if ( GuestOrders::is_too_old( $order ) ) {
            return self::error( __( 'This order is too old to earn points.', 'yayloyalty' ) );
        }

        if ( ! $is_own ) {
            $order->set_customer_id( $user_id );
            $order->save();
            $order->add_order_note( __( 'Claimed by the customer from My Account → My Points.', 'yayloyalty' ) );
        }

        $this->guest_orders->settle( $order );

        $order_id = (int) $order->get_id();
        $number   = $order->get_order_number();

        if ( OrderStatus::AWARD !== $order->get_status() ) {
            // A fresh read: staging wrote the figure through its own instance.
            $staged = wc_get_order( $order_id );
            $staged = $staged instanceof \WC_Order ? PendingPoints::unreleased( $staged ) : 0;

            if ( $staged > 0 ) {
                /* translators: 1: order number, 2: points in the store's format, as "180 Points" */
                return self::success( sprintf( __( 'Order #%1$s is now in your account. %2$s will be added when it is completed.', 'yayloyalty' ), $number, SettingsHelper::points_text( $staged ) ) );
            }

            /* translators: %s: order number */
            return self::success( sprintf( __( 'Order #%s is now in your account. Its points arrive when it is completed.', 'yayloyalty' ), $number ) );
        }

        $earned = (int) ( $this->ledger->points_by_orders( [ $order_id ] )[ $order_id ]['net'] ?? 0 );

        if ( $earned < 1 ) {
            /* translators: %s: order number */
            return self::success( sprintf( __( 'Order #%s is now in your account. It did not earn any points.', 'yayloyalty' ), $number ) );
        }

        /* translators: 1: order number, 2: points in the store's format, as "1.250 Points" */
        return self::success( sprintf( __( 'Order #%1$s is now in your account. You earned %2$s.', 'yayloyalty' ), $number, SettingsHelper::points_text( $earned ) ) );
    }

    /**
     * The ids of the guest orders that joined the account.
     *
     * @return int[]
     */
    public static function claimed( int $user_id ): array {
        // No meta reads as '', which (array) turns into [ '' ]: drop it.
        return array_values( array_filter( array_map( 'intval', (array) get_user_meta( $user_id, self::CLAIMED_META, true ) ) ) );
    }

    /** Adds an order to claimed(), once. */
    public static function remember( int $user_id, int $order_id ): void {
        update_user_meta( $user_id, self::CLAIMED_META, array_values( array_unique( array_merge( self::claimed( $user_id ), [ $order_id ] ) ) ) );
    }

    /** The order the shopper typed, as an order number: WooCommerce's order tracking filter maps it, so sequential-number plugins work. */
    private function find_order( string $input ): ?\WC_Order {
        $number = ltrim( trim( $input ), '#' );

        if ( '' === $number ) {
            return null;
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
        $order = wc_get_order( absint( apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number ) ) );

        // A refund is not a WC_Order, so this also turns away a refund's id.
        return $order instanceof \WC_Order ? $order : null;
    }

    /** @return array{type: string, message: string} */
    private static function error( string $message ): array {
        return [
            'type'    => 'error',
            'message' => $message,
        ];
    }

    /** @return array{type: string, message: string} */
    private static function success( string $message ): array {
        return [
            'type'    => 'success',
            'message' => $message,
        ];
    }
}
