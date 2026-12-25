<?php
namespace YayTests\Integration\Engine\Earning;

use WP_UnitTestCase;
use YayLoyalty\Database\QueryException;
use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

/**
 * A partial refund takes back what the award counted, whatever the campaign and the catalog say by then.
 * The seeded purchase campaign pays 1 point per $1.
 *
 * @group P-43
 */
final class RefundByAwardBasisTest extends WP_UnitTestCase {

	/** Line indexes of excluded() orders. */
	private const X = 0;
	private const Y = 1;

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'max_points_per_day' => null ] );
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	/** @dataProvider changes */
	public function test_a_later_change_does_not_move_what_a_refund_takes( string $change, int $line, float $amount, int $taken ) {
		$order = $this->excluded();
		$y     = $this->product_id( $order, self::Y );

		switch ( $change ) {
			case 'x is counted':
				$this->configure( [ 'excluded_product_ids' => [] ] );
				break;
			case 'y is excluded':
				$this->configure( [ 'excluded_product_ids' => [ $y ] ] );
				break;
			case 'y moves to an excluded category':
				$category = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
				$this->configure( [ 'excluded_product_ids' => [], 'excluded_category_ids' => [ $category ] ] );
				wp_set_object_terms( $y, [ $category ], 'product_cat' );
				break;
			case 'the campaign is gone':
				$this->assertTrue( ( new CampaignRepository() )->delete( $this->campaign()->get_id() ) );
				break;
		}

		$this->refund( $order, [ $line => [ $amount, 0 ] ] );

		$this->assertSame( [ $taken ], $this->taken( $order ) );
	}

	public static function changes(): array {
		return [
			'x counted, x refunded'                 => [ 'x is counted', self::X, 50, 0 ],
			'x counted, half of y refunded'         => [ 'x is counted', self::Y, 25, 25 ],
			'y excluded, y refunded'                => [ 'y is excluded', self::Y, 50, 50 ],
			'y excluded, half of y refunded'        => [ 'y is excluded', self::Y, 25, 25 ],
			'y in an excluded category, y refunded' => [ 'y moves to an excluded category', self::Y, 50, 50 ],
			'campaign gone, x refunded'             => [ 'the campaign is gone', self::X, 50, 0 ],
			'nothing changed, x refunded'           => [ '', self::X, 50, 0 ],
			'nothing changed, half of y refunded'   => [ '', self::Y, 25, 25 ],
		];
	}

	public function test_a_line_left_out_by_its_category_stays_left_out() {
		$category = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$order    = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		wp_set_object_terms( $this->product_id( $order, self::X ), [ $category ], 'product_cat' );
		$this->configure( [ 'excluded_category_ids' => [ $category ] ] );
		$this->complete( $order );
		$this->assertSame( [ 50 ], $this->earned( $order ) );

		wp_set_object_terms( $this->product_id( $order, self::X ), [], 'product_cat' );
		$this->refund( $order, [ self::X => [ 50, 0 ] ] );

		$this->assertSame( [ 0 ], $this->taken( $order ) );
	}

	public function test_refunds_add_up_to_the_award_and_no_more() {
		$order = $this->excluded();
		$this->configure( [ 'excluded_product_ids' => [] ] );

		foreach ( [ [ 16.5, 16 ], [ 16.5, 33 ], [ 17, 50 ] ] as list( $amount, $taken ) ) {
			$this->refund( $order, [ self::Y => [ $amount, 0 ] ] );
			$this->assertSame( [ $taken ], $this->taken( $order ) );
		}

		$this->refund( $order, [ self::X => [ 50, 0 ] ] );
		$this->assertSame( [ 50 ], $this->taken( $order ) );
	}

	/**
	 * $100 without tax and $100 + $20 tax: 220 points with tax counted, 200 without.
	 *
	 * @dataProvider taxed_refunds
	 */
	public function test_tax_is_taken_back_as_it_was_counted( bool $counted, array $by_line, int $taken ) {
		$this->configure( [ 'include_tax' => $counted ] );
		$order = $this->order( [ [ 100, 0 ], [ 100, 20 ] ] );
		$this->complete( $order );
		$this->assertSame( [ $counted ? 220 : 200 ], $this->earned( $order ) );

		$this->configure( [ 'include_tax' => ! $counted ] );
		$this->refund( $order, $by_line );

		$this->assertSame( [ $taken ], $this->taken( $order ) );
	}

	public static function taxed_refunds(): array {
		return [
			'the taxed line with its tax'     => [ true, [ 1 => [ 100, 20 ] ], 120 ],
			'the taxed line without its tax'  => [ true, [ 1 => [ 100, 0 ] ], 100 ],
			'only the tax'                    => [ true, [ 1 => [ 0, 20 ] ], 20 ],
			'the line without tax'            => [ true, [ 0 => [ 100, 0 ] ], 100 ],
			'tax not counted, the taxed line' => [ false, [ 1 => [ 100, 20 ] ], 100 ],
			'tax not counted, only the tax'   => [ false, [ 1 => [ 0, 20 ] ], 0 ],
		];
	}

	public function test_with_tax_counted_a_refund_before_the_award_is_not_taken_again() {
		$this->configure( [ 'include_tax' => true ] );
		$order = $this->order( [ [ 100, 0 ], [ 100, 20 ] ] );
		$early = $this->refund( $order, [ 1 => [ 50, 10 ] ] );
		$this->complete( $order );
		$this->assertSame( [ 160 ], $this->earned( $order ) );

		$later = $this->refund( $order, [ 1 => [ 25, 5 ] ] );
		$this->assertSame( [ 30 ], $this->taken( $order ) );

		$this->delete_refund( $later, $order );
		$this->assertSame( [ 0 ], $this->taken( $order ) );

		// Deleted and entered again: the shopper keeps the $60 the points were worked out on.
		$this->delete_refund( $early, $order );
		$this->refund( $order, [ 1 => [ 50, 10 ] ] );
		$this->assertSame( [ 0 ], $this->taken( $order ) );

		$this->refund( $order, [ 1 => [ 50, 10 ] ] );
		$this->assertSame( [ 60 ], $this->taken( $order ) );
	}

	/** The second award has no campaign, as a referral reward: every line is its base. */
	public function test_two_awards_on_one_order_each_lose_their_own_share() {
		$order = $this->excluded();
		EarningService::build()->award_flat( CampaignTrigger::REFERRAL, ContextFactory::from_user( $this->user_id, Dates::now(), [], $order->get_id() ), 1000, LedgerSource::REFERRAL, ReferenceType::REFERRAL, 1 );
		$this->assertSame( [ 50, 1000 ], $this->earned( $order ) );

		$this->refund( $order, [ self::X => [ 50, 0 ] ] );
		$this->assertSame( [ 0, 500 ], $this->taken( $order ) );

		$this->refund( $order, [ self::Y => [ 50, 0 ] ] );
		$this->assertSame( [ 50, 1000 ], $this->taken( $order ) );
	}

	public function test_a_manual_grant_is_shared_over_every_line() {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->configure( [ 'excluded_product_ids' => [ $this->product_id( $order, self::X ) ] ] );
		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->complete( $order );
		SettingsHelper::update_settings( [ 'enabled' => true ] );
		EarningService::build()->grant_for_order( wc_get_order( $order->get_id() ), 100, 1, 'Missed' );

		$this->refund( $order, [ self::X => [ 50, 0 ] ] );

		$this->assertSame( [ 100 ], $this->earned( $order ) );
		$this->assertSame( [ 50 ], $this->taken( $order ) );
	}

	/** As before the update: no record, so every line counts, without tax. */
	public function test_an_award_with_no_record_is_shared_over_every_line_without_tax() {
		$this->configure( [ 'include_tax' => true ] );
		$order = $this->order( [ [ 100, 0 ], [ 100, 20 ] ] );
		$this->complete( $order );
		$order = wc_get_order( $order->get_id() );
		$order->delete_meta_data( PendingPoints::META_AWARD_BASIS );
		$order->save_meta_data();

		$this->refund( $order, [ 1 => [ 100, 20 ] ] );

		$this->assertSame( [ 110 ], $this->taken( $order ) );
	}

	/**
	 * A product added once the order earned got no points, whether the campaign excludes it or not.
	 *
	 * @testWith [true]
	 *           [false]
	 */
	public function test_a_line_added_after_the_award_takes_nothing( bool $is_excluded ) {
		$order   = $this->excluded();
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '50' );
		$product->save();

		if ( $is_excluded ) {
			$this->configure( [ 'excluded_product_ids' => [ $this->product_id( $order, self::X ), $product->get_id() ] ] );
		}

		$order = wc_get_order( $order->get_id() );
		$order->add_product( $product );
		$order->set_total( '150' );
		$order->save();
		$order = wc_get_order( $order->get_id() );

		$this->refund( $order, [ 2 => [ 50, 0 ] ] );
		$this->assertSame( [ 0 ], $this->taken( $order ) );

		$this->refund( $order, [ self::Y => [ 25, 0 ] ] );
		$this->assertSame( [ 25 ], $this->taken( $order ) );
	}

	/** An ERP that syncs an order often removes its lines and adds them again, with new ids. */
	public function test_lines_removed_and_added_again_keep_their_part() {
		$order = $this->excluded();
		$ids   = [ $this->product_id( $order, self::X ), $this->product_id( $order, self::Y ) ];
		$order = wc_get_order( $order->get_id() );
		$order->remove_order_items( 'line_item' );
		$order->add_product( wc_get_product( $ids[ self::X ] ) );
		$order->add_product( wc_get_product( $ids[ self::Y ] ) );
		$order->save();
		$order = wc_get_order( $order->get_id() );

		$this->refund( $order, [ self::X => [ 50, 0 ] ] );
		$this->assertSame( [ 0 ], $this->taken( $order ) );

		$this->refund( $order, [ self::Y => [ 25, 0 ] ] );
		$this->assertSame( [ 25 ], $this->taken( $order ) );
	}

	/** 50 cents kept of a dollar line is an amount, though the store's own currency has no decimals. */
	public function test_a_store_without_decimals_reads_a_foreign_order_to_the_cent() {
		update_option( 'woocommerce_currency', 'JPY' );
		update_option( 'woocommerce_price_num_decimals', 0 );
		add_filter( 'yayloyalty_currency_rate', static fn( $rate, $currency ) => 'USD' === $currency ? 0.01 : $rate, 10, 2 );
		$order = $this->order( [ [ 10, 0 ], [ 10, 0 ] ] );
		$order->set_currency( 'USD' );
		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_total( '5' );
		$order->add_item( $shipping );
		$order->set_total( '25' );
		$order->save();
		$this->configure( [ 'excluded_product_ids' => [ $this->product_id( $order, 1 ) ] ] );
		$this->complete( $order );
		$this->assertSame( [ 1000 ], $this->earned( $order ) );

		$this->refund( $order, [ 0 => [ 9.5, 0 ] ] );

		$this->assertSame( [ 950 ], $this->taken( $order ) );

		// 40 cents of products and the shipping are kept.
		$this->refund( $order, [ 0 => [ 0.1, 0 ], 1 => [ 10, 0 ] ] );

		$this->assertSame( [ 960 ], $this->taken( $order ) );
	}

	/**
	 * @testWith ["add_post_metadata", false]
	 *           ["update_post_metadata_by_mid", true]
	 */
	public function test_an_award_whose_record_cannot_be_saved_is_not_written( string $filter, bool $has_another ) {
		$order = $this->order( [ [ 50, 0 ] ] );

		if ( $has_another ) {
			$order->update_meta_data( PendingPoints::META_AWARD_BASIS, [ 999 => [ 'counted' => [], 'with_tax' => true ] ] );
			$order->save_meta_data();
		}

		add_filter( $filter, static fn( $check, $id, $third, $fourth = null ) => PendingPoints::META_AWARD_BASIS === ( $has_another ? $fourth : $third ) ? false : $check, 10, 4 );

		try {
			EarningService::build()->award( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) );
			$this->fail( 'The award went through without its record.' );
		} catch ( QueryException $e ) {
			$this->assertSame( [], $this->earned( $order ) );
		}
	}

	/** A is exchanged for another product after 100 points: B still carries only its own 50. */
	public function test_a_line_exchanged_for_another_product_does_not_raise_the_others_share() {
		$order = $this->exchange_first_line( $this->order( [ [ 50, 0 ], [ 50, 0 ] ] ), 100 );

		$this->refund( $order, [ 0 => [ 25, 0 ] ] );
		$this->assertSame( [ 25 ], $this->taken( $order ) );

		$this->refund( $order, [ 0 => [ 25, 0 ] ] );
		$this->assertSame( [ 50 ], $this->taken( $order ) );

		$this->refund( $order, [ 1 => [ 50, 0 ] ] );
		$this->assertSame( [ 100 ], $this->taken( $order ), 'Every product is back.' );
	}

	/**
	 * A refunded line that an ERP then removes, or removes and adds again, stays refunded.
	 *
	 * @testWith [false]
	 *           [true]
	 */
	public function test_a_line_refunded_then_removed_stays_refunded( bool $is_put_back ) {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );
		$product = wc_get_product( $this->product_id( $order, 0 ) );
		$this->refund( $order, [ 0 => [ 50, 0 ] ] );
		$this->assertSame( [ 50 ], $this->taken( $order ) );

		$order = wc_get_order( $order->get_id() );
		$order->remove_item( array_keys( $order->get_items() )[0] );

		if ( $is_put_back ) {
			$order->add_product( $product );
		}

		$order->save();
		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ 50, 0 ] ] );

		$this->assertSame( [ 100 ], $this->taken( $order ) );
	}

	/** Each sync gives every line a new id; the refund made between two of them still counts. */
	public function test_a_refund_between_two_syncs_still_counts() {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );

		$order = $this->sync( $order );
		$this->refund( $order, [ 0 => [ 50, 0 ] ] );
		$this->assertSame( [ 50 ], $this->taken( $order ) );

		$order = $this->sync( $order );
		$this->refund( $order, [ 1 => [ 25, 0 ] ] );
		$this->assertSame( [ 75 ], $this->taken( $order ) );
	}

	public function test_a_refunded_line_put_back_at_what_is_left_is_not_taken_twice() {
		$order = $this->order( [ [ 100, 0 ], [ 100, 0 ] ] );
		$this->complete( $order );
		$product = wc_get_product( $this->product_id( $order, 0 ) );
		$this->refund( $order, [ 0 => [ 50, 0 ] ] );

		$order = wc_get_order( $order->get_id() );
		$order->remove_item( array_keys( $order->get_items() )[0] );
		$order->add_product( $product, 1, [ 'subtotal' => 50, 'total' => 50 ] );
		$order->save();
		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ 10, 0 ] ] );

		$this->assertSame( [ 60 ], $this->taken( $order ) );
	}

	/** Two lines of one product, of which one is put back: the other product still carries a third. */
	public function test_one_of_two_lines_of_a_product_put_back_leaves_the_others_share() {
		$order   = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$product = wc_get_product( $this->product_id( $order, 0 ) );
		$order->add_product( $product );
		$order->set_total( '150' );
		$order->save();
		$this->complete( $order );
		$this->assertSame( [ 150 ], $this->earned( $order ) );

		$order = wc_get_order( $order->get_id() );
		$ids   = array_keys( $order->get_items() );
		$order->remove_item( $ids[0] );
		$order->remove_item( $ids[2] );
		$order->add_product( $product );
		$order->save();
		$order = wc_get_order( $order->get_id() );

		$this->refund( $order, [ 0 => [ 50, 0 ] ] );
		$this->assertSame( [ 50 ], $this->taken( $order ) );
	}

	public function test_a_deleted_product_is_still_found_on_a_synced_order() {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );
		$order = $this->sync( $order );
		wc_get_product( $this->product_id( $order, 0 ) )->delete( true );

		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ 50, 0 ] ] );

		$this->assertSame( [ 50 ], $this->taken( $order ) );
	}

	/** A second line of a product that earned, added later, while the first is still on the order. */
	public function test_another_line_of_a_counted_product_takes_nothing() {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );
		$order = wc_get_order( $order->get_id() );
		$order->add_product( wc_get_product( $this->product_id( $order, 0 ) ) );
		$order->save();

		$this->refund( wc_get_order( $order->get_id() ), [ 2 => [ 50, 0 ] ] );

		$this->assertSame( [ 0 ], $this->taken( $order ) );
	}

	/**
	 * A line of $50 whose price staff change after the award: a refund of it takes the same share of its 50 points.
	 *
	 * @testWith [100, 50, 25]
	 *           [100, 100, 50]
	 *           [25, 25, 50]
	 *           [25, 12.5, 25]
	 */
	public function test_a_line_repriced_since_carries_what_it_was_scored_on( float $price, float $refunded, int $taken ) {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );
		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[0];
		$item->set_total( (string) $price );
		$item->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_total( (string) ( $price + 50 ) );
		$order->save();

		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ $refunded, 0 ] ] );

		$this->assertSame( [ $taken ], $this->taken( $order ) );
	}

	/**
	 * $20 of A's $100 is refunded before the award, so A is scored on 80 of 180 points; then its price changes.
	 *
	 * @testWith [150, 65, 40]
	 *           [60, 40, 80]
	 */
	public function test_a_line_refunded_before_the_award_and_repriced_since_keeps_its_share( float $price, float $refunded, int $taken ) {
		$order = $this->order( [ [ 100, 0 ], [ 100, 0 ] ] );
		$this->refund( $order, [ 0 => [ 20, 0 ] ] );
		$this->complete( $order );
		$this->assertSame( [ 180 ], $this->earned( $order ) );
		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[0];
		$item->set_total( (string) $price );
		$item->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_total( (string) ( $price + 100 ) );
		$order->save();

		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ $refunded, 0 ] ] );

		$this->assertSame( [ $taken ], $this->taken( $order ) );
	}

	/** $100 less a $20 trade-in: half of each is refunded after a sync. */
	public function test_part_of_a_trade_in_synced_since_counts_as_that_part() {
		$order = $this->order( [ [ 100, 0 ], [ 20, 0 ] ] );
		$item  = array_values( $order->get_items() )[1];
		$item->set_total( '-20' );
		$item->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_total( '80' );
		$order->save();
		$this->complete( $order );
		$this->assertSame( [ 80 ], $this->earned( $order ) );

		$order    = wc_get_order( $order->get_id() );
		$products = array_map( static fn( $line ) => $line->get_product(), array_values( $order->get_items() ) );
		$order->remove_order_items( 'line_item' );
		$order->add_product( $products[0] );
		$order->add_product( $products[1], 1, [ 'subtotal' => -20, 'total' => -20 ] );
		$order->save();

		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ 50, 0 ], 1 => [ -10, 0 ] ] );

		$this->assertSame( [ 40 ], $this->taken( $order ) );
	}

	/**
	 * Half of A's $100 is refunded, then an ERP lowers or raises A: what that refund took stays, and $10 of B adds 10 points.
	 *
	 * @testWith [50]
	 *           [0]
	 *           [200]
	 */
	public function test_a_refund_keeps_its_share_when_the_line_is_repriced_after_it( float $price ) {
		$order = $this->order( [ [ 100, 0 ], [ 100, 0 ] ] );
		$this->complete( $order );
		$this->refund( $order, [ 0 => [ 50, 0 ] ] );
		$this->assertSame( [ 50 ], $this->taken( $order ) );

		$order = $this->reprice( $order, $price );
		$this->refund( $order, [ 1 => [ 10, 0 ] ] );

		$this->assertSame( [ 60 ], $this->taken( $order ) );
	}

	/** An import's refund names no original line and has no recorded worth: the next refund still takes its share. */
	public function test_an_imported_refund_without_line_ids_does_not_stop_the_next_one() {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );
		$refund = new \WC_Order_Refund();
		$refund->set_parent_id( $order->get_id() );
		$refund->set_amount( '5' );
		$refund->set_total( '-5' );
		$item = new \WC_Order_Item_Product();
		$item->set_total( '-5' );
		$refund->add_item( $item );
		$refund->save();

		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ 50, 0 ] ] );

		$this->assertSame( [ 50 ], $this->taken( $order ) );
	}

	/** A is repriced to $100 and half refunded, 25 points; a sync then replaces the lines. */
	public function test_a_repriced_line_refunded_then_synced_keeps_its_share() {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );
		$order = $this->reprice( $order, 100 );
		$this->refund( $order, [ 0 => [ 50, 0 ] ] );
		$this->assertSame( [ 25 ], $this->taken( $order ) );

		$this->refund( $this->sync( $order ), [ 1 => [ 10, 0 ] ] );

		$this->assertSame( [ 35 ], $this->taken( $order ) );
	}

	/** A free line that staff price after the award earned nothing. */
	public function test_a_free_line_priced_since_takes_nothing() {
		$order = $this->order( [ [ 0, 0 ], [ 50, 0 ] ] );
		$this->complete( $order );
		$this->assertSame( [ 50 ], $this->earned( $order ) );

		$this->refund( $this->reprice( $order, 50 ), [ 0 => [ 50, 0 ] ] );

		$this->assertSame( [ 0 ], $this->taken( $order ) );
	}

	public function test_a_product_deleted_before_the_award_is_found_on_a_synced_order() {
		$order      = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$product_id = $this->product_id( $order, 0 );
		$other      = wc_get_product( $this->product_id( $order, 1 ) );
		wc_get_product( $product_id )->delete( true );
		$this->complete( wc_get_order( $order->get_id() ) );
		$this->assertSame( [ 100 ], $this->earned( $order ) );

		$order = wc_get_order( $order->get_id() );
		$order->remove_order_items( 'line_item' );
		$item = new \WC_Order_Item_Product();
		$item->set_total( '50' );
		$order->add_item( $item );
		$order->add_product( $other );
		$order->save();
		wc_update_order_item_meta( array_keys( $order->get_items() )[0], '_product_id', $product_id );

		$this->refund( wc_get_order( $order->get_id() ), [ 0 => [ 50, 0 ] ] );

		$this->assertSame( [ 50 ], $this->taken( $order ) );
	}

	/** An import or another plugin saves a completed order at once: it earns before its lines have ids. */
	public function test_an_order_created_completed_shares_by_its_lines() {
		$products = [];

		foreach ( [ 50, 50, 50 ] as $price ) {
			$product = new \WC_Product_Simple();
			$product->set_regular_price( (string) $price );
			$product->save();
			$products[] = $product;
		}

		$this->configure( [ 'excluded_product_ids' => [ $products[0]->get_id() ] ] );
		$order = new \WC_Order();
		$order->set_customer_id( $this->user_id );
		$order->set_date_created( time() - MINUTE_IN_SECONDS );

		foreach ( $products as $product ) {
			$item = new \WC_Order_Item_Product();
			$item->set_product( $product );
			$item->set_subtotal( '50' );
			$item->set_total( '50' );
			$order->add_item( $item );
		}

		// Another plugin saving its own copy meanwhile, before the lines are stored.
		add_action( 'woocommerce_new_order', static fn( $order_id ) => wc_get_order( $order_id )->save(), 999 );
		$order->set_total( '150' );
		$order->set_status( 'completed' );
		$order->save();
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( [ 100 ], $this->earned( $order ) );
		$this->configure( [ 'excluded_product_ids' => [] ] );
		$this->assertSame( array_slice( array_keys( $order->get_items() ), 1 ), $this->counted_items( $order ) );

		// Another line of a product that earned, added later, earned nothing.
		$order->add_product( $products[1] );
		$order->set_total( '200' );
		$order->save();
		$order = wc_get_order( $order->get_id() );
		$this->refund( $order, [ 3 => [ 50, 0 ] ] );
		$this->assertSame( [ 0 ], $this->taken( $order ) );

		$this->refund( $order, [ 0 => [ 50, 0 ] ] );
		$this->assertSame( [ 0 ], $this->taken( $order ) );

		$this->refund( $order, [ 1 => [ 25, 0 ] ] );
		$this->assertSame( [ 25 ], $this->taken( $order ) );
	}

	/** Shipping is kept, so the order isn't fully refunded, but the shopper keeps no product. */
	public function test_the_only_line_exchanged_and_refunded_takes_everything() {
		$order = $this->exchange_first_line( $this->order( [ [ 50, 0 ] ] ), 50 );
		$order->set_total( '60' );
		$order->save();

		$this->refund( $order, [ 0 => [ 50, 0 ] ] );

		$this->assertSame( [ 50 ], $this->taken( $order ) );
	}

	public function test_a_second_award_keeps_the_first_ones_record() {
		$order = $this->order( [ [ 50, 0 ] ] );
		$other = [ 'counted' => [ 1 => [ 'product' => 2, 'amount' => 5.0 ] ], 'with_tax' => true ];
		$fresh = new \WC_Order( $order->get_id() );
		wc_get_order( $order->get_id() );
		$stale = get_post_meta( $order->get_id() );
		$fresh->update_meta_data( PendingPoints::META_AWARD_BASIS, [ 999 => $other ] );
		$fresh->save_meta_data();
		wp_cache_set( $order->get_id(), $stale, 'post_meta' );

		$entry = EarningService::build()->award( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) )->get_entry();

		$saved = wc_get_order( $order->get_id() );
		$this->assertSame( $other, PendingPoints::award_basis( $saved, 999 ) );
		$this->assertNotNull( PendingPoints::award_basis( $saved, (int) $entry->get_id() ) );
	}

	/** $48 at 7.3% keeps $3.504 of tax, refunded as $3.50; the other line stays, so the order isn't fully refunded. */
	public function test_a_line_refunded_to_the_cent_gives_back_all_its_points() {
		update_option( 'woocommerce_tax_round_at_subtotal', 'yes' );
		$order = $this->order( [ [ 48, 3.504 ], [ 50, 0 ] ] );
		$this->configure( [ 'include_tax' => true, 'excluded_product_ids' => [ $this->product_id( $order, 1 ) ] ] );
		$this->complete( $order );
		$this->assertSame( [ 51 ], $this->earned( $order ) );

		$this->refund( $order, [ 0 => [ 48, 3.5 ] ] );

		$this->assertSame( [ 51 ], $this->taken( $order ) );
	}

	/** One cent kept is an amount, not rounding. */
	public function test_a_cent_kept_is_not_rounding() {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->configure( [ 'excluded_product_ids' => [ $this->product_id( $order, 1 ) ] ] );
		$this->complete( $order );

		$this->refund( $order, [ 0 => [ 49.99, 0 ] ] );

		$this->assertSame( [ 49 ], $this->taken( $order ) );
	}

	public function test_an_order_cached_before_the_award_commits_is_dropped() {
		$order = $this->order( [ [ 50, 0 ] ] );
		$stale = get_post_meta( $order->get_id() );

		Transaction::run(
			function () use ( $order, $stale ) {
				EarningService::build()->award( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) );
				wp_cache_set( $order->get_id(), $stale, 'post_meta' );
			}
		);

		$this->assertNotSame( '', get_post_meta( $order->get_id(), PendingPoints::META_AWARD_BASIS, true ) );
	}

	/** A completed order of X, excluded, and Y at $50 each: 50 points. */
	private function excluded(): \WC_Order {
		$order = $this->order( [ [ 50, 0 ], [ 50, 0 ] ] );
		$this->configure( [ 'excluded_product_ids' => [ $this->product_id( $order, self::X ) ] ] );
		$this->complete( $order );
		$this->assertSame( [ 50 ], $this->earned( $order ) );

		return $order;
	}

	/** Completes the order, checks what it earned, then swaps its first line for a new $50 product, which goes last. */
	private function exchange_first_line( \WC_Order $order, int $earned ): \WC_Order {
		$this->complete( $order );
		$this->assertSame( [ $earned ], $this->earned( $order ) );

		$product = new \WC_Product_Simple();
		$product->set_regular_price( '50' );
		$product->save();

		$order = wc_get_order( $order->get_id() );
		$order->remove_item( array_keys( $order->get_items() )[0] );
		$order->add_product( $product );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/** @return int[] The order items the first award counted. */
	private function counted_items( \WC_Order $order ): array {
		$entry = array_values( ( new LedgerRepository() )->earn_rows_for_order( $order->get_id() ) )[0];

		return array_keys( PendingPoints::award_basis( $order, (int) $entry->get_id() )['counted'] );
	}

	/** Sets the first line's total, as staff or an ERP do. */
	private function reprice( \WC_Order $order, float $price ): \WC_Order {
		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[0];
		$total = (float) $order->get_total() - (float) $item->get_total() + $price;
		$item->set_total( (string) $price );
		$item->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_total( (string) $total );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/** Removes every line and adds the same products again at $50, as an ERP does. */
	private function sync( \WC_Order $order ): \WC_Order {
		$order    = wc_get_order( $order->get_id() );
		$products = array_map( static fn( $item ) => $item->get_product(), array_values( $order->get_items() ) );
		$order->remove_order_items( 'line_item' );

		foreach ( $products as $product ) {
			$order->add_product( $product );
		}

		$order->save();

		return wc_get_order( $order->get_id() );
	}

	private function campaign() {
		return ( new CampaignRepository() )->find_default_purchase();
	}

	private function configure( array $config ): void {
		$campaign = $this->campaign();
		( new CampaignRepository() )->update( (int) $campaign->get_id(), [ 'config' => wp_json_encode( array_merge( $campaign->get_config(), $config ) ) ] );
	}

	private function product_id( \WC_Order $order, int $line ): int {
		return array_values( $order->get_items() )[ $line ]->get_product_id();
	}

	/** @param array<int, array{0: float, 1: float}> $lines Price and tax of each. */
	private function order( array $lines ): \WC_Order {
		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$total = 0.0;

		foreach ( $lines as list( $price, $tax ) ) {
			$product = new \WC_Product_Simple();
			$product->set_regular_price( (string) $price );
			$product->save();

			$item = $order->get_item( $order->add_product( $product ) );
			$item->set_taxes( [ 'total' => [ 1 => $tax ], 'subtotal' => [ 1 => $tax ] ] );
			$item->save();
			$total += $price + $tax;
		}

		$order->set_date_created( time() - MINUTE_IN_SECONDS );
		$order->set_total( (string) $total );
		$order->set_status( 'processing' );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	private function complete( \WC_Order $order ): void {
		wc_get_order( $order->get_id() )->update_status( 'completed' );
	}

	/** @param array<int, array{0: float, 1: float}> $by_line Line index => refunded price and tax. */
	private function refund( \WC_Order $order, array $by_line ): \WC_Order_Refund {
		$ids    = array_keys( $order->get_items() );
		$items  = [];
		$amount = 0.0;

		foreach ( $by_line as $index => list( $price, $tax ) ) {
			$items[ $ids[ $index ] ] = [ 'qty' => 0, 'refund_total' => $price, 'refund_tax' => [ 1 => $tax ] ];
			$amount                 += $price + $tax;
		}

		$refund = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => $amount, 'line_items' => $items ] );
		$this->assertInstanceOf( \WC_Order_Refund::class, $refund );

		return $refund;
	}

	/** As WooCommerce's order screen deletes one. */
	private function delete_refund( \WC_Order_Refund $refund, \WC_Order $order ): void {
		$refund_id = $refund->get_id();
		$refund->delete( true );
		do_action( 'woocommerce_refund_deleted', $refund_id, $order->get_id() );
	}

	/** @return int[] Points per award of the order. */
	private function earned( \WC_Order $order ): array {
		return array_map( static fn( $row ): int => $row->get_points(), array_values( ( new LedgerRepository() )->earn_rows_for_order( $order->get_id() ) ) );
	}

	/** @return int[] Points taken back so far, per award of the order. */
	private function taken( \WC_Order $order ): array {
		$ledger = new LedgerRepository();

		return array_map( static fn( $row ): int => $ledger->sum_refunded_for( $row, false ), array_values( $ledger->earn_rows_for_order( $order->get_id() ) ) );
	}
}
