<?php
namespace YayTests\Integration\Pro\Referrals;

use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Pro\Enums\ReferralStatus;
use YayLoyalty\Pro\Referrals\ReferralPayout;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Repositories\LedgerRepository;

require_once __DIR__ . '/ReferralTestCase.php';

/**
 * A refund during the hold rejects the referral only when it leaves the order below the minimum, and moves no points;
 * a full refund after payout claws them back and reverses it.
 *
 * @group P-4
 */
final class ReferralReversalTest extends ReferralTestCase {

	/** @group P-37 */
	public function test_a_refund_below_the_minimum_rejects_and_writes_no_referral_row() {
		$order_id = $this->complete_order( 60.0, 'friend@example.test' );

		wc_create_refund(
			[
				'order_id' => $order_id,
				'amount'   => 10.01,
			]
		);

		$this->assertSame( ReferralStatus::REJECTED, $this->referral()->get_status() );
		$this->assertSame( ReferralRejectReason::REFUNDED_DURING_HOLD, $this->referral()->to_array()['reject_reason'] );
		$this->assertSame( [], $this->referral_rows( $order_id ) );
	}

	/** @group P-30 */
	public function test_a_first_order_fully_refunded_before_completion_does_not_qualify() {
		$order_id = $this->complete_order( 60.0, 'friend@example.test', 'processing' );
		wc_create_refund(
			[
				'order_id' => $order_id,
				'amount'   => 60,
			]
		);
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( ReferralStatus::REJECTED, $this->referral()->get_status() );
		$this->assertSame( ReferralRejectReason::NOT_QUALIFYING, $this->referral()->to_array()['reject_reason'] );
	}

	public function test_a_cancel_during_the_hold_rejects() {
		$order_id = $this->complete_order( 60.0, 'friend@example.test' );

		wc_get_order( $order_id )->update_status( 'cancelled' );

		$this->assertSame( ReferralRejectReason::REFUNDED_DURING_HOLD, $this->referral()->to_array()['reject_reason'] );
	}

	public function test_a_full_refund_after_payout_claws_back_and_reverses() {
		$order_id = $this->complete_order( 60.0, 'friend@example.test' );
		$before   = $this->balance( $this->advocate_id );
		( new ReferralPayout( new ReferralRepository() ) )->pay( $this->referral() );

		$order = wc_get_order( $order_id );
		wc_create_refund(
			[
				'order_id'   => $order_id,
				'amount'     => $order->get_total(),
				'line_items' => [],
			]
		);

		$this->assertSame( ReferralStatus::REVERSED, $this->referral()->get_status() );
		$this->assertSame( $before, $this->balance( $this->advocate_id ) );
	}

	/** @group P-37 */
	public function test_small_refunds_keep_the_hold_and_the_advocate_is_paid_in_full() {
		$order_id = $this->held_order( [ 100, 100 ], [ 'shipping' => 5 ] );
		$until    = $this->referral()->get_hold_until();
		$before   = $this->balance( $this->advocate_id );

		$this->refund( $order_id, [ 'shipping' => 5 ] );
		$this->refund( $order_id, [ 0 => 100 ] );

		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
		$this->assertSame( $until, $this->referral()->get_hold_until() );

		$this->assertSame( ReferralStatus::REWARDED, $this->pay() );
		$this->assertSame( $before + 1000, $this->balance( $this->advocate_id ) );
	}

	/** @group P-37 */
	public function test_refunds_that_add_up_to_below_the_minimum_reject_on_the_last_one() {
		$order_id = $this->held_order( [ 60 ] );

		$this->refund( $order_id, [ 0 => 10 ] );
		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status(), 'Exactly the minimum is left.' );

		$this->refund( $order_id, [ 0 => 1 ] );
		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/**
	 * @group P-37
	 * @testWith [[59], "on_hold"]
	 *           [[60], "rejected"]
	 *           [{"0": 60, "shipping": 5}, "rejected"]
	 */
	public function test_without_a_minimum_only_a_refund_of_every_product_rejects( array $lines, string $status ) {
		$this->refer_again( [ 'min_order' => '0' ] );
		$order_id = $this->held_order( [ 60 ], [ 'shipping' => 5 ] );

		$this->refund( $order_id, $lines );

		$this->assertSame( $status, $this->referral()->get_status() );
	}

	/**
	 * @group P-37
	 * @testWith ["no", "trash"]
	 *           ["yes", "trash"]
	 *           ["yes", "refunded"]
	 */
	public function test_an_order_trashed_or_marked_refunded_rejects_on_both_storages( string $order_tables, string $to ) {
		add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', static fn() => $order_tables );
		$order_id = $this->held_order( [ 60 ] );
		$order    = wc_get_order( $order_id );

		'trash' === $to ? $order->delete( false ) : $order->update_status( $to );

		$this->assertSame( $to, wc_get_order( $order_id )->get_status() );
		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/**
	 * @group P-37
	 * @testWith [{"0": 11}]
	 *           [{"0": 60}]
	 */
	public function test_an_order_refunded_too_far_before_it_completes_does_not_qualify( array $lines ) {
		$order_id = $this->held_order( 
			[ 60 ],
			[
				'shipping' => 5,
				'status'   => 'processing',
			]
		);
		$this->refund( $order_id, $lines );

		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assert_rejected( ReferralRejectReason::NOT_QUALIFYING );
	}

	/** @group P-37 */
	public function test_a_discounted_line_keeps_its_share_of_the_price_before_the_discount() {
		$order_id = $this->held_order( [ 100 ], [ 'first_total' => 90 ] );

		$this->refund( $order_id, [ 0 => 45 ] );
		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status(), 'Half of $100 is the minimum.' );

		$this->refund( $order_id, [ 0 => 1 ] );
		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/**
	 * @group P-37
	 * @testWith ["incl", "on_hold"]
	 *           ["excl", "rejected"]
	 */
	public function test_a_lines_tax_counts_when_the_cart_shows_it( string $display, string $status ) {
		update_option( 'woocommerce_tax_display_cart', $display );
		$order_id = $this->held_order( [ 100 ], [ 'first_tax' => 20 ] );

		// $42 and $8.40 of tax are left.
		$this->refund( $order_id, [ 0 => 58 ], 11.6 );

		$this->assertSame( $status, $this->referral()->get_status() );
	}

	/**
	 * @group P-37
	 * @testWith [45, 9, 0, 9, "rejected"]
	 *           [100, 20, 60, 0, "on_hold"]
	 */
	public function test_a_refund_of_only_the_price_or_only_the_tax_takes_off_just_that( float $price, float $tax, float $price_back, float $tax_back, string $status ) {
		update_option( 'woocommerce_tax_display_cart', 'incl' );
		$order_id = $this->held_order( [ $price ], [ 'first_tax' => $tax ] );
		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );

		$this->refund( $order_id, [ 0 => $price_back ], $tax_back );

		$this->assertSame( $status, $this->referral()->get_status() );
	}

	/** @group P-37 */
	public function test_lines_that_round_up_to_the_minimum_in_the_cart_qualify() {
		$this->held_order( array_fill( 0, 10, 4.995833 ) );

		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
	}

	/**
	 * One of two units is refunded to the cent, which leaves less than half of the line's amount.
	 *
	 * @group P-37
	 * @testWith [83.33, 83.33, 16.67, 41.67, 8.34]
	 *           [100, 90.01, 0, 45.01, 0]
	 *           [100, 10.01, 0, 5.01, 0]
	 */
	public function test_one_of_two_units_refunded_to_the_cent_keeps_half_of_the_line( float $price, float $total, float $tax, float $price_back, float $tax_back ) {
		update_option( 'woocommerce_tax_display_cart', 'incl' );
		$order_id = $this->held_order(
			[ $price ],
			[
				'first_total' => $total,
				'first_tax'   => $tax,
				'quantity'    => 2,
			]
		);

		$this->refund( $order_id, [ 0 => $price_back ], $tax_back, 1 );

		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
	}

	/** @group P-37 */
	public function test_a_line_refunded_unit_by_unit_leaves_nothing_of_it() {
		$order_id = $this->held_order(
			[ 100, 49.95 ],
			[
				'first_total' => 10.01,
				'quantity'    => 2,
			]
		);

		$this->refund( $order_id, [ 0 => 5.01 ], 0, 1 );
		$this->refund( $order_id, [ 0 => 5.01 ], 0, 1 );

		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/** @group P-37 */
	public function test_a_line_refunded_by_a_unit_then_an_amount_leaves_nothing_of_it() {
		$order_id = $this->held_order(
			[ 100, 49.96 ],
			[
				'first_total' => 10.13,
				'quantity'    => 2,
			]
		);

		$this->refund( $order_id, [ 0 => 5.07 ], 0, 1 );
		$this->refund( $order_id, [ 0 => 5.06 ] );

		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/** @group P-37 */
	public function test_a_units_price_counts_exactly_when_its_tax_is_not_refunded() {
		update_option( 'woocommerce_tax_display_cart', 'excl' );
		$order_id = $this->held_order(
			[ 100 ],
			[
				'first_total' => 90.01,
				'first_tax'   => 9,
				'quantity'    => 2,
			]
		);

		$this->refund( $order_id, [ 0 => 45.01 ], 0, 1 );

		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
	}

	/** @group P-37 */
	public function test_a_line_taxed_at_several_rates_may_round_each_of_them() {
		update_option( 'woocommerce_tax_display_cart', 'incl' );
		$this->refer_again( [ 'min_order' => '52.77' ] );
		$order_id = $this->held_order(
			[ 100 ],
			[
				'first_total' => 90.01,
				'first_tax'   => 5.53,
				'quantity'    => 2,
				'taxes'       => [ 4.01, 1.01, 0.51 ],
			]
		);

		$this->refund( $order_id, [ 0 => 45.01 ], 2.78, 1 );

		// Half of $100 and of $5.53.
		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
	}

	/** @group P-37 */
	public function test_half_a_unit_counts_as_its_exact_part() {
		remove_filter( 'woocommerce_stock_amount', 'intval' );
		add_filter( 'woocommerce_stock_amount', 'floatval' );
		$order_id = $this->held_order( [ 100 ], [ 'first_total' => 90.01 ] );

		$this->refund( $order_id, [ 0 => 45.01 ], 0, 0.5 );

		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
	}

	/** @group P-37 */
	public function test_an_amount_refunded_over_many_lines_gets_no_rounding_back() {
		$order_id = $this->held_order( array_fill( 0, 20, 3 ) );

		wc_create_refund(
			[
				'order_id' => $order_id,
				'amount'   => 10.15,
			]
		);

		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/**
	 * @group P-37
	 * @testWith [60, 1, 10.8, 0]
	 *           [100, 2, 50.9, 1]
	 */
	public function test_a_base_currency_without_decimals_gives_a_foreign_order_no_whole_unit_back( float $price, int $quantity, float $back, int $units_back ) {
		update_option( 'woocommerce_currency', 'JPY' );
		update_option( 'woocommerce_price_num_decimals', 0 );
		add_filter( 'yayloyalty_currency_rate', static fn( $rate, $currency ) => 'USD' === $currency ? 1 / 150 : $rate, 10, 2 );
		$this->refer_again( [ 'min_order' => '7500' ] );
		$order_id = $this->held_order( [ $price ], [ 'quantity' => $quantity ] );

		$this->refund( $order_id, [ 0 => $back ], 0, $units_back );

		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/** @group P-37 */
	public function test_a_payout_keeps_the_refunds_another_award_stored_meanwhile() {
		$order_id = $this->held_order( [ 200 ] );
		$this->refund( $order_id, [ 0 => 50 ] );
		$other = [
			'refunds'  => [ 1 ],
			'kept'     => [ 2 => 3.0 ],
			'kept_tax' => [ 2 => 0.3 ],
		];
		add_filter(
			'yayloyalty_earning_gates',
			static function ( $gates ) use ( $order_id, $other ) {
				$order = new \WC_Order( $order_id );
				$order->update_meta_data( PendingPoints::META_COUNTED_REFUNDS, [ 999 => $other ] );
				$order->save_meta_data();

				return $gates;
			}
		);

		$this->assertSame( ReferralStatus::REWARDED, $this->pay() );

		$this->assertSame( $other, PendingPoints::counted_refunds( wc_get_order( $order_id ), 999 ) );
		$this->assertCount( 2, wc_get_order( $order_id )->get_meta( PendingPoints::META_COUNTED_REFUNDS ) );
	}

	/** @group P-37 */
	public function test_an_order_cached_before_the_payout_commits_is_dropped() {
		$order_id = $this->held_order( [ 200 ] );
		$this->refund( $order_id, [ 0 => 50 ] );
		$stale = get_post_meta( $order_id );

		Transaction::run(
			function () use ( $order_id, $stale ) {
				$this->pay();
				wp_cache_set( $order_id, $stale, 'post_meta' );
			}
		);

		$this->assertNotSame( '', get_post_meta( $order_id, PendingPoints::META_COUNTED_REFUNDS, true ) );
	}

	/** @group P-37 */
	public function test_a_payout_that_runs_before_the_refunds_check_rejects() {
		$order_id = $this->held_order( [ 200 ] );
		$before   = $this->balance( $this->advocate_id );
		$status   = null;
		add_action(
			'woocommerce_order_refunded',
			function () use ( &$status ) {
				$status = $this->pay();
			},
			1
		);

		$this->refund( $order_id, [ 0 => 160 ] );

		$this->assertSame( ReferralStatus::REJECTED, $status );
		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
		$this->assertSame( $before, $this->balance( $this->advocate_id ) );
	}

	/** @group P-37 */
	public function test_another_currency_is_compared_at_the_orders_rate() {
		add_filter( 'yayloyalty_currency_rate', static fn( $rate, $currency ) => 'EUR' === $currency ? 2.0 : $rate, 10, 2 );
		$order_id = $this->held_order( [ 120 ], [ 'currency' => 'EUR' ] );

		$this->refund( $order_id, [ 0 => 20 ] );
		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status(), 'EUR 100 is $50.' );

		$this->refund( $order_id, [ 0 => 2 ] );
		$this->assert_rejected( ReferralRejectReason::REFUNDED_DURING_HOLD );
	}

	/** @group P-37 */
	public function test_a_refund_after_the_payout_takes_back_only_its_own_share() {
		$order_id = $this->held_order( [ 200 ] );
		$before   = $this->balance( $this->advocate_id );
		$this->refund( $order_id, [ 0 => 50 ] );
		$earned = wc_get_order( $order_id )->get_meta( PendingPoints::META_EARNED );
		$this->pay();

		$this->refund( $order_id, [ 0 => 10 ] );

		$this->assertSame( $before + 1000 - 66, $this->balance( $this->advocate_id ), '$10 of the $150 left at the payout.' );
		$this->assertSame( $earned, wc_get_order( $order_id )->get_meta( PendingPoints::META_EARNED ) );

		$this->refund( $order_id, [ 0 => 140 ] );

		$this->assertSame( $before, $this->balance( $this->advocate_id ) );
		$this->assertSame( ReferralStatus::REVERSED, $this->referral()->get_status() );
	}

	/** @group P-37 */
	public function test_a_payout_with_no_refund_before_it_stores_nothing() {
		$order_id = $this->held_order( [ 60 ] );

		$this->pay();

		$this->assertSame( '', wc_get_order( $order_id )->get_meta( PendingPoints::META_COUNTED_REFUNDS ) );
	}

	private function assert_rejected( string $reason ): void {
		$this->assertSame( ReferralStatus::REJECTED, $this->referral()->get_status() );
		$this->assertSame( $reason, $this->referral()->to_array()['reject_reason'] );
	}

	private function pay(): string {
		return ( new ReferralPayout( new ReferralRepository() ) )->pay( $this->referral() );
	}

	/**
	 * The friend's first order: one line per price, the first sold for `first_total` with `first_tax`, plus `shipping`.
	 *
	 * @param float[]              $prices
	 * @param array<string, mixed> $args
	 */
	private function held_order( array $prices, array $args = [] ): int {
		$args += [
			'shipping'    => 0,
			'status'      => 'completed',
			'first_total' => $prices[0],
			'first_tax'   => 0,
			'quantity'    => 1,
			'taxes'       => [],
			'currency'    => 'USD',
		];

		$order = wc_create_order( [ 'customer_id' => $this->friend_id ] );

		foreach ( $prices as $i => $price ) {
			$product = new \WC_Product_Simple();
			$product->set_regular_price( (string) $price );
			$product->save();

			$item = new \WC_Order_Item_Product();
			$item->set_product( $product );
			$item->set_quantity( $args['quantity'] );
			$item->set_subtotal( (string) $price );
			$item->set_total( (string) ( 0 === $i ? $args['first_total'] : $price ) );

			if ( 0 === $i && $args['first_tax'] > 0 ) {
				$taxes = [] === $args['taxes'] ? [ 1 => $args['first_tax'] ] : $args['taxes'];
				$item->set_taxes(
					[
						'total'    => $taxes,
						'subtotal' => $taxes,
					]
				);
			}

			$order->add_item( $item );
		}

		if ( $args['shipping'] > 0 ) {
			$rate = new \WC_Order_Item_Shipping();
			$rate->set_total( (string) $args['shipping'] );
			$order->add_item( $rate );
		}

		$order->set_currency( $args['currency'] );
		$order->set_billing_email( 'friend@example.test' );
		$order->set_date_created( time() - MINUTE_IN_SECONDS );
		$order->set_cart_tax( (string) $args['first_tax'] );
		$order->set_total( (string) ( $args['first_total'] + array_sum( array_slice( $prices, 1 ) ) + $args['shipping'] + $args['first_tax'] ) );
		$order->save();
		$order->update_status( $args['status'] );

		return (int) $order->get_id();
	}

	/**
	 * Refunds part of lines, as the order screen does: by the line's position, or "shipping".
	 *
	 * @param array<int|string, float> $lines
	 */
	private function refund( int $order_id, array $lines, float $tax = 0, float $quantity = 0 ): void {
		$order    = wc_get_order( $order_id );
		$products = array_keys( $order->get_items() );
		$items    = [];

		foreach ( $lines as $line => $amount ) {
			$item_id           = 'shipping' === $line ? array_key_first( $order->get_items( 'shipping' ) ) : $products[ $line ];
			$items[ $item_id ] = [
				'qty'          => $quantity,
				'refund_total' => $amount,
				'refund_tax'   => $tax > 0 ? [ 1 => $tax ] : [],
			];
		}

		$refund = wc_create_refund(
			[
				'order_id'   => $order_id,
				'amount'     => array_sum( $lines ) + $tax,
				'line_items' => $items,
			]
		);
		$this->assertNotWPError( $refund );
	}

	/** @return array<int, mixed> The order's referral rows. */
	private function referral_rows( int $order_id ): array {
		return array_values( array_filter( ( new LedgerRepository() )->earn_rows_for_order( $order_id ), static fn( $row ): bool => LedgerSource::REFERRAL === $row->get_source() ) );
	}
}
