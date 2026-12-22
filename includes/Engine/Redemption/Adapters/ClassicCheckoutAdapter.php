<?php
namespace YayLoyalty\Engine\Redemption\Adapters;

use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Utils\Kses;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode cart and checkout. Prints the points card in the totals
 * tables, rejects checkout when RedemptionService::checkout_error() says
 * so, and hands the created order to RedemptionService::commit(). The
 * chosen points never ride on the cart or checkout form: the card posts
 * them to its own endpoint (RedeemCard::on_apply()), the one write path.
 * No limit, eligibility rule or amount lives here — everything is the
 * service's answer.
 */
final class ClassicCheckoutAdapter {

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
        add_action( 'woocommerce_after_checkout_validation', [ $this, 'validate' ], 10, 2 );
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'on_order_processed' ], 10, 3 );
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

    /** Whether checkout would refuse the session's points: the card then shows whatever its switch says, so the shopper can change them. */
    private function is_refused(): bool {
        $cart = RedemptionService::cart();

        return null !== $cart && null !== $this->service->checkout_error( $cart, RedemptionService::shopper_id() );
    }

    /**
     * Precondition: checkout submitted, totals not yet frozen. Postcondition:
     * $errors gains one translated message when service->refuse_checkout()
     * returns a key, so WooCommerce aborts the submission; untouched otherwise
     * and without a cart.
     *
     * @param array $data The posted checkout fields.
     */
    public function validate( array $data, \WP_Error $errors ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the hook's first argument; the cart and the session answer.
        $cart = RedemptionService::cart();

        if ( null === $cart ) {
            return;
        }

        $key = $this->service->refuse_checkout( $cart, RedemptionService::shopper_id() );

        if ( null !== $key ) {
            self::refresh_totals();
            $errors->add( 'yayloyalty_redeem', RedemptionService::message_for( $key ) );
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

    /** Makes checkout.js redraw the order review with the notice, since the refusal changed the cart. */
    private static function refresh_totals(): void {
        if ( WC()->session instanceof \WC_Session ) {
            WC()->session->set( 'refresh_totals', true );
        }
    }
}
