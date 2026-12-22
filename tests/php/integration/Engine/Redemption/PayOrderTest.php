<?php
namespace YayTests\Integration\Engine\Redemption;

require_once __DIR__ . '/DeclinedPaymentTestCase.php';

/**
 * Paying an existing Failed order spends its points again before the gateway: the classic Pay page and the Store API route.
 *
 * @group P-26
 */
final class PayOrderTest extends DeclinedPaymentTestCase {

    private const REMOVED = 'You no longer have enough points for this discount, so it was removed. Check the new total.';

    /** @var \WC_Order */
    private $order;

    public function set_up() {
        parent::set_up();
        $this->use_gateway( ScriptedGateway::DECLINE );
        $this->order = $this->discounted_order( [ $this->flexible()->get_coupon_code() => 5.0 ] );
        $this->order->set_billing_email( 'p26@example.test' );
        $this->order->save();
        $this->attempt( $this->order );
        $this->move( $this->order, 'failed' );
        $this->assertSame( 1000, $this->balance() );
        // The Pay page is reached from My Account, with another cart in the session.
        $this->intent->on_cart_emptied();
        $this->intent->set( 300 );
        wc_clear_notices();
    }

    public function tear_down() {
        $_POST    = [];
        $_GET     = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    public function test_the_pay_page_debits_before_the_gateway_and_a_decline_returns_the_points() {
        $this->submit_pay_page();

        $this->assertSame(
            [
                [
                    'total'   => 45.0,
                    'balance' => 500,
                    'status'  => 'pending',
                ],
            ],
            ScriptedGateway::$attempts
        );
        $this->assertSame( 'failed', $this->fresh()->get_status() );
        $this->assertSame( 1000, $this->balance() );
        $this->assertSame( 300, $this->intent->get() );
    }

    public function test_the_pay_page_returns_the_points_when_the_gateway_leaves_the_order_pending() {
        ScriptedGateway::$answer = ScriptedGateway::LEAVE_PENDING;

        $this->submit_pay_page();

        $this->assertSame( [ 500 ], array_column( ScriptedGateway::$attempts, 'balance' ) );
        $this->assertSame( 'pending', $this->fresh()->get_status() );
        $this->assertSame( 1000, $this->balance() );
    }

    public function test_the_pay_page_with_too_few_points_runs_no_gateway_and_removes_the_discount() {
        $this->spend_elsewhere( 800 );

        $this->submit_pay_page();

        $this->assertSame( [], ScriptedGateway::$attempts );
        $this->assertSame( [ self::REMOVED ], array_column( wc_get_notices( 'error' ), 'notice' ) );
        $this->assertSame( 50.0, (float) $this->fresh()->get_total() );
        $this->assertSame( 200, $this->balance() );
    }

    /** @return array<string, array{0: array<string, string>}> */
    public function unfinished_forms(): array {
        return [
            'unticked terms'         => [ [ 'terms-field' => '1' ] ],
            'invalid payment method' => [ [ 'payment_method' => 'nothing' ] ],
        ];
    }

    /** @dataProvider unfinished_forms */
    public function test_an_unfinished_pay_form_spends_nothing( array $fields ) {
        $this->submit_pay_page( $fields );

        $this->assertSame( [], ScriptedGateway::$attempts );
        $this->assertSame( 1, wc_notice_count( 'error' ) );
        $this->assertSame( 1000, $this->balance() );
        $this->assertSame( 45.0, (float) $this->fresh()->get_total() );
    }

    public function test_the_store_api_pay_route_debits_once_before_the_gateway() {
        ScriptedGateway::$answer = ScriptedGateway::APPROVE;

        $response = $this->pay_through_the_block( $this->fresh() );

        $this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
        $this->assertSame( [ 500 ], array_column( ScriptedGateway::$attempts, 'balance' ) );
        $this->assertSame( 'processing', $this->fresh()->get_status() );
        $this->assertSame( 500, $this->balance() );
        $this->assertSame( [ -500, 500, -500 ], $this->moves( $this->order ) );
    }

    public function test_the_store_api_pay_route_declined_returns_the_points() {
        $this->pay_through_the_block( $this->fresh() );

        $this->assertSame( [ 'pending' ], array_column( ScriptedGateway::$attempts, 'status' ) );
        $this->assertSame( 1000, $this->balance() );
        $this->assertSame( 300, $this->intent->get() );
    }

    public function test_the_store_api_pay_route_with_too_few_points_runs_no_gateway() {
        $this->spend_elsewhere( 800 );

        $response = $this->pay_through_the_block( $this->fresh() );

        $this->assertSame( 409, $response->get_status() );
        $this->assertSame( self::REMOVED, $response->get_data()['message'] );
        $this->assertSame( [], ScriptedGateway::$attempts );
        $this->assertSame( 50.0, (float) $this->fresh()->get_total() );
        $this->assertSame( [], $this->fresh()->get_coupon_codes() );
        $this->assertSame( 200, $this->balance() );
    }

    public function test_the_store_api_pay_route_returns_the_points_when_the_gateway_leaves_the_order_pending() {
        ScriptedGateway::$answer = ScriptedGateway::LEAVE_PENDING;

        $response = $this->pay_through_the_block( $this->fresh() );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( [ 500 ], array_column( ScriptedGateway::$attempts, 'balance' ) );
        $this->assertSame( 'pending', $this->fresh()->get_status() );
        $this->assertSame( 1000, $this->balance() );
    }

    public function test_paying_keeps_what_staff_chose_not_to_restore() {
        ScriptedGateway::$answer = ScriptedGateway::APPROVE;
        $reward                  = $this->five_off()->get_coupon_code();
        $this->order             = $this->discounted_order(
            [
                $this->flexible()->get_coupon_code() => 5.0,
                $reward                              => 5.0,
            ]
        );
        $this->attempt( $this->order );
        $this->fresh()->remove_coupon( $reward );
        $this->assertSame( 400, $this->balance() );

        $this->submit_pay_page();

        $this->assertSame( 'processing', $this->fresh()->get_status() );
        $this->assertSame( 400, $this->balance() );
    }

    private function fresh(): \WC_Order {
        return wc_get_order( $this->order->get_id() );
    }

    /** @param array<string, string> $fields Over the form a shopper submits. */
    private function submit_pay_page( array $fields = [] ): void {
        global $wp;

        $_GET['key'] = $this->order->get_order_key();
        $_POST       = array_merge(
            [
                'woocommerce_pay' => '1',
                'payment_method'  => 'yayloyalty_scripted',
            ],
            $fields
        );
        $_REQUEST    = [ 'woocommerce-pay-nonce' => wp_create_nonce( 'woocommerce-pay' ) ];

        $wp->query_vars['order-pay'] = $this->order->get_id();
        \WC_Form_Handler::pay_action();
        ob_end_clean();
        unset( $wp->query_vars['order-pay'] );
    }
}
