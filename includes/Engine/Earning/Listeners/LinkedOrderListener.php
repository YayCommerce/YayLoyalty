<?php
namespace YayLoyalty\Engine\Earning\Listeners;

use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Emails\Emails;

defined( 'ABSPATH' ) || exit;

/** Settles the guest orders WooCommerce or the store's staff add to an account, which changes their customer and no status. */
final class LinkedOrderListener {

    /** The `source` WooCommerce gives an account made in the order confirmation page's "Create an account" block. */
    private const CREATE_ACCOUNT_BLOCK = 'delayed-account-creation';

    private GuestOrders $guest_orders;

    /** The customer that block made in this request, until its order is saved to them. */
    private int $new_customer = 0;

    /** The guest order staff are saving on its edit screen, until its new customer is saved. */
    private int $edited_guest_order = 0;

    public function __construct( GuestOrders $guest_orders ) {
        $this->guest_orders = $guest_orders;
    }

    public function register(): void {
        // Once per order: the customer verified their email, or staff ran "Link previous orders".
        add_action( 'woocommerce_update_new_customer_past_order', [ $this, 'on_past_order_linked' ] );
        add_action( 'woocommerce_created_customer', [ $this, 'on_customer_created' ], 10, 2 );
        // Around WooCommerce's own save of the order's fields, at 40.
        add_action( 'woocommerce_process_shop_order_meta', [ $this, 'before_staff_save' ], 1 );
        add_action( 'woocommerce_process_shop_order_meta', [ $this, 'after_staff_save' ], 45 );
    }

    /**
     * Sends no Points earned email: one account can bring in years of orders, each with its own.
     *
     * @param int|string $order_id
     */
    public function on_past_order_linked( $order_id ): void {
        $order = wc_get_order( $order_id );

        if ( $order instanceof \WC_Order ) {
            Emails::without_earned_emails( fn() => $this->settle( $order ) );
        }
    }

    /**
     * The "Create an account" block gives its order to the new customer with a plain save, right after this.
     *
     * @param int|string           $customer_id
     * @param array<string, mixed> $customer_data
     */
    public function on_customer_created( $customer_id, $customer_data = [] ): void {
        if ( self::CREATE_ACCOUNT_BLOCK !== ( $customer_data['source'] ?? '' ) ) {
            return;
        }

        $this->new_customer = (int) $customer_id;
        add_action( 'woocommerce_after_order_object_save', [ $this, 'on_order_saved' ] );
    }

    /** @param \WC_Abstract_Order $order */
    public function on_order_saved( $order ): void {
        if ( ! $order instanceof \WC_Order || $order->get_customer_id() !== $this->new_customer ) {
            return;
        }

        remove_action( 'woocommerce_after_order_object_save', [ $this, 'on_order_saved' ] );
        $this->settle( $order );
    }

    /** @param int|string $order_id */
    public function before_staff_save( $order_id ): void {
        $order = wc_get_order( $order_id );

        // An order staff are creating is no guest's: it gets its customer in its first save.
        $is_guest_order           = $order instanceof \WC_Order && $order->get_customer_id() < 1 && 'auto-draft' !== $order->get_status();
        $this->edited_guest_order = $is_guest_order ? (int) $order->get_id() : 0;
    }

    /** @param int|string $order_id */
    public function after_staff_save( $order_id ): void {
        $order = (int) $order_id === $this->edited_guest_order ? wc_get_order( $order_id ) : null;

        $this->edited_guest_order = 0;

        // settle() ignores an order that is still a guest's.
        if ( $order instanceof \WC_Order ) {
            $this->settle( $order );
        }
    }

    private function settle( \WC_Order $order ): void {
        ListenerGuard::for_order( 'LinkedOrderListener', 'settle', (int) $order->get_id(), fn() => $this->guest_orders->settle( $order ) );
    }
}
