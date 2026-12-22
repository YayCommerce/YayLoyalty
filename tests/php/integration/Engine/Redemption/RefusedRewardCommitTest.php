<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Redemption\Adapters\ClassicCheckoutAdapter;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Redemption\RewardCartLines;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\RewardRepository;

require_once __DIR__ . '/FreeRewardTestCase.php';

/**
 * A commit that can't take the points leaves nothing free behind: not on the saved order, not in the cart, on either
 * checkout.
 *
 * @group P-27
 */
final class RefusedRewardCommitTest extends FreeRewardTestCase {

    public function tear_down() {
        remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
        parent::tear_down();
    }

    /** @return array<string, array{0: string}> */
    public function tax_settings(): array {
        return [
            'prices without tax' => [ 'no' ],
            'prices with tax'    => [ 'yes' ],
        ];
    }

    /** @dataProvider tax_settings */
    public function test_a_short_balance_takes_the_free_line_and_the_free_shipping_off_the_order( string $includes_tax ) {
        update_option( 'woocommerce_calc_taxes', 'yes' );
        update_option( 'woocommerce_prices_include_tax', $includes_tax );
        $rate_id = \WC_Tax::_insert_tax_rate(
            [
                'tax_rate_country'  => '',
                'tax_rate'          => '10',
                'tax_rate_name'     => 'VAT',
                'tax_rate_shipping' => 1,
                'tax_rate_class'    => '',
            ]
        );
        $product = $this->product( 12.5 );
        $paid    = $this->product( 20 );
        $order   = $this->order( $product, $this->free_product( $product ), $this->reward( RewardType::FREE_SHIPPING, [] ), $paid );

        foreach ( $order->get_items( 'shipping' ) as $rate ) {
            $rate->update_meta_data( \YayLoyalty\Engine\Redemption\RewardShipping::META_TAXES, [ $rate_id => '0.7' ] );
            $rate->save();
        }

        $order->calculate_totals();
        $before = (float) $order->get_total();
        $this->spend_everything();

        $outcome = $this->service()->commit( $order );

        $saved = wc_get_order( $order->get_id() );
        $this->assertSame( Outcome::SKIPPED, $outcome->get_status() );
        $this->assertSame( RedemptionService::REASON_REWARDS_REMOVED, $outcome->get_reason() );
        $this->assertSame( [], $saved->get_coupon_codes() );
        $this->assertSame( [ $paid->get_id() ], array_values( array_map( static fn( $item ) => $item->get_product_id(), $saved->get_items() ) ) );
        $this->assertSame( 7.0, (float) $saved->get_shipping_total() );
        $this->assertSame( 0.7, (float) $saved->get_shipping_tax() );
        $this->assertEqualsWithDelta( $before + 7.7, (float) $saved->get_total(), 0.001 );
        $this->assertSame( 0, $this->balance() );
    }

    public function test_a_paused_reward_leaves_the_order_the_same_way_with_its_own_message() {
        $product = $this->product( 12.5 );
        $item    = $this->free_product( $product );
        $order   = $this->order( $product, $item, $this->reward( RewardType::FREE_SHIPPING, [] ), $this->product( 20 ) );
        ( new RewardRepository() )->update( (int) $item->get_id(), [ 'status' => Status::PAUSED ], [ '%s' ] );

        $outcome = $this->service()->commit( $order );

        $this->assertSame( RedemptionService::REASON_REWARD_UNAVAILABLE, $outcome->get_reason() );
        $this->assertSame( 47.0, (float) wc_get_order( $order->get_id() )->get_total() );
        $this->assertSame( 1000, $this->balance() );
    }

    public function test_a_refused_commit_leaves_the_cart_without_the_free_line() {
        $product = $this->product( 12.5 );
        $item    = $this->free_product( $product );
        $order   = $this->order( $product, $item, $this->reward( RewardType::FREE_SHIPPING, [] ) );
        WC()->cart->add_to_cart( $this->product( 20 )->get_id() );
        $this->pick( [ (int) $item->get_id() ] );
        $this->assertCount( 2, WC()->cart->get_cart() );
        $this->spend_everything();

        $this->service()->commit( $order );

        $this->assert_only_the_paid_line_is_left();
    }

    public function test_classic_checkout_refuses_once_and_the_next_try_goes_through_without_the_reward() {
        $this->cart_with_a_free_product();
        $this->spend_everything();
        $service = $this->service();
        $adapter = new ClassicCheckoutAdapter( $service, new RedeemCard( $service, $this->intent, new CustomerRepository() ) );
        WC()->cart->calculate_totals();

        $errors = new \WP_Error();
        $adapter->validate( [], $errors );
        $this->assertSame( [ RedemptionService::message_for( RedemptionService::REASON_REWARDS_REMOVED ) ], $errors->get_error_messages() );
        $this->assertTrue( WC()->session->get( 'refresh_totals' ) );
        $this->assert_only_the_paid_line_is_left();

        $again = new \WP_Error();
        $adapter->validate( [], $again );
        $this->assertSame( [], $again->get_error_messages() );
    }

    public function test_block_checkout_refuses_once_and_reading_the_cart_keeps_the_pick() {
        add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
        update_option( 'woocommerce_cod_settings', [ 'enabled' => 'yes' ] );
        WC()->payment_gateways()->init();
        $item = $this->cart_with_a_free_product();
        $this->spend_everything();

        rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
        $this->assertSame( [ (int) $item->get_id() ], $this->intent->rewards() );

        $refused = $this->place_order();
        $this->assertSame( 409, $refused->get_status() );
        $this->assertStringContainsString( 'so they were removed', (string) wp_json_encode( $refused->get_data() ) );
        $this->assertSame( [], $this->intent->rewards() );
        $this->assert_only_the_paid_line_is_left();

        $placed = $this->place_order();
        $this->assertSame( 200, $placed->get_status(), (string) wp_json_encode( $placed->get_data() ) );
        $this->assertSame( 20.0, (float) wc_get_order( $placed->get_data()['order_id'] )->get_total() );
    }

    public function test_a_refused_commit_lets_go_of_the_stock_the_order_held() {
        $product = $this->product(
            12.5,
            [
                'manage_stock'   => true,
                'stock_quantity' => 2,
            ]
        );
        $order   = $this->order( $product, $this->free_product( $product ), $this->reward( RewardType::FREE_SHIPPING, [] ), $this->product( 20 ) );
        wc_reserve_stock_for_order( $order );
        $this->assertSame( 2, (int) wc_get_held_stock_quantity( $product ) );
        $this->spend_everything();

        $this->service()->commit( $order );

        $this->assertSame( 0, (int) wc_get_held_stock_quantity( $product ) );
    }

    public function test_rewards_beside_a_points_discount_worth_nothing_stop_the_checkout() {
        $product = $this->product( 12.5 );
        $order   = $this->order( $product, $this->free_product( $product ), $this->reward( RewardType::FREE_SHIPPING, [] ), $this->product( 20 ) );
        $this->add_marker( $order, ( new RewardRepository() )->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG ) );
        $order->save();

        $outcome = $this->service()->commit( $order );

        $this->assertSame( RedemptionService::REASON_REWARD_UNAVAILABLE, RedemptionService::commit_error( $outcome ) );
        $this->assertSame( 47.0, (float) wc_get_order( $order->get_id() )->get_total() );
        $this->assertSame( 1000, $this->balance() );
    }

    private function service(): RedemptionService {
        return RedemptionService::build( $this->intent );
    }

    private function free_product( \WC_Product $product ): Reward {
        return $this->reward(
            RewardType::FREE_PRODUCT,
            [
                'product_id' => $product->get_id(),
                'qty'        => 2,
            ]
        );
    }

    private function cart_with_a_free_product(): Reward {
        $item = $this->free_product( $this->product( 12.5, [ 'virtual' => true ] ) );
        WC()->cart->add_to_cart( $this->product( 20, [ 'virtual' => true ] )->get_id() );
        $this->pick( [ (int) $item->get_id() ] );
        $this->assertCount( 2, WC()->cart->get_cart() );

        return $item;
    }

    /** The same points spent elsewhere. */
    private function spend_everything(): void {
        $this->ledger()->adjust( $this->user_id, -1000, 'spent in another tab', 1 );
    }

    private function assert_only_the_paid_line_is_left(): void {
        $lines = WC()->cart->get_cart();
        $this->assertCount( 1, $lines );
        $this->assertFalse( RewardCartLines::is_reward_line( reset( $lines ) ) );
        $this->assertSame( 20.0, (float) WC()->cart->get_total( 'edit' ) );
    }

    private function place_order(): \WP_REST_Response {
        $address = [
            'first_name' => 'A',
            'last_name'  => 'B',
            'address_1'  => '1 Main',
            'city'       => 'Austin',
            'state'      => 'TX',
            'postcode'   => '73301',
            'country'    => 'US',
            'email'      => 'p27@example.test',
            'phone'      => '5551234',
        ];
        $request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body(
            (string) wp_json_encode(
                [
                    'billing_address'  => $address,
                    'shipping_address' => $address,
                    'payment_method'   => 'cod',
                ]
            )
        );

        return rest_get_server()->dispatch( $request );
    }
}
