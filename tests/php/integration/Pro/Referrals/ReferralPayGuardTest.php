<?php
namespace YayTests\Integration\Pro\Referrals;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Pro\Referrals\ReferralCoupon;
use YayLoyalty\Pro\Referrals\ReferralSettings;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;
use YayLoyalty\Utils\WooOrders;
use YayTests\Integration\Engine\Redemption\DeclinedPaymentTestCase;
use YayTests\Integration\Engine\Redemption\ScriptedGateway;

require_once dirname( __DIR__, 2 ) . '/Engine/Redemption/DeclinedPaymentTestCase.php';

/**
 * An existing order that still carries the referral discount is paid with it only when no other order used it.
 *
 * @group P-44
 */
final class ReferralPayGuardTest extends DeclinedPaymentTestCase {

    /** @var string */
    private $code;

    public function set_up() {
        parent::set_up();
        global $wpdb;

        update_option( ReferralSettings::OPTION, [ 'enabled' => true ] );
        $wpdb->query( 'DELETE FROM `' . esc_sql( Table::name( 'referrals' ) ) . '`' ); // phpcs:ignore WordPress.DB
        $this->code = ReferralCoupon::code_for(
            ( new ReferralRepository() )->insert_pending(
                1,
                $this->user_id,
                'TESTREF1',
                [
                    'discount_type'   => 'fixed',
                    'discount_amount' => '10',
                    'min_order'       => '0',
                ],
                Dates::offset( 30 * DAY_IN_SECONDS )
            )
        );
        $this->use_gateway( ScriptedGateway::APPROVE );
        // A paid Pay page redirects and exits; this stops it just before.
        add_filter(
            'woocommerce_payment_successful_result',
            static function () {
                throw new \Exception( 'Paid.' );
            }
        );
        wc_clear_notices();
    }

    public function tear_down() {
        $_POST    = [];
        $_GET     = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    /**
     * @dataProvider used_statuses
     */
    public function test_the_pay_page_takes_a_used_discount_off_before_any_charge( bool $is_hpos, string $used ) {
        $this->use_storage( $is_hpos );
        $failed = $this->order_in( 'failed', [ $this->code => 10.0 ] );
        $other  = $this->order_in( $used, [ $this->code => 10.0 ] );

        $this->pay_page( $failed );

        $this->assertSame( [], ScriptedGateway::$attempts );
        $this->assertSame( [ $this->message( $other ) ], $this->errors() );
        $this->assertSame( 50.0, (float) $this->fresh( $failed )->get_total() );
        $this->assertSame( [], $this->fresh( $failed )->get_coupon_codes() );
        $this->assertSame( 40.0, (float) $this->fresh( $other )->get_total() );

        $this->pay_page( $failed );

        $this->assertSame( [ 50.0 ], array_column( ScriptedGateway::$attempts, 'total' ) );
        $this->assertSame( 'processing', $this->fresh( $failed )->get_status() );
    }

    public function used_statuses(): array {
        return [
            'paid, order posts'                 => [ false, 'processing' ],
            'awaiting a transfer, order posts'  => [ false, 'on-hold' ],
            'refunded, order posts'             => [ false, 'refunded' ],
            'paid, order tables'                => [ true, 'processing' ],
            'awaiting a transfer, order tables' => [ true, 'on-hold' ],
            'refunded, order tables'            => [ true, 'refunded' ],
        ];
    }

    /**
     * @dataProvider storages
     */
    public function test_the_store_api_takes_a_used_discount_off_before_any_charge( bool $is_hpos ) {
        $this->use_storage( $is_hpos );
        $failed = $this->order_in( 'failed', [ $this->code => 10.0 ] );
        $other  = $this->order_in( 'processing', [ $this->code => 10.0 ] );

        $response = $this->pay_through_the_block( $failed );

        $this->assertSame( 409, $response->get_status() );
        $this->assertSame( 'yayloyalty_referral_discount_used', $response->get_data()['code'] );
        $this->assertSame( $this->message( $other ), $response->get_data()['message'] );
        $this->assertSame( [], ScriptedGateway::$attempts );
        $this->assertSame( 50.0, (float) $this->fresh( $failed )->get_total() );

        $this->assertSame( 200, $this->pay_through_the_block( $this->fresh( $failed ) )->get_status() );
        $this->assertSame( [ 50.0 ], array_column( ScriptedGateway::$attempts, 'total' ) );
    }

    public function storages(): array {
        return [
            'order posts'  => [ false ],
            'order tables' => [ true ],
        ];
    }

    /**
     * @dataProvider pay_routes
     */
    public function test_a_stopped_payment_leaves_the_points_alone( bool $is_block ) {
        $points = $this->flexible()->get_coupon_code();
        $failed = $this->order_in(
            'pending',
            [
                $this->code => 10.0,
                $points     => 5.0,
            ]
        );
        $this->attempt( $failed );
        $this->move( $failed, 'failed' );
        $this->order_in( 'processing', [ $this->code => 10.0 ] );
        $this->assertSame( [ -500, 500 ], $this->moves( $failed ) );

        $this->pay( $failed, $is_block );

        $this->assertSame( [ -500, 500 ], $this->moves( $failed ) );
        $this->assertSame( 1000, $this->balance() );
        $this->assertSame( [ $points ], $this->fresh( $failed )->get_coupon_codes() );
        $this->assertSame( 45.0, (float) $this->fresh( $failed )->get_total() );

        $this->pay( $failed, $is_block );

        $this->assertSame( [ 45.0 ], array_column( ScriptedGateway::$attempts, 'total' ) );
        $this->assertSame( [ -500, 500, -500 ], $this->moves( $failed ) );
        $this->assertSame( 500, $this->balance() );
    }

    public function pay_routes(): array {
        return [
            'the Pay page'  => [ false ],
            'the Store API' => [ true ],
        ];
    }

    /**
     * @dataProvider full_price_statuses
     */
    public function test_the_first_order_is_paid_with_its_discount_next_to_a_full_price_one( string $status, bool $is_block ) {
        $first = $this->order_in( 'pending', [ $this->code => 10.0 ] );
        $this->order_in( $status, [] );

        $this->pay( $first, $is_block );

        $this->assertSame( [ 40.0 ], array_column( ScriptedGateway::$attempts, 'total' ) );
        $this->assertSame( 'processing', $this->fresh( $first )->get_status() );
    }

    public function full_price_statuses(): array {
        return [
            'unpaid, the Pay page'  => [ 'pending', false ],
            'paid, the Pay page'    => [ 'processing', false ],
            'unpaid, the Store API' => [ 'pending', true ],
            'paid, the Store API'   => [ 'processing', true ],
        ];
    }

    public function test_another_shipping_method_makes_a_second_discounted_order_but_only_one_is_paid_with_it() {
        $rates = $this->flat_rates( [ 5, 15 ] );
        WC()->customer->set_billing_country( 'US' );
        WC()->customer->set_shipping_country( 'US' );
        WC()->cart->add_to_cart( $this->product( 50 )->get_id() );

        $first = $this->leave_checkout( $rates[0] );
        $again = $this->leave_checkout( $rates[0] );
        $this->assertSame( $first->get_id(), $again->get_id(), 'The same cart pays the same order.' );
        $second = $this->leave_checkout( $rates[1] );

        $this->assertNotSame( $first->get_id(), $second->get_id() );
        $this->assertSame( [ 45.0, 55.0 ], [ (float) $first->get_total(), (float) $second->get_total() ] );

        $this->pay_page( $second );
        $this->pay_page( $first );
        $this->assertSame( [ $this->message( $second ) ], $this->errors() );
        $this->pay_page( $first );

        $this->assertSame( [ 55.0, 55.0 ], array_column( ScriptedGateway::$attempts, 'total' ) );
        $this->assertSame( [], $this->fresh( $first )->get_coupon_codes() );
    }

    public function test_a_free_product_reward_on_the_retried_cart_keeps_the_discount() {
        $reward = $this->reward( RewardType::FREE_PRODUCT, [ 'product_id' => $this->product( 18 )->get_id() ] );
        WC()->cart->add_to_cart( $this->product( 50 )->get_id() );
        WC()->cart->calculate_totals();
        WC()->checkout()->create_order( [ 'payment_method' => 'yayloyalty_scripted' ] );

        $this->pick( [ (int) $reward->get_id() ] );

        $this->assertCount( 2, WC()->cart->get_cart(), 'The free product is in the cart.' );
        $this->assertTrue( ( new \WC_Coupon( $this->code ) )->is_valid() );
        WC()->cart->calculate_totals();
        $this->assertContains( $this->code, WC()->cart->get_applied_coupons() );
    }

    public function test_an_order_of_a_deleted_friend_is_paid_without_reading_every_guest_order() {
        $order = $this->order_in( 'pending', [ $this->code => 10.0 ] );
        $order->set_customer_id( 0 );
        $order->save();
        $queries = 0;
        add_filter(
            'woocommerce_order_query_args',
            static function ( $args ) use ( &$queries ) {
                $queries += 0 === ( $args['customer_id'] ?? null ) ? 1 : 0;

                return $args;
            }
        );

        do_action( 'woocommerce_before_pay_action', $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's own hook.

        $this->assertSame( 0, $queries );
        $this->assertSame( [], $this->errors() );
    }

    /** Places the cart's order with this shipping rate and leaves at the payment page. */
    private function leave_checkout( string $rate ): \WC_Order {
        // An earlier test's cart still listens and clears the session's choice, so the default rate is the choice.
        WC()->session->set( 'chosen_shipping_methods', null );
        add_filter( 'woocommerce_shipping_chosen_method', static fn() => $rate );
        WC()->cart->calculate_totals();
        $this->assertContains( $this->code, WC()->cart->get_applied_coupons() );
        WC()->session->set( 'chosen_shipping_methods', [ $rate ] );
        $order_id = WC()->checkout()->create_order(
            [
                'payment_method' => 'yayloyalty_scripted',
                'billing_email'  => 'p26@example.test',
            ]
        );
        WC()->session->set( 'order_awaiting_payment', $order_id );

        return wc_get_order( $order_id );
    }

    /**
     * @param int[] $costs
     * @return string[] The rate ids.
     */
    private function flat_rates( array $costs ): array {
        $zone = new \WC_Shipping_Zone( 0 );
        $ids  = [];

        foreach ( $costs as $cost ) {
            $instance = $zone->add_shipping_method( 'flat_rate' );
            update_option(
                'woocommerce_flat_rate_' . $instance . '_settings',
                [
                    'title'      => 'Flat ' . $cost,
                    'tax_status' => 'none',
                    'cost'       => (string) $cost,
                ]
            );
            $ids[] = 'flat_rate:' . $instance;
        }

        \WC_Cache_Helper::get_transient_version( 'shipping', true );
        WC()->shipping()->load_shipping_methods();

        return $ids;
    }

    /** @param array<string, float> $discounts Coupon code => its discount off 50.00. */
    private function order_in( string $status, array $discounts ): \WC_Order {
        $order = $this->discounted_order( $discounts );
        $order->set_billing_email( 'p26@example.test' );
        $order->set_status( $status );
        $order->save();

        return $order;
    }

    private function pay( \WC_Order $order, bool $is_block ): void {
        if ( $is_block ) {
            $this->pay_through_the_block( $this->fresh( $order ) );
        } else {
            $this->pay_page( $order );
        }
    }

    private function pay_page( \WC_Order $order ): void {
        wc_clear_notices();
        $this->submit_pay_form( $order );
    }

    /** @return string[] */
    private function errors(): array {
        return array_column( wc_get_notices( 'error' ), 'notice' );
    }

    private function message( \WC_Order $other ): string {
        return 'The referral discount was already used on order #' . $other->get_order_number() . ', so it was removed from this order. Check the new total.';
    }

    private function fresh( \WC_Order $order ): \WC_Order {
        return wc_get_order( $order->get_id() );
    }

    private function use_storage( bool $is_hpos ): void {
        if ( $is_hpos ) {
            add_filter( 'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION, static fn() => 'yes' );
        }

        $this->assertSame( $is_hpos, WooOrders::is_hpos() );
    }
}
