<?php
/**
 * Test sites only. A payment gateway that does what the `yayloyalty_e2e_gateway` option says: `decline` marks the order
 * Failed, `approve` pays it, `leave` sends the shopper to the shop with the order still Pending, as someone who gives up
 * on an off-site payment page. While the option is set it is the store's only gateway; without it, it is not offered.
 * Every charge is appended to the `yayloyalty_e2e_charges` option as the order total it asked for.
 */
add_filter(
    'woocommerce_payment_gateways',
    static function ( array $gateways ): array {
        if ( ! class_exists( 'YayLoyalty_E2E_Gateway' ) ) {
            // phpcs:ignore Generic.Classes.OpeningBraceSameLine.ContentAfterBrace -- declared here because WC_Payment_Gateway loads late.
            class YayLoyalty_E2E_Gateway extends WC_Payment_Gateway {

                public function __construct() {
                    $this->id      = 'yayloyalty_e2e';
                    $this->title   = 'E2E card';
                    $this->enabled = get_option( 'yayloyalty_e2e_gateway' ) ? 'yes' : 'no';
                }

                public function process_payment( $order_id ) {
                    $order = wc_get_order( $order_id );
                    update_option( 'yayloyalty_e2e_charges', array_merge( (array) get_option( 'yayloyalty_e2e_charges', [] ), [ $order->get_total() ] ) );

                    if ( 'approve' === get_option( 'yayloyalty_e2e_gateway' ) ) {
                        $order->payment_complete();
                        WC()->cart->empty_cart();

                        return [
                            'result'   => 'success',
                            'redirect' => $this->get_return_url( $order ),
                        ];
                    }

                    if ( 'leave' === get_option( 'yayloyalty_e2e_gateway' ) ) {
                        return [
                            'result'   => 'success',
                            'redirect' => add_query_arg( 'left_payment', 1, wc_get_page_permalink( 'shop' ) ),
                        ];
                    }

                    $order->update_status( 'failed' );
                    wc_add_notice( 'Your card was declined.', 'error' );

                    return [ 'result' => 'failure' ];
                }
            }
        }

        return array_merge( $gateways, [ 'YayLoyalty_E2E_Gateway' ] );
    }
);

add_filter(
    'woocommerce_available_payment_gateways',
    static function ( array $gateways ): array {
        return isset( $gateways['yayloyalty_e2e'] ) ? [ 'yayloyalty_e2e' => $gateways['yayloyalty_e2e'] ] : $gateways;
    }
);

// The Checkout block only offers a gateway that registers itself in the browser too.
add_action(
    'woocommerce_blocks_payment_method_type_registration',
    static function ( $registry ): void {
        $registry->register(
            new class() extends Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {

                protected $name = 'yayloyalty_e2e';

                public function initialize() {}

                public function is_active() {
                    return (bool) get_option( 'yayloyalty_e2e_gateway' );
                }

                public function get_payment_method_script_handles() {
                    wp_register_script( 'yayloyalty-e2e-gateway', '', [ 'wc-blocks-registry', 'wp-element' ], '1', true );
                    wp_add_inline_script(
                        'yayloyalty-e2e-gateway',
                        "wc.wcBlocksRegistry.registerPaymentMethod( { name: 'yayloyalty_e2e', label: 'E2E card', ariaLabel: 'E2E card', content: wp.element.createElement( 'span' ), edit: wp.element.createElement( 'span' ), canMakePayment: () => true, supports: { features: [ 'products' ] } } );"
                    );

                    return [ 'yayloyalty-e2e-gateway' ];
                }
            }
        );
    }
);
