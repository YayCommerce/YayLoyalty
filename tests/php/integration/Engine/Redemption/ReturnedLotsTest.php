<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Expiry\ExpiryPolicy;
use YayLoyalty\Engine\Expiry\ExpiryRunner;
use YayLoyalty\Enums\ExpiryMode;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

require_once __DIR__ . '/DeclinedPaymentTestCase.php';

/**
 * Batch expiry: returned points go back into the lots they were spent from.
 *
 * @group P-26
 */
final class ReturnedLotsTest extends DeclinedPaymentTestCase {

    /** @var string */
    private $soon;

    /** @var string */
    private $later;

    /** Two lots, 300 points then 700, each with its own date. */
    public function set_up() {
        parent::set_up();
        update_option(
            SettingsHelper::OPTION_SETTINGS,
            [
                'expiry' => [
                    'enabled'      => true,
                    'mode'         => ExpiryMode::BATCH,
                    'batch_months' => 12,
                ],
            ]
        );
        $this->assertTrue( ExpiryPolicy::current()->is_batch() );
        update_option( ExpiryRunner::OPTION_APPLIED, ExpiryPolicy::current()->signature(), false );

        $this->soon  = Dates::offset( 10 * DAY_IN_SECONDS );
        $this->later = Dates::offset( 90 * DAY_IN_SECONDS );
        $this->ledger()->adjust( $this->user_id, -700, 'test', 1, false );
        $this->ledger()->adjust( $this->user_id, 700, 'test', 1 );
        $ids = array_column( $this->lots(), 'id' );
        $this->set_expiry( $ids[0], $this->soon );
        $this->set_expiry( $ids[1], $this->later );
    }

    /** @return array<string, array{0: string}> */
    public function returning_statuses(): array {
        return [
            'declined'  => [ 'failed' ],
            'cancelled' => [ 'cancelled' ],
        ];
    }

    /** @dataProvider returning_statuses */
    public function test_points_go_back_to_the_lots_they_came_from( string $status ) {
        $order = $this->order_of_500();

        for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
            $this->attempt( $order );
            $this->assert_lots( [ 0, 500 ] );
            $this->move( $order, $status );
            $this->assert_lots( [ 300, 700 ] );
            $this->move( $order, 'pending' );

            // Restoring a cancelled order debits at once; a failed one waits for the next attempt.
            $this->assert_lots( 'cancelled' === $status ? [ 0, 500 ] : [ 300, 700 ] );
        }
    }

    public function test_two_part_refunds_fill_the_lots_back_up() {
        $order = $this->order_of_500();
        $this->attempt( $order );
        $this->move( $order, 'processing' );
        $half = (float) wc_get_order( $order->get_id() )->get_total() / 2;

        $this->refund( $order, $half );
        $this->assert_lots( [ 50, 700 ] );
        $this->refund( $order, $half );
        $this->assert_lots( [ 300, 700 ] );
    }

    public function test_points_whose_date_passed_expire_at_the_next_run() {
        $order = $this->order_of_500();
        $this->attempt( $order );
        $this->set_expiry( (int) $this->lots()[0]['id'], Dates::offset( -DAY_IN_SECONDS ) );
        $this->move( $order, 'failed' );
        $this->assertSame( 1000, $this->balance() );

        ( new ExpiryRunner() )->run();

        $this->assertSame( 700, $this->balance() );
        $this->assertSame( [ 0, 700 ], array_map( 'intval', array_column( $this->lots(), 'remaining' ) ) );
    }

    public function test_a_lot_older_than_batch_expiry_gets_a_date_when_its_points_return() {
        $order = $this->order_of_500();
        $this->attempt( $order );
        $this->set_expiry( (int) $this->lots()[0]['id'], null );

        $this->move( $order, 'failed' );

        $this->assertGreaterThan( Dates::offset( 29 * DAY_IN_SECONDS ), $this->lots()[0]['expires_at'] );
    }

    public function test_a_spent_lot_follows_a_longer_batch_window() {
        $order = $this->discounted_order( [ $this->flexible()->get_coupon_code() => 5.0 ] );
        $this->attempt( $order );
        $settings                           = get_option( SettingsHelper::OPTION_SETTINGS );
        $settings['expiry']['batch_months'] = 24;
        update_option( SettingsHelper::OPTION_SETTINGS, $settings );
        ( new ExpiryRunner() )->run();

        $this->move( $order, 'failed' );

        $this->assertSame( [ '300', '700' ], array_column( $this->lots(), 'remaining' ) );
        $this->assertGreaterThan( Dates::offset( 700 * DAY_IN_SECONDS ), $this->lots()[0]['expires_at'] );
    }

    private function order_of_500(): \WC_Order {
        return $this->discounted_order( [ $this->flexible()->get_coupon_code() => 5.0 ] );
    }

    private function refund( \WC_Order $order, float $amount ): void {
        wc_create_refund(
            [
                'order_id' => $order->get_id(),
                'amount'   => $amount,
            ]
        );
    }

    /** @param int[] $remaining Per lot; there are never more than the two. */
    private function assert_lots( array $remaining ): void {
        $lots = $this->lots();
        $this->assertSame( $remaining, array_map( 'intval', array_column( $lots, 'remaining' ) ) );
        $this->assertSame( [ $this->soon, $this->later ], array_column( $lots, 'expires_at' ) );
        $this->assertSame( $this->balance(), array_sum( $remaining ) );
    }

    /** @return array<int, array<string, string>> */
    private function lots(): array {
        global $wpdb;

        return $wpdb->get_results( $wpdb->prepare( 'SELECT id, remaining, expires_at FROM `' . esc_sql( Table::name( 'lots' ) ) . '` WHERE user_id = %d ORDER BY id', $this->user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB -- tests read the table directly.
    }

    private function set_expiry( int $lot_id, ?string $expires_at ): void {
        global $wpdb;

        $wpdb->update( Table::name( 'lots' ), [ 'expires_at' => $expires_at ], [ 'id' => $lot_id ] ); // phpcs:ignore WordPress.DB -- tests write the table directly.
    }
}
