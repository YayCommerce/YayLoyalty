<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Models\Redemption;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\DashboardRepository;
use YayLoyalty\Utils\Dates;

require_once __DIR__ . '/DeclinedPaymentTestCase.php';

/**
 * Every declined payment gives the points back, every retry spends them again, and the points end up spent once.
 *
 * @group P-26
 */
final class DeclinedPaymentLedgerTest extends DeclinedPaymentTestCase {

    /** @return array<string, array{0: bool, 1: bool, 2: int}> The points discount, a picked reward, and what both cost. */
    public function discounts(): array {
        return [
            'points discount' => [ true, false, 500 ],
            'picked reward'   => [ false, true, 100 ],
            'both'            => [ true, true, 600 ],
        ];
    }

    /** @dataProvider discounts */
    public function test_three_declines_and_a_payment_spend_the_points_once( bool $has_flexible, bool $has_reward, int $cost ) {
        $order = $this->order_for( $has_flexible, $has_reward );

        for ( $decline = 1; $decline <= 3; $decline++ ) {
            $this->assertSame( Outcome::REDEEMED, $this->attempt( $order )->get_status() );
            $this->assertSame( 1000 - $cost, $this->balance() );

            $this->move( $order, 'failed' );
            $this->assertSame( 1000, $this->balance() );
            $this->move( $order, 'pending' );
            $this->assertSame( 1000, $this->balance() );
        }

        $this->assertSame( Outcome::REDEEMED, $this->attempt( $order )->get_status() );
        $this->move( $order, 'processing' );

        $this->assertSame( 1000 - $cost, $this->balance() );
        $this->assertSame( -$cost, array_sum( $this->moves( $order ) ) );
        $this->assertCount( (int) $has_flexible + (int) $has_reward, $this->redemptions( $order ) );

        foreach ( $this->redemptions( $order ) as $row ) {
            $this->assertSame( Redemption::STATUS_APPLIED, $row->get_status() );
            $this->assertSame( 0, $row->get_restored_points() );
        }
    }

    /**
     * The pending total can't be updated: the redeemed points still come back, and the order keeps its figure for a later release.
     *
     * @group P-35
     */
    public function test_a_pending_total_that_fails_to_update_does_not_stop_the_return() {
        global $wpdb;

        $order = $this->order_for( true, false );
        $this->attempt( $order );
        ( new CustomerRepository() )->ensure_row( (int) $order->get_customer_id() );
        ( new PendingPoints( new CustomerRepository() ) )->stage( $order->get_id(), (int) $order->get_customer_id(), 50 );
        $staged = PendingPoints::unreleased( wc_get_order( $order->get_id() ) );
        $this->assertGreaterThan( 0, $staged );

        $break    = static fn( $query ) => false !== strpos( $query, 'SET pending_points = GREATEST' ) ? 'UPDATE yl_missing_table SET a = 1' : $query;
        $suppress = $wpdb->suppress_errors( true );
        add_filter( 'query', $break );
        $this->move( $order, 'failed' );
        remove_filter( 'query', $break );
        $wpdb->suppress_errors( $suppress );
        wp_cache_flush();

        $this->assertSame( 1000, $this->balance() );
        $this->assertSame( $staged, PendingPoints::unreleased( wc_get_order( $order->get_id() ) ) );
    }

    public function test_a_hook_that_fires_twice_for_one_attempt_debits_once() {
        $order = $this->order_for( true, true );
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        $this->move( $order, 'pending' );

        $this->assertSame( Outcome::REDEEMED, $this->attempt( $order )->get_status() );
        $this->assertSame( Outcome::DUPLICATE, $this->attempt( $order )->get_status() );

        $this->assertSame( 400, $this->balance() );
    }

    public function test_an_order_that_failed_before_the_update_is_paid_without_a_second_debit() {
        $order = $this->order_for( true, false );
        $this->attempt( $order );
        $this->fail_as_before_the_update( $order );

        $this->assertSame( Outcome::DUPLICATE, $this->attempt( $order )->get_status() );
        $this->move( $order, 'processing' );

        $this->assertSame( [ -500 ], $this->moves( $order ) );
        $this->assertSame( 500, $this->balance() );
    }

    public function test_a_late_payment_takes_the_points_again() {
        $order = $this->order_for( true, false );
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        $this->assertStringContainsString( 'Restored 500 redeemed points', $this->notes( $order ) );

        $this->move( $order, 'processing' );

        $this->assertSame( [ -500, 500, -500 ], $this->moves( $order ) );
        $this->assertSame( 500, $this->balance() );
        $this->move( $order, 'completed' );
        $this->assertSame( [ -500, 500, -500 ], $this->moves( $order ) );
    }

    public function test_a_late_payment_after_pending_takes_the_points_again() {
        $order = $this->order_for( true, false );
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        $this->move( $order, 'pending' );

        $this->move( $order, 'on-hold' );

        $this->assertSame( 500, $this->balance() );
    }

    public function test_a_late_payment_with_a_short_balance_leaves_the_merchant_a_note() {
        $order = $this->order_for( true, false );
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        $this->spend_elsewhere( 800 );

        $this->move( $order, 'processing' );

        $this->assertSame( 200, $this->balance() );
        $this->assertStringContainsString( 'balance is too low', $this->notes( $order ) );
    }

    public function test_a_late_payment_of_an_order_whose_discount_was_removed_takes_nothing() {
        $order = $this->order_for( true, false );
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        $saved = wc_get_order( $order->get_id() );
        $saved->remove_coupon( $this->flexible()->get_coupon_code() );

        $this->move( $order, 'processing' );

        $this->assertSame( 1000, $this->balance() );
        $this->assertStringNotContainsString( 'balance is too low', $this->notes( $order ) );
    }

    public function test_an_order_cancelled_and_restored_three_times_moves_the_points_each_time() {
        $order = $this->order_for( true, true );
        $this->attempt( $order );
        $this->move( $order, 'processing' );

        for ( $cycle = 1; $cycle <= 3; $cycle++ ) {
            $this->move( $order, 'cancelled' );
            $this->assertSame( 1000, $this->balance() );
            $this->move( $order, 'processing' );
            $this->assertSame( 400, $this->balance() );
        }
    }

    public function test_refunding_a_retried_order_returns_the_points_once() {
        $order = $this->order_for( true, false );

        for ( $attempt = 1; $attempt <= 2; $attempt++ ) {
            $this->attempt( $order );
            $this->move( $order, 'failed' );
            $this->move( $order, 'pending' );
        }

        $this->attempt( $order );
        $this->move( $order, 'processing' );
        $total = (float) wc_get_order( $order->get_id() )->get_total();

        foreach ( [ $total / 2, $total / 2 ] as $amount ) {
            $this->refund( $order, $amount );
        }

        $this->assertSame( 1000, $this->balance() );
        $this->assertSame( Redemption::STATUS_REFUNDED, $this->redemptions( $order )[0]->get_status() );
    }

    public function test_a_retry_with_new_points_replaces_the_row_and_the_order_meta() {
        $order = $this->order_for( true, false );
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        $saved = wc_get_order( $order->get_id() );

        foreach ( $saved->get_items( 'coupon' ) as $line ) {
            $line->set_discount( 3 );
            $line->save();
        }

        $this->attempt( $saved );

        $this->assertSame( 700, $this->balance() );
        $this->assertSame( 300, $this->redemptions( $order )[0]->get_points() );
        $this->assertSame( 300, (int) wc_get_order( $order->get_id() )->get_meta( '_yayloyalty_points_redeemed' ) );
    }

    public function test_the_dashboard_counts_what_stayed_spent() {
        $order = $this->order_for( true, false );

        for ( $decline = 1; $decline <= 3; $decline++ ) {
            $this->attempt( $order );
            $this->move( $order, 'failed' );
        }

        $this->attempt( $order );
        $from = Dates::offset( -3600 );
        $to   = Dates::offset( 3600 );
        $repo = new DashboardRepository();

        $this->assertSame( 500, $repo->sum_redeemed( $from, $to ) );
        $this->assertSame( 500, (int) array_sum( array_column( $repo->daily_points( $from, $to, 0 ), 'redeemed' ) ) );

        // Yesterday's debit, today's return.
        $this->shift_redeems_a_day_back();
        $this->move( $order, 'failed' );
        $this->assertSame( 0, $repo->sum_redeemed( $from, $to ) );
        $this->assertSame( 0, (int) array_sum( array_column( $repo->daily_points( $from, $to, 0 ), 'redeemed' ) ) );
    }

    public function test_an_order_moved_to_another_customer_debits_them_once() {
        $order = $this->order_for( true, false );
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        $other = self::factory()->user->create();
        $this->ledger()->adjust( $other, 2000, 'test', 1 );
        $saved = wc_get_order( $order->get_id() );
        $saved->set_customer_id( $other );
        $saved->save();

        $this->assertSame( Outcome::REDEEMED, $this->attempt( $order )->get_status() );
        $this->assertSame( Outcome::DUPLICATE, $this->attempt( $order )->get_status() );

        $this->assertSame( [ -500, 500, -500 ], $this->moves( $order ) );
        $this->assertSame( 1000, $this->balance() );
    }

    public function test_the_redemption_rate_leaves_out_an_order_paid_without_its_points() {
        $kept    = $this->order_for( false, true );
        $dropped = $this->order_for( true, false );

        foreach ( [ $kept, $dropped ] as $order ) {
            $this->attempt( $order );
        }

        $this->move( $dropped, 'failed' );
        wc_get_order( $dropped->get_id() )->remove_coupon( $this->flexible()->get_coupon_code() );
        $this->move( $dropped, 'processing' );
        $this->move( $kept, 'processing' );

        $this->assertSame( 1, ( new DashboardRepository() )->paid_orders_with_redemption( time() - HOUR_IN_SECONDS, time() + HOUR_IN_SECONDS ) );
    }

    public function test_a_failed_order_keeps_its_reward_when_the_rest_api_saves_it_as_paid() {
        $order = $this->order_for( false, true );
        $code  = $order->get_coupon_codes()[0];
        $this->attempt( $order );
        $this->move( $order, 'failed' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $request = new \WP_REST_Request( 'PUT', '/wc/v3/orders/' . $order->get_id() );
        $request->set_body_params(
            [
                'status'       => 'processing',
                'coupon_lines' => [ [ 'code' => $code ] ],
            ]
        );

        $response = rest_get_server()->dispatch( $request );

        $this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
        $this->assertSame( [ $code ], wc_get_order( $order->get_id() )->get_coupon_codes() );
        $this->assertSame( 900, $this->balance() );
    }

    private function order_for( bool $has_flexible, bool $has_reward ): \WC_Order {
        $discounts = [];

        if ( $has_reward ) {
            $discounts[ $this->five_off()->get_coupon_code() ] = 5.0;
        }

        if ( $has_flexible ) {
            $discounts[ $this->flexible()->get_coupon_code() ] = 5.0;
        }

        return $this->discounted_order( $discounts );
    }

    private function shift_redeems_a_day_back(): void {
        global $wpdb;

        $wpdb->query( 'UPDATE `' . esc_sql( \YayLoyalty\Utils\Table::name( 'ledger' ) ) . "` SET created_at = DATE_SUB(created_at, INTERVAL 1 DAY) WHERE type IN ('redeem', 'refund_redeem')" ); // phpcs:ignore WordPress.DB -- tests write the table directly.
    }

    /** Failed without the status hook, so the order keeps its points as the old version left it. */
    private function fail_as_before_the_update( \WC_Order $order ): void {
        remove_all_actions( 'woocommerce_order_status_changed' );
        $this->move( $order, 'failed' );
        $this->assertSame( 500, $this->balance() );
        // WP_UnitTestCase puts the hooks back after the test; the paid step here only needs the commit's answer.
    }
}
