<?php
namespace YayLoyalty\Engine\Storefront;

use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * The My Points tab's "claim an order" form and the claim link guests get (GuestOrderInvite): a signed-in shopper links a guest order placed with their account email,
 * and it earns as if it had been theirs all along (GuestOrders::settle()). The form adds nothing until the shopper proves the email is theirs (GuestOrderClaimRequest).
 */
final class AccountClaimOrder {

    public const NONCE_ACTION = 'yayloyalty_claim_order';

    /** The form's order number field; its presence marks the request as a claim. */
    public const FIELD = 'yayloyalty_claim_order';

    /** The claim link's query arg. It carries the order key, which only the buyer has. */
    private const LINK_ARG = 'yayloyalty_claim';

    /** The confirmation link's query args: its one-time key, and the order it is for. */
    private const CONFIRM_ARG = 'yayloyalty_confirm';

    private const CONFIRM_ORDER_ARG = 'yayloyalty_order';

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

    /** The address that confirms a claim of $order, for the buyer's email (GuestOrderClaimRequest::issue_link()). */
    public static function confirm_link( \WC_Order $order, string $key ): string {
        return add_query_arg(
            [
                self::CONFIRM_ARG       => $key,
                self::CONFIRM_ORDER_ARG => $order->get_id(),
            ],
            AccountMyPoints::url()
        );
    }

    /** Whether the request opens a claim or confirmation link. */
    public static function is_link_request(): bool {
        return '' !== self::query_arg( self::LINK_ARG ) || '' !== self::query_arg( self::CONFIRM_ARG );
    }

    private static function query_arg( string $name ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the key in the link is the proof; an email can carry no nonce.
        return sanitize_text_field( wp_unslash( $_GET[ $name ] ?? '' ) );
    }

    /** On `template_redirect`: handles a posted claim, a claim link or a confirmation link, then redirects back to the tab with a notice. */
    public function maybe_claim(): void {
        if ( self::is_link_request() && is_user_logged_in() && is_wc_endpoint_url( AccountMyPoints::ENDPOINT ) ) {
            $key = self::query_arg( self::LINK_ARG );

            self::redirect(
                '' !== $key
                    ? $this->claim_by_key( get_current_user_id(), $key )
                    : $this->confirm( get_current_user_id(), absint( self::query_arg( self::CONFIRM_ORDER_ARG ) ), self::query_arg( self::CONFIRM_ARG ) )
            );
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
     * Claims the order $input names at once when it is already the account's or WooCommerce confirmed the account's email.
     * Otherwise emails the order's billing address a link that does, and answers the same for every number, so the form reveals no one's orders.
     *
     * @return array{type: string, message: string} A wc_add_notice() type and its message.
     */
    public function claim( int $user_id, string $input ): array {
        $user   = get_userdata( $user_id );
        $order  = $this->find_order( $input );
        $is_own = null !== $order && $order->get_customer_id() === $user_id;

        if ( ! $user || ! self::can_earn( $user_id ) || $is_own || GuestOrderClaimRequest::is_email_confirmed( $user ) ) {
            return $this->claim_order( $user_id, $order, __( 'We could not find a guest order with that number for your email address.', 'yayloyalty' ) );
        }

        if ( null !== $order && GuestOrderClaimRequest::matches( $order, $user ) && '' === $this->refusal( $order, $user_id ) ) {
            self::request_confirmation( $order, $user_id );
        }

        return [
            'type'    => 'notice',
            'message' => __( 'Check your email. If the order matches your account, the link we sent will add it and its points.', 'yayloyalty' ),
        ];
    }

    /** Emails the order's buyer a confirmation link, within the limits. A failure is logged, not shown: an error page would say the number is right. */
    private static function request_confirmation( \WC_Order $order, int $user_id ): void {
        try {
            // Dropped by the queue, the email never goes: the request is taken back, as after a failed send.
            if ( GuestOrderClaimRequest::open( $order, $user_id ) && ! Emails::relay_claim_request( $order ) ) {
                GuestOrderClaimRequest::cancel( $order );
            }
        } catch ( \Throwable $e ) {
            Log::error( 'AccountClaimOrder', sprintf( 'claim request for order %d failed: %s', $order->get_id(), $e->getMessage() ) );
        }
    }

    /**
     * Claims the order of a confirmation link, for the account that asked for it.
     *
     * @return array{type: string, message: string}
     */
    public function confirm( int $user_id, int $order_id, string $key ): array {
        $user    = get_userdata( $user_id );
        $order   = wc_get_order( $order_id );
        $invalid = __( 'This link is no longer valid. Claim the order again to get a new one.', 'yayloyalty' );

        if ( ! $user || ! $order instanceof \WC_Order ) {
            return self::error( $invalid );
        }

        try {
            $request = GuestOrderClaimRequest::take( $order, $user, $key );
        } catch ( \Throwable $e ) {
            Log::error( 'AccountClaimOrder', sprintf( 'confirmation of order %d failed: %s', $order->get_id(), $e->getMessage() ) );
            $request = null;
        }

        if ( null === $request ) {
            return self::error( $invalid );
        }

        $result = $this->claim_order( $user_id, $order, $invalid );

        if ( 'success' !== $result['type'] ) {
            GuestOrderClaimRequest::restore( $order, $request );
        }

        return $result;
    }

    /**
     * Claims the order a claim link's key names.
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

        if ( ! $user || ! self::can_earn( $user_id ) ) {
            return self::error( __( 'Your account cannot earn points right now.', 'yayloyalty' ) );
        }

        if ( null === $order || ( $order->get_customer_id() > 0 && $order->get_customer_id() !== $user_id ) || ! GuestOrderClaimRequest::has_same_email( $order, $user ) ) {
            return self::error( $not_yours );
        }

        $refusal = $this->refusal( $order, $user_id );

        if ( '' !== $refusal ) {
            return self::error( $refusal );
        }

        if ( $order->get_customer_id() !== $user_id ) {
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

    private static function can_earn( int $user_id ): bool {
        return ProgramGate::storefront_enabled() && Launcher::viewer_can_earn( $user_id );
    }

    /** Why the order can't be claimed, for its owner's eyes only, or ''. */
    private function refusal( \WC_Order $order, int $user_id ): string {
        $is_own     = $order->get_customer_id() === $user_id;
        $has_earned = [] !== $this->ledger->earn_rows_for_order( (int) $order->get_id() );
        // Joined the account while earning was paused, as when WooCommerce linked it then: this claim pays it.
        $is_unpaid = $is_own && ! $has_earned && OrderStatus::AWARD === $order->get_status() && in_array( (int) $order->get_id(), self::claimed( $user_id ), true );

        if ( ( $is_own || $has_earned ) && ! $is_unpaid ) {
            return __( 'This order is already in your account.', 'yayloyalty' );
        }

        if ( in_array( $order->get_status(), GuestOrders::UNCLAIMABLE, true ) ) {
            return __( 'This order cannot earn points.', 'yayloyalty' );
        }

        return GuestOrders::is_too_old( $order ) ? __( 'This order is too old to earn points.', 'yayloyalty' ) : '';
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
