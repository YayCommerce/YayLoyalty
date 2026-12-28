<?php
namespace YayLoyalty\Engine\Redemption\Adapters;

use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Redemption\ShownDiscount;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Utils\Kses;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode cart and checkout. Prints the points card in the totals
 * tables, rejects checkout when RedemptionService::checkout_error() says
 * so, and hands the created order to RedemptionService::commit(). The
 * chosen points never ride on the cart or checkout form: the card posts
 * them to its own endpoint (RedeemCard::on_apply()), the one write path.
 * The checkout form carries only the discount it showed, to compare.
 * No limit, eligibility rule or amount lives here — everything is the
 * service's answer.
 */
final class ClassicCheckoutAdapter {

    /** The checkout form's hidden fields with the points discount its totals showed. */
    private const FIELD_SHOWN = 'yayloyalty_shown';

    private RedemptionService $service;

    private RedeemCard $card;

    public function __construct( RedemptionService $service, RedeemCard $card ) {
        $this->service = $service;
        $this->card    = $card;
    }

    /**
     * Called once at boot; classic templates only. The card goes before the
     * order total on both pages: the hook before Shipping fires only for
     * carts that ship, so a cart of virtual products would get no card.
     */
    public function register(): void {
        add_action( 'woocommerce_cart_totals_before_order_total', [ $this, 'render_row' ] );
        add_action( 'woocommerce_review_order_before_order_total', [ $this, 'render_row' ] );
        add_action( 'woocommerce_review_order_before_submit', [ $this, 'render_shown' ] );
        add_action( 'woocommerce_after_checkout_validation', [ $this, 'validate' ], 10, 2 );
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'on_order_processed' ], 10, 3 );
        add_action( 'woocommerce_before_pay_action', [ $this, 'before_pay' ] );
        add_action( 'woocommerce_after_pay_action', [ $this, 'after_pay' ] );
    }

    /** The card as a totals row, since both hooks fire inside a `<table>`; nothing when the card renders nothing. */
    public function render_row(): void {
        $flag = 'woocommerce_cart_totals_before_order_total' === current_filter() ? 'show_redeem_cart' : 'show_redeem_checkout';

        if ( empty( DesignHelper::get_design()['visibility'][ $flag ] ) && ! $this->is_refused() ) {
            $this->card->notice_dropped_elsewhere();

            return;
        }

        $markup = $this->card->markup();

        if ( '' === $markup ) {
            return;
        }

        echo '<tr class="yayloyalty-redeem-row"><td colspan="2">' . wp_kses( $markup, Kses::storefront() ) . '</td></tr>';
    }

    /** Sits beside Place order, which every totals refresh redraws, so it goes out with the card hidden too. Public for the hook only. */
    public function render_shown(): void {
        $cart = RedemptionService::cart();

        if ( null === $cart ) {
            return;
        }

        $quote = $this->service->quote( $cart, RedemptionService::shopper_id() );
        $shown = [
            'points'   => (string) $quote->get_points(),
            'value'    => wc_format_decimal( $quote->get_value(), wc_get_price_decimals() ),
            'currency' => $quote->get_currency() ?? get_woocommerce_currency(),
        ];

        foreach ( $shown as $name => $value ) {
            echo '<input type="hidden" name="' . esc_attr( self::FIELD_SHOWN . "[$name]" ) . '" value="' . esc_attr( $value ) . '">';
        }
    }

    /** Whether checkout would refuse the session's points: the card then shows whatever its switch says, so the shopper can change them. */
    private function is_refused(): bool {
        $cart = RedemptionService::cart();

        return null !== $cart && null !== $this->service->checkout_error( $cart, RedemptionService::shopper_id() );
    }

    /**
     * Precondition: checkout submitted, totals not yet frozen. Postcondition:
     * $errors gains one translated message when service->refuse_checkout()
     * returns one, so WooCommerce aborts the submission; untouched otherwise
     * and without a cart.
     *
     * @param array $data The posted checkout fields.
     */
    public function validate( array $data, \WP_Error $errors ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the hook's first argument; the cart and the session answer.
        $cart = RedemptionService::cart();

        if ( null === $cart ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Checkout::process_checkout() checked its nonce before this hook.
        $shown   = ShownDiscount::from_request( isset( $_POST[ self::FIELD_SHOWN ] ) ? wc_clean( wp_unslash( $_POST[ self::FIELD_SHOWN ] ) ) : null );
        $refusal = $this->service->refuse_checkout( $cart, RedemptionService::shopper_id(), $shown );

        if ( null !== $refusal ) {
            self::refresh_totals();
            $errors->add( 'yayloyalty_redeem', $refusal['message'] );
        }
    }

    /**
     * Precondition: the order exists with frozen totals; payment not yet
     * taken. Postcondition: service->commit( order ) ran once; an outcome
     * RedemptionService::commit_error() names stops the checkout.
     *
     * @param array $posted The posted checkout fields.
     * @throws \Exception When the points discount could not be debited: WC_Checkout::process_checkout() catches it, shows the sentence and takes no payment.
     */
    public function on_order_processed( int $order_id, array $posted, \WC_Order $order ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the hook's first two arguments; the order is the third.
        $key = RedemptionService::commit_error( $this->service->commit( $order ) );

        if ( null !== $key ) {
            self::refresh_totals();
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WooCommerce prints the message as an escaped notice.
            throw new \Exception( RedemptionService::message_for( $key ) );
        }
    }

    /**
     * Pay on an existing order: spends its points again before the gateway. An error notice stops WC_Form_Handler::pay_action()
     * from calling one, and the page shows it with the new total. WooCommerce checks the terms box after this hook and then
     * leaves without firing after_pay()'s, so an unticked one is left to it.
     */
    public function before_pay( \WC_Order $order ): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Form_Handler::pay_action() checked its nonce before this hook.
        if ( ! empty( $_POST['terms-field'] ) && empty( $_POST['terms'] ) ) {
            return;
        }

        // An error already stops this payment, so spending now would only be returned.
        if ( WC()->session instanceof \WC_Session && wc_notice_count( 'error' ) > 0 ) {
            return;
        }

        try {
            $outcome = $this->service->pay( $order );
        } catch ( \Throwable $e ) {
            Log::error( self::class, 'Paying order #' . $order->get_id() . ': ' . $e->getMessage() );
            wc_add_notice( RedemptionService::message_for( '' ), 'error' );

            return;
        }

        $key = RedemptionService::commit_error( $outcome );

        if ( null !== $key ) {
            wc_add_notice( RedemptionService::message_for( $key ), 'error' );
        }
    }

    /** No gateway took the order on. */
    public function after_pay(): void {
        $this->service->end_pay( false );
    }

    /** Makes checkout.js redraw the order review with the notice, since the refusal changed the cart. */
    private static function refresh_totals(): void {
        if ( WC()->session instanceof \WC_Session ) {
            WC()->session->set( 'refresh_totals', true );
        }
    }
}
