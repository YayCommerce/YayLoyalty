<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Redemption\Adapters\ClassicCheckoutAdapter;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Rewards\ContextFactory;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\RewardRepository;

require_once __DIR__ . '/DeclinedPaymentTestCase.php';

/**
 * The points a checkout page showed are the points its order spends.
 *
 * @group P-56
 */
final class ShownPointsTest extends DeclinedPaymentTestCase {

    public function tear_down() {
        $_POST = [];
        $this->forget_the_points_discount();
        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );
        parent::tear_down();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> Prices include tax, the line's discount and its tax. */
    public function tax_settings(): array {
        return [
            'prices without tax' => [ 'no', '6', '1.2' ],
            'prices with tax'    => [ 'yes', '5', '1' ],
        ];
    }

    /** @dataProvider tax_settings */
    public function test_an_old_coupon_line_takes_the_carts_amounts( string $includes_tax, string $discount, string $tax ) {
        update_option( 'woocommerce_calc_taxes', 'yes' );
        update_option( 'woocommerce_prices_include_tax', $includes_tax );
        \WC_Tax::_insert_tax_rate(
            [
                'tax_rate_country' => '',
                'tax_rate'         => '20.0000',
                'tax_rate_name'    => 'VAT',
                'tax_rate_class'   => '',
            ]
        );
        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );
        $code = $this->flexible()->get_coupon_code();
        WC()->cart->add_to_cart( $this->product( 50, [ 'virtual' => true ] )->get_id() );
        $this->intent->set( 600 );
        WC()->cart->calculate_totals();
        $order = $this->discounted_order(
            [
                $code      => 1.0,
                'merchant' => 2.0,
            ]
        );

        foreach ( $order->get_items( 'coupon' ) as $line ) {
            $line->update_meta_data( 'coupon_info', wp_json_encode( [ 0, $line->get_code(), 'fixed_cart', 6.01 ] ) );
            $line->save();
        }

        do_action( 'woocommerce_store_api_checkout_update_order_meta', $order );

        $lines = [];
        foreach ( wc_get_order( $order->get_id() )->get_items( 'coupon' ) as $line ) {
            $lines[ $line->get_code() ] = [ (float) $line->get_discount(), (float) $line->get_discount_tax() ];
        }
        $this->assertSame(
            [
                $code      => [ (float) $discount, (float) $tax ],
                'merchant' => [ 2.0, 0.0 ],
            ],
            $lines
        );
        $this->assertSame( 6.0, ( new ContextFactory( new CustomerRepository() ) )->points_discount_of( wc_get_order( $order->get_id() ), $this->flexible() ) );
    }

    /** @return array<string, array{0: int, 1: int, 2: int, 3: string, 4: float}> Balance when shown and now, points shown, the notice's end, the new total. */
    public function moved_balances(): array {
        return [
            'fewer points'      => [ 1000, 100, 600, 'changed from $6.00 to $1.00.', 49.0 ],
            'below the minimum' => [ 1000, 50, 600, 'changed from $6.00 to $0.00.', 50.0 ],
            'more points'       => [ 300, 600, 300, 'changed from $3.00 to $6.00.', 44.0 ],
        ];
    }

    /** @dataProvider moved_balances */
    public function test_block_checkout_stops_once_when_the_points_changed( int $before, int $now, int $shown, string $notice, float $total ) {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->show_600_points( $before );
        $this->spend_elsewhere( $before - $now );

        $refused = $this->pay_through_the_block( null, self::shown( $shown ) );

        $this->assertSame( 409, $refused->get_status() );
        $this->assertStringContainsString( $notice, $refused->get_data()['message'] );
        $this->assertSame( [], $refused->get_data()['data']['cart']['errors'] );
        $this->assertSame( [], ScriptedGateway::$attempts );
        $this->assertSame( $total, $this->total() );

        $points = (int) round( ( 50 - $total ) * 100 );
        $this->assertSame( 200, $this->pay_through_the_block( null, self::shown( $points ) )->get_status() );
        $this->assertSame( [ $total ], array_column( ScriptedGateway::$attempts, 'total' ) );
        $this->assertSame( $now - $points, $this->balance() );
    }

    /** @dataProvider moved_balances */
    public function test_classic_checkout_stops_once_when_the_points_changed( int $before, int $now, int $shown, string $notice, float $total ) {
        $this->show_600_points( $before );
        $this->spend_elsewhere( $before - $now );

        $errors = $this->classic_errors( self::shown( $shown ) );

        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( $notice, $errors[0] );
        $this->assertSame( $total, $this->total() );
        $this->assertSame( [], $this->classic_errors( self::shown( (int) round( ( 50 - $total ) * 100 ) ) ) );
    }

    public function test_a_lost_reward_and_changed_points_stop_once_with_the_rewards_message() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->show_600_points( 1000, [ (int) $this->five_off()->get_id() ] );
        $this->assertSame( 39.0, $this->total() );
        $this->spend_elsewhere( 950 );

        $this->assertSame( [ RedemptionService::message_for( RedemptionService::REASON_REWARDS_REMOVED ) ], $this->classic_errors( self::shown( 600 ) ) );
        $this->assertSame( 50.0, $this->total() );
        $this->assertSame( [], $this->classic_errors( self::shown( 0 ) ) );
        $this->assertSame( 200, $this->pay_through_the_block( null, self::shown( 0 ) )->get_status() );
        $this->assertSame( 50, $this->balance() );
    }

    public function test_a_page_already_without_the_discount_is_refused_once() {
        $this->show_600_points( 1000 );
        $this->spend_elsewhere( 950 );
        WC()->cart->calculate_totals();

        $this->assertCount( 1, $this->classic_errors( self::shown( 0 ) ) );
        $this->assertSame( [], $this->classic_errors( self::shown( 0 ) ) );
    }

    public function test_unchanged_points_go_through() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->show_600_points( 1000 );

        $this->assertSame( [], $this->classic_errors( self::shown( 600 ) ) );
        $this->assertSame( 200, $this->pay_through_the_block( null, self::shown( 600 ) )->get_status() );
        $this->assertSame( 400, $this->balance() );
    }

    public function test_a_request_without_the_shown_discount_is_not_compared() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->show_600_points( 1000 );
        $this->spend_elsewhere( 900 );

        $this->assertSame( [], $this->classic_errors( null ) );
        $this->assertSame( 200, $this->pay_through_the_block()->get_status() );
    }

    public function test_a_balance_spent_before_the_debit_gives_one_error() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->show_600_points( 1000 );
        add_action( 'woocommerce_store_api_checkout_update_order_meta', fn() => $this->spend_elsewhere( 950 ) );

        $refused = $this->pay_through_the_block( null, self::shown( 600 ) );

        $this->assertSame( 409, $refused->get_status() );
        $this->assertStringNotContainsString( 'changed from', wp_json_encode( $refused->get_data() ) );
        $this->assertSame( [], ScriptedGateway::$attempts );
        $this->assertSame( 50, $this->balance() );
    }

    public function test_the_same_points_at_a_new_rate_stop_once() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->show_600_points( 1000 );
        $this->set_rate( 200 );

        $errors = $this->classic_errors( self::shown( 600 ) );
        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( 'changed from $6.00 to $3.00.', $errors[0] );
        $this->assertSame( 47.0, $this->total() );
        $this->assertSame( [], $this->classic_errors( self::shown( 600, '3.00' ) ) );

        $refused = $this->pay_through_the_block( null, self::shown( 600 ) );
        $this->assertSame( 409, $refused->get_status() );
        $this->assertStringContainsString( 'changed from $6.00 to $3.00.', $refused->get_data()['message'] );
        $this->assertSame( 200, $this->pay_through_the_block( null, self::shown( 600, '3.00' ) )->get_status() );
        $this->assertSame( [ 47.0 ], array_column( ScriptedGateway::$attempts, 'total' ) );
        $this->assertSame( 400, $this->balance() );
    }

    public function test_the_notice_names_the_amount_the_page_showed() {
        $this->show_600_points( 1000 );
        $this->set_rate( 200 );
        $this->spend_elsewhere( 600 );

        $this->assertStringContainsString( 'changed from $6.00 to $2.00.', $this->classic_errors( self::shown( 600 ) )[0] );
    }

    public function test_the_same_money_for_more_points_names_the_points() {
        $this->use_gateway( ScriptedGateway::APPROVE );
        $this->set_rate( 20, Reward::REDEMPTION_MODE_AUTO_MAX );
        WC()->cart->add_to_cart( $this->product( 10, [ 'virtual' => true ] )->get_id() );
        $this->intent->set( 200 );
        $this->pick( [] );
        $this->assertSame( 0.0, $this->total() );
        $this->set_rate( 40, Reward::REDEMPTION_MODE_AUTO_MAX );

        $message = 'Your points discount now uses 400 points instead of 200. Check it and place your order again.';
        $this->assertSame( [ $message ], $this->classic_errors( self::shown( 200, '10.00' ) ) );
        $this->assertSame( [], $this->classic_errors( self::shown( 400, '10.00' ) ) );

        $refused = $this->pay_through_the_block( null, self::shown( 200, '10.00' ) );
        $this->assertSame( 409, $refused->get_status() );
        $this->assertSame( 'yayloyalty_redeem_discount_changed', $refused->get_data()['code'] );
        $this->assertStringContainsString( $message, $refused->get_data()['message'] );
    }

    /** @return array<string, array{0: array}> */
    public function values_not_compared(): array {
        return [
            'another currency'  => [ self::shown( 600, '5.40', 'EUR' ) ],
            'no value'          => [ [ 'points' => 600 ] ],
            'an unreadable one' => [ self::shown( 600, 'x' ) ],
        ];
    }

    /** @dataProvider values_not_compared */
    public function test_money_that_cannot_be_compared_does_not_stop_the_order( array $shown ) {
        $this->show_600_points( 1000 );

        $this->assertSame( [], $this->classic_errors( $shown ) );
    }

    public function test_a_short_retry_keeps_its_own_message() {
        $this->use_gateway( ScriptedGateway::DECLINE );
        $this->show_600_points( 1000 );
        $this->pay_through_the_block( null, self::shown( 600 ) );
        $this->spend_elsewhere( 800 );

        $this->assertSame( [ RedemptionService::message_for( RedemptionService::REASON_DISCOUNT_REMOVED ) ], $this->classic_errors( self::shown( 600 ) ) );
        $this->assertSame( [], $this->classic_errors( self::shown( 0 ) ) );
    }

    /** A 50.00 cart asking for 600 points, and the rewards, from a shopper holding $balance. */
    private function show_600_points( int $balance, array $reward_ids = [] ): void {
        $this->flexible();
        if ( $balance < 1000 ) {
            $this->spend_elsewhere( 1000 - $balance );
        }
        WC()->cart->add_to_cart( $this->product( 50, [ 'virtual' => true ] )->get_id() );
        $this->intent->set( 600 );
        $this->pick( $reward_ids );
    }

    /** What a merchant does while the page is open; the next request reads it afresh. */
    private function set_rate( int $points_per_unit, string $mode = Reward::REDEMPTION_MODE_FREE_INPUT ): void {
        $reward = $this->flexible();
        $config = array_merge( $reward->get_config(), [ 'points_per_currency_unit' => $points_per_unit, 'redemption_mode' => $mode ] );
        ( new RewardRepository() )->update( (int) $reward->get_id(), [ 'config' => wp_json_encode( $config ) ], [ '%s' ] );
        $this->forget_the_points_discount();
    }

    private function total(): float {
        return (float) WC()->cart->get_total( 'edit' );
    }

    /** What a page showing $points at 100 points per 1.00 sends, or at $value. */
    private static function shown( int $points, ?string $value = null, string $currency = 'USD' ): array {
        return [
            'points'   => $points,
            'value'    => $value ?? number_format( $points / 100, 2, '.', '' ),
            'currency' => $currency,
        ];
    }

    /** @return string[] What the classic checkout answers to a form that showed $shown. */
    private function classic_errors( ?array $shown ): array {
        $_POST   = null === $shown ? [] : [ 'yayloyalty_shown' => array_map( 'strval', $shown ) ];
        $service = $this->service();
        $errors  = new \WP_Error();
        // As WC_Checkout::process_checkout() does before it validates.
        WC()->cart->calculate_totals();
        ( new ClassicCheckoutAdapter( $service, new RedeemCard( $service, $this->intent, new CustomerRepository() ) ) )->validate( [], $errors );

        return $errors->get_error_messages();
    }
}
