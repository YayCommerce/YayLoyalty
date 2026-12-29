<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Redemption;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\RedemptionRepository;
use YayLoyalty\Repositories\RewardRepository;
use YayLoyalty\Utils\Table;

require_once __DIR__ . '/FreeRewardTestCase.php';
require_once __DIR__ . '/ScriptedGateway.php';

/** Orders paid for with points, and what the ledger and the balance hold after each attempt. */
abstract class DeclinedPaymentTestCase extends FreeRewardTestCase {

    public function tear_down() {
        parent::tear_down();
        // Without the scripted gateway: its filter is gone, the built list is not.
        WC()->payment_gateways()->init();
    }

    /** Puts the scripted gateway on the store, for tests that go through a checkout. */
    protected function use_gateway( string $answer ): void {
        ScriptedGateway::$answer   = $answer;
        ScriptedGateway::$attempts = [];
        ScriptedGateway::$balance  = fn(): int => $this->balance();
        add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
        add_filter( 'woocommerce_payment_gateways', static fn( array $gateways ): array => array_merge( $gateways, [ ScriptedGateway::class ] ) );
        WC()->payment_gateways()->init();
    }

    /** A Store API payment: places the cart's order, or pays for $order. $shown is the discount the page says it showed. */
    protected function pay_through_the_block( ?\WC_Order $order = null, ?array $shown = null ): \WP_REST_Response {
        $address = [
            'first_name' => 'A',
            'last_name'  => 'B',
            'address_1'  => '1 Main',
            'city'       => 'Austin',
            'state'      => 'TX',
            'postcode'   => '73301',
            'country'    => 'US',
            'email'      => 'p26@example.test',
            'phone'      => '5551234',
        ];
        $request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' . ( null === $order ? '' : '/' . $order->get_id() ) );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body(
            (string) wp_json_encode(
                array_filter(
                    [
                        'billing_address'  => $address,
                        'shipping_address' => $address,
                        'payment_method'   => 'yayloyalty_scripted',
                        'key'              => null === $order ? null : $order->get_order_key(),
                        'billing_email'    => null === $order ? null : $order->get_billing_email(),
                        'extensions'       => null === $shown ? null : [ 'yayloyalty' => array_combine( array_map( static fn( $key ) => 'shown_' . $key, array_keys( $shown ) ), $shown ) ],
                    ]
                )
            )
        );
        wc_clear_notices();
        // Each request is its own process on a site; here the checkout route would keep the last request's order.
        $GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh server registers fresh routes.

        return rest_get_server()->dispatch( $request );
    }

    /** @param array<string, string> $fields Over the form a shopper submits on $order's Pay page. */
    protected function submit_pay_form( \WC_Order $order, array $fields = [] ): void {
        global $wp;

        $_GET['key'] = $order->get_order_key();
        $_POST       = array_merge(
            [
                'woocommerce_pay' => '1',
                'payment_method'  => 'yayloyalty_scripted',
            ],
            $fields
        );
        $_REQUEST    = [ 'woocommerce-pay-nonce' => wp_create_nonce( 'woocommerce-pay' ) ];

        $wp->query_vars['order-pay'] = $order->get_id();
        \WC_Form_Handler::pay_action();
        ob_end_clean();
        unset( $wp->query_vars['order-pay'] );
    }

    /** The one order the shopper has, read fresh. */
    protected function last_order(): \WC_Order {
        return wc_get_orders(
            [
                'customer_id' => $this->user_id,
                'limit'       => 1,
                'orderby'     => 'ID',
                'order'       => 'DESC',
                'status'      => 'any',
            ]
        )[0];
    }

    protected function service(): RedemptionService {
        return RedemptionService::build( $this->intent );
    }

    /** The built-in points discount, spending a typed amount at 100 points per 1.00, or as $config says. */
    protected function flexible( array $config = [] ): Reward {
        $rewards = new RewardRepository();
        $reward  = $rewards->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
        $config  = array_merge(
            $reward->get_config(),
            [
                'redemption_mode'          => Reward::REDEMPTION_MODE_FREE_INPUT,
                'points_per_currency_unit' => 100,
                'min_points'               => 100,
                'increment'                => 1,
            ],
            $config
        );
        $rewards->update(
            (int) $reward->get_id(),
            [
                'config' => wp_json_encode( $config ),
                'status' => Status::ACTIVE,
            ],
            [ '%s', '%s' ]
        );

        return $rewards->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
    }

    /** A 5.00 off coupon reward costing 100 points. */
    protected function five_off(): Reward {
        return $this->reward( RewardType::FIXED_COUPON, [ 'amount' => 5 ] );
    }

    /**
     * A pending order of one 50.00 product with a coupon line per code, as checkout leaves it.
     *
     * @param array<string, float> $discounts Coupon code => its discount.
     */
    protected function discounted_order( array $discounts ): \WC_Order {
        $product = $this->product( 50 );
        $order   = wc_create_order( [ 'customer_id' => $this->user_id ] );
        $line    = new \WC_Order_Item_Product();
        $line->set_product( $product );
        $line->set_quantity( 1 );
        $line->set_subtotal( 50 );
        $line->set_total( 50 - array_sum( $discounts ) );
        $order->add_item( $line );

        foreach ( $discounts as $code => $discount ) {
            $coupon = new \WC_Order_Item_Coupon();
            $coupon->set_code( $code );
            $coupon->set_discount( $discount );
            $order->add_item( $coupon );
        }

        $order->calculate_totals( false );
        $order->save();

        return $order;
    }

    protected function order_of_500(): \WC_Order {
        return $this->discounted_order( [ $this->flexible()->get_coupon_code() => 5.0 ] );
    }

    protected function refund( \WC_Order $order, float $amount ): void {
        wc_create_refund(
            [
                'order_id' => $order->get_id(),
                'amount'   => $amount,
            ]
        );
    }

    /** The commit both checkouts run before the gateway. */
    protected function attempt( \WC_Order $order ): Outcome {
        return $this->service()->commit( wc_get_order( $order->get_id() ) );
    }

    protected function move( \WC_Order $order, string $status ): void {
        wc_get_order( $order->get_id() )->update_status( $status );
    }

    /** @return int[] The order's redeem and refund_redeem points, oldest first. */
    protected function moves( \WC_Order $order ): array {
        global $wpdb;

        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT points FROM `' . esc_sql( Table::name( 'ledger' ) ) . "` WHERE order_id = %d AND type IN ('redeem', 'refund_redeem') ORDER BY id", $order->get_id() ) ) ); // phpcs:ignore WordPress.DB -- tests read the table directly.
    }

    /** @return Redemption[] */
    protected function redemptions( \WC_Order $order ): array {
        return ( new RedemptionRepository() )->for_order( $order->get_id() );
    }

    protected function notes( \WC_Order $order ): string {
        return implode( "\n", array_map( static fn( $note ) => $note->content, wc_get_order_notes( [ 'order_id' => $order->get_id() ] ) ) );
    }

    /** Points spent somewhere else; the balance only. */
    protected function spend_elsewhere( int $points ): void {
        $this->ledger()->adjust( $this->user_id, -$points, 'spent elsewhere', 1, false );
    }
}
