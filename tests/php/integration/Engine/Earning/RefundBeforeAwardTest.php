<?php
namespace YayTests\Integration\Engine\Earning;

use WP_UnitTestCase;
use YayLoyalty\Engine\Admin\OrderMissingPoints;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;

/**
 * An order refunded before it completes earns on what the shopper kept, in one row, and a later refund takes only its own share.
 * The seeded purchase campaign pays 1 point per $1.
 *
 * @group P-30
 */
final class RefundBeforeAwardTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	/** @var int[] Ledger rows the Points earned email was asked to report. */
	private $emailed = [];

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'max_points_per_day' => null ] );
		// As staff, so creating the customer earns no signup points.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		$this->emailed = [];
		add_action(
			Emails::POINTS_EARNED_ACTION,
			function ( $entry_id ): void {
				$this->emailed[] = (int) $entry_id;
			}
		);
	}

	public function test_a_refund_before_completion_leaves_one_row_note_and_email_of_what_was_kept() {
		$order = $this->order( [ 60, 40 ] );
		$this->refund( $order, [ 1 => 40 ] );
		$this->complete( $order );

		$this->assertSame( [ 60 ], $this->rows( $order ) );
		$this->assertSame( 60, $this->balance() );
		$this->assertSame( 60, (int) wc_get_order( $order->get_id() )->get_meta( PendingPoints::META_EARNED ) );
		$this->assertCount( 1, preg_grep( '/^Earned 60 points/', $this->notes( $order ) ) );
		$this->assertSame( [], preg_grep( '/^Reversed/', $this->notes( $order ) ) );
		$this->assertCount( 1, $this->emailed );
		$this->assertStringContainsString( 'You earned 60 ', $this->email_subject( $this->emailed[0] ) );
	}

	/** @dataProvider earlier_refunds */
	public function test_the_kept_amount( array $lines, array $refunds, array $config, float $shipping, float $tax_rate, int $expected ) {
		$this->configure( $config );
		$order = $this->order( $lines, $shipping, $tax_rate );

		foreach ( $refunds as list( $by_line, $amount ) ) {
			$this->refund( $order, $by_line, $amount );
		}

		$this->complete( $order );

		$this->assertSame( [ $expected ], $this->rows( $order ) );
	}

	/** Lines, refunds as [ line index => amount, whole amount or null for the lines' sum ], campaign config, shipping, tax rate, points. */
	public static function earlier_refunds(): array {
		return [
			'part of a line'                          => [ [ 100 ], [ [ [ 0 => 40 ], null ] ], [], 0, 0, 60 ],
			'an amount only'                          => [ [ 100 ], [ [ [], 40 ] ], [], 0, 0, 60 ],
			'an amount only, over two lines'          => [ [ 70, 30 ], [ [ [], 40 ] ], [], 0, 0, 60 ],
			'an amount only, shipping takes a share'  => [ [ 100 ], [ [ [], 44 ] ], [], 10, 0, 60 ],
			'a line, then an amount off the rest'     => [ [ 60, 40 ], [ [ [ 1 => 40 ], null ], [ [], 30 ] ], [], 0, 0, 30 ],
			'one refund naming a line and more'       => [ [ 60, 40 ], [ [ [ 1 => 40 ], 70 ] ], [], 0, 0, 30 ],
			'an amount only, tax takes a share'       => [ [ 100 ], [ [ [], 44 ] ], [], 0, 10, 60 ],
			'a campaign that earns on tax'            => [ [ 100 ], [ [ [], 44 ] ], [ 'include_tax' => true ], 0, 10, 66 ],
			'under the minimum once refunded'         => [ [ 100 ], [ [ [ 0 => 40 ], null ] ], [ 'min_subtotal' => 80 ], 0, 0, 60 ],
			'a cap reached by what is left'           => [ [ 100 ], [ [ [ 0 => 40 ], null ] ], [ 'max_points_per_order' => 50 ], 0, 0, 50 ],
			'more on a line than it is worth'         => [ [ 60, 40 ], [ [ [ 0 => 70 ], null ] ], [], 0, 0, 30 ],
			'two refunds of one line'                 => [ [ 100 ], [ [ [ 0 => 25 ], null ], [ [ 0 => 15 ], null ] ], [], 0, 0, 60 ],
		];
	}

	public function test_a_refund_of_an_excluded_product_takes_nothing_off() {
		$order   = $this->order( [ 60, 40 ] );
		$product = array_values( $order->get_items() )[1]->get_product_id();
		$this->configure( [ 'excluded_product_ids' => [ $product ] ] );
		$this->refund( $order, [ 1 => 40 ] );
		$this->complete( $order );

		$this->assertSame( [ 60 ], $this->rows( $order ) );
	}

	/** $20 entered on $10 of shipping: the other $10 comes off the $100 of products. */
	public function test_more_refunded_on_shipping_than_it_cost_comes_off_the_products() {
		$order    = $this->order( [ 100 ], 10 );
		$shipping = (int) key( $order->get_items( 'shipping' ) );
		wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => 20, 'line_items' => [ $shipping => [ 'qty' => 0, 'refund_total' => 20 ] ] ] );
		$this->complete( $order );

		$this->assertSame( [ 90 ], $this->rows( $order ) );
	}

	/** Tax kept to fractions of a cent leaves the refund's rounded amount half a cent above its lines: no refund of the other line. */
	public function test_a_rounded_refund_amount_takes_nothing_off_the_other_lines() {
		update_option( 'woocommerce_tax_round_at_subtotal', 'yes' );
		$order = $this->order( [ 50, 10 ], 0, 8.25 );
		$ids   = array_keys( $order->get_items() );
		$order->set_total( '64.95' );
		$order->save();

		$refund = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => 10.83, 'line_items' => [ $ids[1] => [ 'qty' => 1, 'refund_total' => 10, 'refund_tax' => [ 1 => 0.825 ] ] ] ] );
		$line   = array_values( $refund->get_items() )[0];
		$this->assertSame( -0.825, (float) $line->get_total_tax() );
		$this->complete( $order );

		$this->assertSame( [ 50 ], $this->rows( $order ) );
	}

	/** @dataProvider trade_ins */
	public function test_a_negative_line_lowers_what_the_order_earns( ?float $refunded, int $expected ) {
		$order = $this->trade_in_order( 20 );

		if ( null !== $refunded ) {
			$this->refund( $order, [], $refunded );
		}

		$this->complete( $order );

		$this->assertSame( [ $expected ], $this->rows( $order ) );
	}

	public static function trade_ins(): array {
		return [ 'no refund' => [ null, 80 ], 'half refunded as an amount' => [ 40, 40 ] ];
	}

	/** $50 of the product less the $20 trade-in handed back: the shopper keeps $50, whenever it is refunded. */
	public function test_a_refunded_trade_in_is_not_read_as_more_refunded() {
		$later = $this->trade_in_order( 20 );
		$this->complete( $later );
		$this->assertSame( 80, $this->balance() );
		$this->refund( $later, [ 0 => 50, 1 => -20 ] );
		$this->assertSame( 50, $this->balance() );

		$earlier = $this->trade_in_order( 20 );
		$this->refund( $earlier, [ 0 => 50, 1 => -20 ] );
		$this->complete( $earlier );
		$this->assertSame( [ 50 ], $this->rows( $earlier ) );
	}

	/** $60 of the product is kept and the campaign leaves the -$60 trade-in out, so 60 points are missing. */
	public function test_a_trade_in_does_not_hide_a_kept_product_from_missing_points() {
		$order = $this->trade_in_order( 60, 30 );
		$this->configure( [ 'excluded_product_ids' => [ array_values( $order->get_items() )[1]->get_product_id() ] ] );
		$this->refund( $order, [ 0 => 40 ] );
		$this->complete_while_paused( $order );

		$this->assertTrue( EarningService::is_missing_points( wc_get_order( $order->get_id() ), new LedgerRepository() ) );
		$this->assertStringContainsString( 'yayloyalty-missing-badge', $this->list_cell( $order ) );
		$this->assertSame( 60, EarningService::build()->suggest_for_order( wc_get_order( $order->get_id() ) )->get_points() );
	}

	/**
	 * $60 plus $6 tax and $40 untaxed, with $30 and $20 of tax refunded on the first: $16 of it is left, the second is whole.
	 *
	 * @dataProvider lines_left_out
	 */
	public function test_more_tax_refunded_than_a_line_had_comes_off_that_line( int $excluded, int $expected ) {
		$order = $this->order( [ 60, 40 ] );
		$items = array_values( $order->get_items() );
		$this->configure( [ 'excluded_product_ids' => [ $items[ $excluded ]->get_product_id() ] ] );
		$items[0]->set_taxes( [ 'total' => [ 1 => 6 ], 'subtotal' => [ 1 => 6 ] ] );
		$items[0]->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_total( '106' );
		$order->save();

		wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => 50, 'line_items' => [ $items[0]->get_id() => [ 'qty' => 0, 'refund_total' => 30, 'refund_tax' => [ 1 => 20 ] ] ] ] );
		$this->complete( $order );

		$this->assertSame( [ $expected ], $this->rows( $order ) );
	}

	public static function lines_left_out(): array {
		return [ 'the refunded line' => [ 0, 40 ], 'the other line' => [ 1, 16 ] ];
	}

	/** A $100 line with a $10 discount fee: $36 refunded as $40 of the line less $4 of the fee, then $27 of the $54 left. */
	public function test_a_refunded_discount_fee_is_not_read_as_more_refunded() {
		$order = $this->order( [ 100 ] );
		$fee   = new \WC_Order_Item_Fee();
		$fee->set_total( '-10' );
		$order->add_item( $fee );
		$order->set_total( '90' );
		$order->save();

		$line = (int) key( $order->get_items() );
		$fees = (int) key( $order->get_items( 'fee' ) );
		wc_create_refund(
			[
				'order_id'   => $order->get_id(),
				'amount'     => 36,
				'line_items' => [
					$line => [ 'qty' => 0, 'refund_total' => 40 ],
					$fees => [ 'qty' => 0, 'refund_total' => -4 ],
				],
			]
		);
		$this->refund( $order, [], 27 );
		$this->complete( $order );

		$this->assertSame( [ 30 ], $this->rows( $order ) );
	}

	public function test_a_later_refund_takes_only_its_own_share() {
		$order = $this->order( [ 100 ] );
		$this->refund( $order, [ 0 => 40 ] );
		$this->complete( $order );

		$later = $this->refund( $order, [ 0 => 30 ] );
		$this->assertSame( 30, $this->balance() );

		$this->delete_refund( $later, $order );
		$this->assertSame( 60, $this->balance() );

		$this->refund( $order, [ 0 => 60 ] );
		$this->assertSame( 0, $this->balance() );
	}

	public function test_a_later_refund_after_an_amount_only_takes_only_its_own_share() {
		$order = $this->order( [ 70, 30 ] );
		$this->refund( $order, [], 40 );
		$this->complete( $order );
		$this->assertSame( 60, $this->balance() );

		// $30 named of the $60 left: half of the 60 points.
		$this->refund( $order, [ 1 => 30 ] );
		$this->assertSame( 30, $this->balance() );
	}

	public function test_deleting_a_refund_the_award_counted_gives_nothing_back() {
		$order  = $this->order( [ 100 ] );
		$refund = $this->refund( $order, [ 0 => 40 ] );
		$this->complete( $order );

		$this->delete_refund( $refund, $order );
		$this->assertSame( 60, $this->balance() );

		// Entered again: the shopper keeps the $60 the points were worked out on.
		$this->refund( $order, [ 0 => 40 ] );
		$this->assertSame( 60, $this->balance() );

		$this->refund( $order, [ 0 => 30 ] );
		$this->assertSame( 30, $this->balance() );
	}

	public function test_an_order_fully_refunded_before_completion_earns_nothing() {
		$order = $this->order( [ 100 ] );
		$this->refund( $order, [ 0 => 100 ] );
		$this->complete( $order );

		$this->assertSame( [], $this->rows( $order ) );
		$this->assertSame( [], $this->emailed );
		$this->assertSame( [ 'No points earned: the order was fully refunded.' ], array_values( preg_grep( '/points/', $this->notes( $order ) ) ) );
		$this->assertStringNotContainsString( 'yayloyalty-missing-badge', $this->list_cell( $order ) );
		$this->assertFalse( EarningService::is_missing_points( wc_get_order( $order->get_id() ), new LedgerRepository() ) );
	}

	public function test_an_order_refunded_after_it_earned_and_completed_again_says_it_was_reversed() {
		$order = $this->order( [ 100 ] );
		$this->complete( $order );
		$this->refund( $order, [ 0 => 100 ] );
		$this->complete( $order );

		$this->assertSame( 0, $this->balance() );
		$this->assertSame( [], preg_grep( '/fully refunded/', $this->notes( $order ) ) );
		$this->assertCount( 1, preg_grep( '/reversed earlier/', $this->notes( $order ) ) );
	}

	/** @dataProvider free_orders */
	public function test_a_free_order_is_not_fully_refunded( bool $restocked ) {
		$order = $this->order( [ 0 ] );

		if ( $restocked ) {
			$this->refund( $order, [ 0 => 0 ] );
		}

		$this->complete( $order );

		$this->assertSame( [], preg_grep( '/fully refunded/', $this->notes( $order ) ) );
		$this->assertStringContainsString( 'yayloyalty-missing-badge', $this->list_cell( $order ) );
	}

	public static function free_orders(): array {
		return [ 'never refunded' => [ false ], 'a $0 refund to restock' => [ true ] ];
	}

	/** An order that earned before the update has no record of the refunds it counted, as it counted none. */
	public function test_a_row_with_nothing_remembered_reverses_every_refund() {
		$order = $this->order( [ 100 ] );
		$this->complete( $order );
		$this->assertSame( '', wc_get_order( $order->get_id() )->get_meta( PendingPoints::META_COUNTED_REFUNDS ) );

		$this->refund( $order, [ 0 => 40 ] );
		$this->assertSame( 60, $this->balance() );

		// Names no line, so after completion it takes nothing.
		$this->refund( $order, [], 10 );
		$this->assertSame( 60, $this->balance() );

		$this->refund( $order, [ 0 => 30 ] );
		$this->assertSame( 30, $this->balance() );
	}

	/** @dataProvider refunds_before_a_grant */
	public function test_a_grant_suggests_and_keeps_what_is_left( array $by_line, ?float $amount ) {
		$order = $this->missed_order( [ 100 ], $by_line, $amount );

		$suggested = EarningService::build()->suggest_for_order( $order )->get_points();
		$this->assertSame( 60, $suggested );

		$this->grant( $order, $suggested );
		$this->assertSame( [ 60 ], $this->rows( $order ) );
		$this->assertSame( 60, $this->balance() );

		$later = $this->refund( $order, [ 0 => 30 ] );
		$this->assertSame( 30, $this->balance() );

		$this->delete_refund( $later, $order );
		$this->assertSame( 60, $this->balance() );
	}

	public static function refunds_before_a_grant(): array {
		return [ 'a named line' => [ [ 0 => 40 ], null ], 'an amount only' => [ [], 40 ] ];
	}

	public function test_a_refund_after_a_grant_takes_its_share() {
		$order = $this->missed_order( [ 100 ], [], null );
		$this->grant( $order, 100 );

		$this->refund( $order, [ 0 => 40 ] );
		$this->assertSame( 60, $this->balance() );
	}

	public function test_every_product_refunded_with_shipping_kept_is_not_missing_points() {
		$order  = $this->order( [ 60, 40 ], 10 );
		$refund = $this->refund( $order, [ 0 => 60, 1 => 40 ] );
		$this->complete( $order );

		$this->assertSame( [], $this->rows( $order ) );
		$this->assertSame( [ 'No points earned: every product in the order was refunded.' ], array_values( preg_grep( '/points/', $this->notes( $order ) ) ) );
		$this->assertStringNotContainsString( 'yayloyalty-missing-badge', $this->list_cell( $order ) );
		$this->assertFalse( EarningService::is_missing_points( wc_get_order( $order->get_id() ), new LedgerRepository() ) );

		// Without the refund the products are kept again, so staff can grant their points.
		$this->delete_refund( $refund, $order );
		$this->assertTrue( EarningService::is_missing_points( wc_get_order( $order->get_id() ), new LedgerRepository() ) );
	}

	public function test_an_order_with_a_product_left_still_shows_as_missing() {
		$order = $this->missed_order( [ 60, 40 ], [ 1 => 40 ], null );

		$this->assertStringContainsString( 'yayloyalty-missing-badge', $this->list_cell( $order ) );
		$this->assertTrue( EarningService::is_missing_points( $order, new LedgerRepository() ) );
	}

	/** A completed order that earned nothing because the program was paused, refunded before it completed when a refund is given. */
	private function missed_order( array $prices, array $by_line, ?float $amount ): \WC_Order {
		$order = $this->order( $prices );

		if ( [] !== $by_line || null !== $amount ) {
			$this->refund( $order, $by_line, $amount );
		}

		$this->complete_while_paused( $order );

		return wc_get_order( $order->get_id() );
	}

	private function complete_while_paused( \WC_Order $order ): void {
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->complete( $order );
		SettingsHelper::update_settings( [ 'enabled' => true ] );
		$this->assertSame( [], $this->rows( $order ) );
	}

	/** A $100 product less a trade-in, which is a product line below 0. */
	private function trade_in_order( float $credit, float $shipping = 0 ): \WC_Order {
		$order = $this->order( [ 100, $credit ], $shipping );
		$item  = array_values( $order->get_items() )[1];
		$item->set_total( (string) -$credit );
		$item->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_total( (string) ( 100 - $credit + $shipping ) );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/** As the order screen's Grant points button does. */
	private function grant( \WC_Order $order, int $points ): void {
		$request = new \WP_REST_Request( 'POST', '/yayloyalty/v1/orders/' . $order->get_id() . '/grant-points' );
		$request->set_param( 'points', $points );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	private function configure( array $config ): void {
		$campaigns = new CampaignRepository();
		$campaign  = $campaigns->find_default_purchase();
		$campaigns->update( (int) $campaign->get_id(), [ 'config' => wp_json_encode( array_merge( $campaign->get_config(), $config ) ) ] );
	}

	/** A processing order of one product per price, taxed at $tax_rate percent. */
	private function order( array $prices, float $shipping = 0, float $tax_rate = 0 ): \WC_Order {
		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$total = 0.0;

		foreach ( $prices as $price ) {
			$product = new \WC_Product_Simple();
			$product->set_regular_price( (string) $price );
			$product->save();

			$item = $order->get_item( $order->add_product( $product ) );
			$tax  = $price * $tax_rate / 100;
			$item->set_taxes( [ 'total' => [ 1 => $tax ], 'subtotal' => [ 1 => $tax ] ] );
			$item->save();
			$total += $price + $tax;
		}

		if ( $shipping > 0 ) {
			$line = new \WC_Order_Item_Shipping();
			$line->set_total( (string) $shipping );
			$order->add_item( $line );
			$total += $shipping;
		}

		$order->set_date_created( time() - MINUTE_IN_SECONDS );
		$order->set_total( (string) $total );
		$order->set_status( 'processing' );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/** @param array<int, float> $by_line Line index => refunded amount; $amount when the refund is more than its lines. */
	private function refund( \WC_Order $order, array $by_line, ?float $amount = null ): \WC_Order_Refund {
		$ids   = array_keys( $order->get_items() );
		$items = [];

		foreach ( $by_line as $index => $refunded ) {
			$items[ $ids[ $index ] ] = [ 'qty' => 0, 'refund_total' => $refunded ];
		}

		$refund = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => $amount ?? array_sum( $by_line ), 'line_items' => $items ] );
		$this->assertInstanceOf( \WC_Order_Refund::class, $refund );

		return $refund;
	}

	/** As WooCommerce's order screen deletes one. */
	private function delete_refund( \WC_Order_Refund $refund, \WC_Order $order ): void {
		$refund_id = $refund->get_id();
		$refund->delete( true );
		do_action( 'woocommerce_refund_deleted', $refund_id, $order->get_id() );
	}

	private function complete( \WC_Order $order ): void {
		wc_get_order( $order->get_id() )->update_status( 'completed' );
	}

	/** @return int[] */
	private function rows( \WC_Order $order ): array {
		return array_map( static fn( $row ): int => $row->get_points(), array_values( ( new LedgerRepository() )->earn_rows_for_order( $order->get_id() ) ) );
	}

	private function balance(): int {
		return ( new CustomerRepository() )->find_by_user_id( $this->user_id )->get_balance();
	}

	/** @return string[] */
	private function notes( \WC_Order $order ): array {
		return array_column( wc_get_order_notes( [ 'order_id' => $order->get_id() ] ), 'content' );
	}

	private function list_cell( \WC_Order $order ): string {
		ob_start();
		( new OrderMissingPoints( new LedgerRepository() ) )->render_hpos_column( 'yayloyalty_points', wc_get_order( $order->get_id() ) );

		return (string) ob_get_clean();
	}

	private function email_subject( int $entry_id ): string {
		$subject = '';
		$capture = static function ( $sent, array $mail ) use ( &$subject ): bool {
			$subject = (string) $mail['subject'];

			return true;
		};

		WC()->mailer();
		$email          = new PointsEarnedEmail();
		$email->enabled = 'yes';
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		$email->trigger( $entry_id );
		remove_filter( 'pre_wp_mail', $capture, 10 );

		return $subject;
	}
}
