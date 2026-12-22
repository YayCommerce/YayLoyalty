<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Redemption\Adapters\ClassicCheckoutAdapter;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Repositories\CustomerRepository;

require_once __DIR__ . '/DeclinedPaymentTestCase.php';

/**
 * The cart keeps the shopper's choice after a declined payment, and a retry spends the points once.
 *
 * @group P-26
 */
final class CartRetryTest extends DeclinedPaymentTestCase {

    public function test_a_declined_cart_keeps_its_discounts_and_the_paid_retry_spends_once() {
        $this->use_gateway( ScriptedGateway::DECLINE );
        $this->fill_cart( 500, true );

        foreach ( [ 1, 2 ] as $decline ) {
            $this->pay_through_the_block();
            $this->assertCount( $decline, ScriptedGateway::$attempts );
            $this->assertSame( 1000, $this->balance() );
            $this->assert_cart( 40.0 );
        }

        ScriptedGateway::$answer = ScriptedGateway::APPROVE;
        $this->assertSame( 200, $this->pay_through_the_block()->get_status() );

        $this->assertSame( [ 40.0, 40.0, 40.0 ], array_column( ScriptedGateway::$attempts, 'total' ) );
        $this->assertSame( [ 400, 400, 400 ], array_column( ScriptedGateway::$attempts, 'balance' ) );
        $this->assertSame( [ 'pending', 'pending', 'pending' ], array_column( ScriptedGateway::$attempts, 'status' ) );
        $this->assertSame( 400, $this->balance() );
        $this->assertSame( 'processing', $this->last_order()->get_status() );
    }

    public function test_the_cart_after_a_paid_order_starts_with_no_discount() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->fill_cart( 500, true );
        $this->pay_through_the_block();

        WC()->cart->add_to_cart( $this->product( 50, [ 'virtual' => true ] )->get_id() );
        WC()->cart->calculate_totals();

        $this->assert_cart( 50.0 );
        $this->assertSame( [ 0, [], 0 ], [ $this->intent->get(), $this->intent->rewards(), $this->intent->order_id() ] );
    }

    public function test_an_order_left_pending_keeps_the_discount_and_pays_with_the_same_points() {
        $this->use_gateway( ScriptedGateway::LEAVE_PENDING );
        $this->fill_cart( 800, true );
        $this->pay_through_the_block();
        $this->assertSame( 100, $this->balance() );
        $this->assert_cart( 37.0 );
        $this->assertSame( 900, $this->service()->held_points( $this->user_id ) );

        ScriptedGateway::$answer = ScriptedGateway::APPROVE;
        $this->pay_through_the_block();

        $this->assertSame( 100, $this->balance() );
        $this->assertSame( -900, array_sum( $this->moves( $this->last_order() ) ) );
        $this->assertCount( 2, $this->moves( $this->last_order() ) );
    }

    public function test_a_changed_cart_returns_the_old_orders_points_before_it_spends() {
        $this->use_gateway( ScriptedGateway::LEAVE_PENDING );
        $this->fill_cart( 800, false );
        $this->pay_through_the_block();
        $old = $this->last_order();
        WC()->cart->add_to_cart( $this->product( 10, [ 'virtual' => true ] )->get_id() );
        WC()->cart->calculate_totals();

        ScriptedGateway::$answer = ScriptedGateway::APPROVE;
        $this->pay_through_the_block();

        $this->assertNotSame( $old->get_id(), $this->last_order()->get_id() );
        $this->assertSame( [ -800, 800 ], $this->moves( $old ) );
        $this->assertSame( [ -800 ], $this->moves( $this->last_order() ) );
        $this->assertSame( 200, $this->balance() );
        $this->assertStringContainsString( 'the customer changed the cart', $this->notes( $old ) );
    }

    public function test_a_cart_without_the_discount_still_returns_the_old_orders_points() {
        $this->use_gateway( ScriptedGateway::LEAVE_PENDING );
        $this->fill_cart( 800, false );
        $this->pay_through_the_block();
        $this->intent->set( 0 );
        WC()->cart->calculate_totals();

        ScriptedGateway::$answer = ScriptedGateway::APPROVE;
        $this->pay_through_the_block();

        $this->assertSame( 1000, $this->balance() );
        $this->assertSame( [], $this->moves( $this->last_order() ) );
    }

    public function test_another_shoppers_order_holds_nothing_for_this_cart() {
        $order = $this->discounted_order( [ $this->flexible()->get_coupon_code() => 5.0 ] );
        $this->attempt( $order );
        $this->assertSame( 500, $this->service()->held_points( $this->user_id ) );

        $this->assertSame( 0, $this->service()->held_points( self::factory()->user->create() ) );
        $this->assertSame( 0, $this->service()->held_points( null ) );
        $this->move( $order, 'processing' );
        $this->assertSame( 0, $this->service()->held_points( $this->user_id ) );
    }

    public function test_the_same_order_paid_with_another_discount_returns_the_first() {
        $flexible = $this->flexible();
        $order    = $this->discounted_order( [ $flexible->get_coupon_code() => 5.0 ] );
        $this->attempt( $order );
        $saved = wc_get_order( $order->get_id() );
        $saved->remove_order_items( 'coupon' );
        $line = new \WC_Order_Item_Coupon();
        $line->set_code( $this->five_off()->get_coupon_code() );
        $line->set_discount( 5 );
        $saved->add_item( $line );
        $saved->save();

        $this->attempt( $saved );

        $this->assertSame( [ -500, 500, -100 ], $this->moves( $order ) );
        $this->assertSame( 900, $this->balance() );
    }

    /** @return array<string, array{0: int, 1: float}> Points left, and the cart total its lowered discount shows. */
    public function short_balances(): array {
        return [
            'less than before'  => [ 200, 48.0 ],
            'below the minimum' => [ 50, 50.0 ],
            'nothing'           => [ 0, 50.0 ],
        ];
    }

    /** @dataProvider short_balances */
    public function test_block_checkout_stops_a_short_retry_once( int $left, float $total ) {
        $this->use_gateway( ScriptedGateway::DECLINE );
        $this->fill_cart( 500, false );
        $this->pay_through_the_block();
        $this->spend_elsewhere( 1000 - $left );
        WC()->cart->calculate_totals();
        $this->assert_cart( $total );

        $refused = $this->pay_through_the_block();

        $this->assertSame( 409, $refused->get_status() );
        $this->assertStringContainsString( 'for this discount, so it was removed. Check the new total.', (string) wp_json_encode( $refused->get_data() ) );
        $this->assertCount( 1, ScriptedGateway::$attempts );
        $this->assertSame( 0, $this->intent->get() );
        $this->assert_cart( 50.0 );

        $this->pay_through_the_block();
        $this->assertSame( 50.0, ScriptedGateway::$attempts[1]['total'] );
        $this->assertSame( $left, $this->balance() );
    }

    public function test_classic_checkout_stops_a_short_retry_once() {
        $this->use_gateway( ScriptedGateway::DECLINE );
        $this->fill_cart( 500, false );
        $this->pay_through_the_block();
        $this->spend_elsewhere( 800 );
        WC()->cart->calculate_totals();

        $this->assertSame( [ RedemptionService::message_for( RedemptionService::REASON_DISCOUNT_REMOVED ) ], $this->classic_errors() );
        $this->assert_cart( 50.0 );
        $this->assertSame( [], $this->classic_errors() );
    }

    public function test_a_first_checkout_with_too_few_points_lowers_the_discount() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->fill_cart( 500, false );
        $this->spend_elsewhere( 800 );
        WC()->cart->calculate_totals();

        $this->assertSame( [], $this->classic_errors() );
        $this->assertSame( 200, $this->pay_through_the_block()->get_status() );
        $this->assertSame( 48.0, ScriptedGateway::$attempts[0]['total'] );
        $this->assertSame( 0, $this->balance() );
    }

    public function test_a_shopper_who_lowers_the_amount_is_not_stopped() {
        $this->use_gateway( ScriptedGateway::DECLINE );
        $this->fill_cart( 500, false );
        $this->pay_through_the_block();
        $this->spend_elsewhere( 800 );
        $this->intent->set( 200 );
        WC()->cart->calculate_totals();

        $this->pay_through_the_block();

        $this->assertSame( 48.0, ScriptedGateway::$attempts[1]['total'] );
    }

    public function test_the_same_order_paid_with_no_loyalty_discount_returns_the_points() {
        $order = $this->discounted_order( [ $this->flexible()->get_coupon_code() => 5.0 ] );
        $this->attempt( $order );
        $saved = wc_get_order( $order->get_id() );
        $saved->remove_order_items( 'coupon' );
        $saved->save();

        $this->attempt( $saved );

        $this->assertSame( [ -500, 500 ], $this->moves( $order ) );
    }

    public function test_a_reward_added_on_the_retry_takes_its_points_from_the_discount() {
        $this->use_gateway( ScriptedGateway::DECLINE );
        $this->spend_elsewhere( 500 );
        $this->fill_cart( 500, false );
        $this->pay_through_the_block();
        $this->pick( [ (int) $this->five_off()->get_id() ] );
        $this->assert_cart( 41.0 );

        ScriptedGateway::$answer = ScriptedGateway::APPROVE;
        $this->assertSame( 200, $this->pay_through_the_block()->get_status() );

        $this->assertSame( 41.0, ScriptedGateway::$attempts[1]['total'] );
        $this->assertSame( 0, $this->balance() );
    }

    /** A 50.00 cart with $points spent on it, and the 5.00 reward for 100 points. */
    private function fill_cart( int $points, bool $has_reward ): void {
        $this->flexible();
        WC()->cart->add_to_cart( $this->product( 50, [ 'virtual' => true ] )->get_id() );
        $this->intent->set( $points );
        $this->pick( $has_reward ? [ (int) $this->five_off()->get_id() ] : [] );
        $this->assert_cart( 50.0 - $points / 100 - ( $has_reward ? 5 : 0 ) );
    }

    private function assert_cart( float $total ): void {
        $this->assertSame( $total, (float) WC()->cart->get_total( 'edit' ) );
    }

    /** @return string[] */
    private function classic_errors(): array {
        $service = $this->service();
        $errors  = new \WP_Error();
        ( new ClassicCheckoutAdapter( $service, new RedeemCard( $service, $this->intent, new CustomerRepository() ) ) )->validate( [], $errors );

        return $errors->get_error_messages();
    }
}
