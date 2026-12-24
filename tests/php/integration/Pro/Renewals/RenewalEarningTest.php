<?php
namespace YayTests\Integration\Pro\Renewals;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Models\Tier;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\Dates;

require_once __DIR__ . '/wcs-renewal-stub.php';

/**
 * A renewal order earns its campaign's flat points once, on top of or instead of order points, and a
 * refund claws them back. WooCommerce Subscriptions isn't installed here: wcs-renewal-stub.php stands in for it.
 *
 * @group P-7
 */
final class RenewalEarningTest extends WP_UnitTestCase {

	private const NO_CAMPAIGN_NOTE = 'No renewal campaign applied (its conditions or dates). This renewal earns order points instead.';

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'max_points_per_day' => null ] );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	public function test_a_renewal_earns_once_on_top_of_order_points() {
		$this->campaign( 50, false );
		$order_id = $this->order( true );

		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( 50, $this->row( $order_id, LedgerSource::RENEWAL )->get_points() );
		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
		$this->assertCount( 2, ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
	}

	public function test_replace_purchase_drops_order_points() {
		$this->campaign( 50, true );
		$order_id = $this->order( true );

		$this->assertSame( 50, $this->row( $order_id, LedgerSource::RENEWAL )->get_points() );
		$this->assertNull( $this->row( $order_id, LedgerSource::ORDER ) );
	}

	public function test_replace_purchase_keeps_order_points_when_the_campaign_pays_nothing() {
		$this->campaign( 0, true );
		$order_id = $this->order( true );

		$this->assertNull( $this->row( $order_id, LedgerSource::RENEWAL ) );
		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
	}

	/** @group P-38 */
	public function test_a_paid_renewal_moved_to_another_customer_pays_them_nothing() {
		$order_id = $this->order( true );
		$this->campaign( 50, false );
		$moved = self::factory()->user->create( [ 'role' => 'customer' ] );
		$order = wc_get_order( $order_id );
		$order->set_customer_id( $moved );
		$order->save();

		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );

		$rows = ( new LedgerRepository() )->earn_rows_for_order( $order_id );
		$this->assertSame( [ $this->user_id ], array_map( static fn( LedgerEntry $row ): int => $row->get_user_id(), $rows ) );
	}

	public function test_a_non_renewal_order_earns_as_before() {
		$this->campaign( 50, true );
		$order_id = $this->order( false );

		$this->assertNull( $this->row( $order_id, LedgerSource::RENEWAL ) );
		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
	}

	public function test_a_full_refund_claws_back_the_renewal_points() {
		$this->campaign( 50, false );
		$order_id = $this->order( true );

		$this->refund( $order_id, (float) wc_get_order( $order_id )->get_total() );

		$ledger = new LedgerRepository();
		$this->assertSame( 50, $ledger->sum_refunded_for( $this->row( $order_id, LedgerSource::RENEWAL ), false ) );
	}

	public function test_a_partial_refund_claws_back_pro_rata() {
		$this->campaign( 50, false );
		$order_id = $this->order( true );

		$this->refund( $order_id, 30.0 );

		$ledger = new LedgerRepository();
		$this->assertSame( 25, $ledger->sum_refunded_for( $this->row( $order_id, LedgerSource::RENEWAL ), false ) );
	}

	/** @group P-30 */
	public function test_a_refund_before_completion_lowers_the_flat_points_too() {
		$this->campaign( 50, false );
		$order_id = $this->order( true, 'processing' );
		$this->refund( $order_id, 24.0 );
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( 30, $this->row( $order_id, LedgerSource::RENEWAL )->get_points() );
		$this->assertSame( 36, $this->row( $order_id, LedgerSource::ORDER )->get_points() );

		// Half of what was left: each row loses half, not its share of both refunds.
		$this->refund( $order_id, 18.0 );
		$ledger = new LedgerRepository();
		$this->assertSame( 15, $ledger->sum_refunded_for( $this->row( $order_id, LedgerSource::RENEWAL ), false ) );
		$this->assertSame( 18, $ledger->sum_refunded_for( $this->row( $order_id, LedgerSource::ORDER ), false ) );
	}

	/** @group P-16 */
	public function test_a_replacing_campaign_whose_conditions_miss_earns_order_points_with_a_note() {
		$this->campaign( 50, true, Status::ACTIVE, [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'wholesale' ] ] ] );
		$order_id = $this->order( true );

		$this->assertNull( $this->row( $order_id, LedgerSource::RENEWAL ) );
		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
		$this->assertContains( self::NO_CAMPAIGN_NOTE, $this->notes( $order_id ) );
	}

	/** @group P-16 */
	public function test_a_replacing_campaign_outside_its_dates_earns_order_points_with_one_note() {
		$this->campaign( 50, true, Status::ACTIVE, [], gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
		$order_id = $this->order( true );

		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertNull( $this->row( $order_id, LedgerSource::RENEWAL ) );
		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
		$this->assertSame( [ self::NO_CAMPAIGN_NOTE ], array_values( array_intersect( $this->notes( $order_id ), [ self::NO_CAMPAIGN_NOTE ] ) ) );
	}

	/** @group P-16 */
	public function test_a_replacing_renewal_refused_by_the_limit_earns_nothing_with_the_limit_note() {
		$this->leave_today( 0 );
		$this->campaign( 50, true );
		$order_id = $this->order( true );

		$this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
		$this->assertContains( 'No points earned (campaign: Renewal): an earning limit held back all 50 points.', $this->notes( $order_id ) );
		$this->assertNotContains( self::NO_CAMPAIGN_NOTE, $this->notes( $order_id ) );
	}

	/** @group P-16 */
	public function test_no_order_points_promise_when_the_limit_leaves_nothing() {
		$this->leave_today( 0 );
		$this->campaign( 50, true, Status::ACTIVE, [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'wholesale' ] ] ] );
		$order_id = $this->order( true );

		$this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
		$this->assertNotContains( self::NO_CAMPAIGN_NOTE, $this->notes( $order_id ) );
	}

	/** @group P-16 */
	public function test_a_renewal_the_limit_only_cuts_counts_as_paid() {
		$this->leave_today( 50 );
		$this->campaign( 200, true );
		$order_id = $this->order( true );

		$this->assertSame( 50, $this->row( $order_id, LedgerSource::RENEWAL )->get_points() );
		$this->assertNull( $this->row( $order_id, LedgerSource::ORDER ) );
		$this->assertNotContains( self::NO_CAMPAIGN_NOTE, $this->notes( $order_id ) );
	}

	/** @group P-16 */
	public function test_a_paying_replacing_campaign_adds_no_fallback_note() {
		$this->campaign( 50, true );
		$order_id = $this->order( true );

		$this->assertCount( 1, ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
		$this->assertNotContains( self::NO_CAMPAIGN_NOTE, $this->notes( $order_id ) );
	}

	/** @group P-16 */
	public function test_a_paused_replacing_campaign_is_off_without_a_note() {
		$this->campaign( 50, true, Status::PAUSED );
		$order_id = $this->order( true );

		$this->assertNull( $this->row( $order_id, LedgerSource::RENEWAL ) );
		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
		$this->assertNotContains( self::NO_CAMPAIGN_NOTE, $this->notes( $order_id ) );
	}

	/** @group P-16 */
	public function test_an_additive_renewal_refused_by_the_limit_keeps_the_paid_order_points() {
		$this->leave_today( 60 );
		$this->campaign( 50, false );
		$order_id = $this->order( true );

		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
		$this->assertNull( $this->row( $order_id, LedgerSource::RENEWAL ) );
	}

	/** @group P-16 */
	public function test_a_refused_renewal_re_completed_once_the_limit_frees_pays_the_renewal_only() {
		$this->leave_today( 0 );
		$this->campaign( 50, true );
		$order_id = $this->order( true );

		SettingsHelper::update_settings( [ 'max_points_per_day' => null ] );
		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( 50, $this->row( $order_id, LedgerSource::RENEWAL )->get_points() );
		$this->assertNull( $this->row( $order_id, LedgerSource::ORDER ) );
	}

	/** @group P-16 */
	public function test_a_renewal_that_earned_order_points_never_also_earns_the_renewal() {
		$order_id = $this->order( true );
		$this->campaign( 50, true );

		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( 60, $this->row( $order_id, LedgerSource::ORDER )->get_points() );
		$this->assertNull( $this->row( $order_id, LedgerSource::RENEWAL ) );
	}

	/** @group P-16 */
	public function test_a_renewal_that_replaced_order_points_never_also_earns_them_once_its_campaign_is_paused() {
		$campaign = $this->campaign( 50, true );
		$order_id = $this->order( true );

		( new CampaignRepository() )->update( $campaign, [ 'status' => Status::PAUSED ] );
		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( 50, $this->row( $order_id, LedgerSource::RENEWAL )->get_points() );
		$this->assertNull( $this->row( $order_id, LedgerSource::ORDER ) );
	}

	/** @group P-16 */
	public function test_an_opted_out_customer_gets_no_promise() {
		update_user_meta( $this->user_id, ProgramGate::META_OPTED_OUT, 1 );
		$this->campaign( 50, true, Status::ACTIVE, [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'wholesale' ] ] ] );
		$order_id = $this->order( true );

		$this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
		$this->assertNotContains( self::NO_CAMPAIGN_NOTE, $this->notes( $order_id ) );
	}

	/** @group P-16 */
	public function test_order_points_on_a_fallback_renewal_use_the_placed_tier() {
		SettingsHelper::update_settings( [ 'tiers_enabled' => true ] );
		$tiers = new TierRepository();
		foreach ( $tiers->live() as $tier ) {
			$tiers->soft_delete( (int) $tier->get_id(), Dates::now() );
		}
		$now  = Dates::now();
		$gold = $tiers->insert( new Tier( null, 'Gold', 1000, 0, '1.50', 0, '#CD7F32', $now, $now, null ) );
		$tiers->insert( new Tier( null, 'Platinum', 1170, 0, '2.00', 0, '#CD7F32', $now, $now, null ) );
		$tiers->rerank();

		$customers = new CustomerRepository();
		$customers->ensure_row( $this->user_id );
		( new LedgerService( new LedgerRepository(), $customers, new CampaignRepository() ) )->adjust( $this->user_id, 1150, 'seed', 1 );
		$customers->set_tier_state( $this->user_id, [ 'tier_id' => $gold ] );

		$this->campaign( 50, true, Status::ACTIVE, [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'wholesale' ] ] ] );
		$row = $this->row( $this->order( true ), LedgerSource::ORDER );

		$this->assertSame( [ 90, '1.50', $gold ], [ $row->get_points(), $row->get_tier_multiplier(), $row->get_tier_id() ] );
	}

	/** @group P-16 */
	public function test_an_order_that_is_not_a_renewal_gets_no_renewal_note() {
		$this->leave_today( 0 );
		$this->campaign( 50, true );
		$order_id = $this->order( false );

		$this->assertSame( [], preg_grep( '/renewal/i', $this->notes( $order_id ) ) );
	}

	/** @group BL-21 */
	public function test_an_open_renewal_stages_no_order_points_its_campaign_replaces() {
		$this->campaign( 50, true );
		$order_id = $this->order( true, 'on-hold' );

		$this->assertSame( 0, $this->pending( $order_id ) );

		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( 50, $this->row( $order_id, LedgerSource::RENEWAL )->get_points() );
		$this->assertNull( $this->row( $order_id, LedgerSource::ORDER ) );
		$this->assertSame( 0, $this->pending( $order_id ) );
	}

	/**
	 * @group BL-21
	 * @dataProvider open_orders_that_keep_order_points
	 */
	public function test_an_open_order_whose_order_points_stay_stages_them( bool $is_renewal, int $points, bool $replace_purchase, array $conditions ) {
		$this->campaign( $points, $replace_purchase, Status::ACTIVE, $conditions );

		$this->assertSame( 60, $this->pending( $this->order( $is_renewal, 'on-hold' ) ) );
	}

	public static function open_orders_that_keep_order_points(): array {
		return [
			'renewal on top of order points' => [ true, 50, false, [] ],
			'replacing campaign pays 0'      => [ true, 0, true, [] ],
			'replacing campaign misses'      => [ true, 50, true, [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'wholesale' ] ] ] ],
			'not a renewal'                  => [ false, 50, true, [] ],
		];
	}

	/**
	 * Classic checkout saves an early renewal before WooCommerce Subscriptions marks it as a renewal.
	 *
	 * @group BL-21
	 * @dataProvider early_renewals
	 */
	public function test_an_early_renewal_from_classic_checkout_stages_once_it_is_marked( bool $replace_purchase, array $conditions, ?string $ends_at, int $milestone, int $expected ) {
		$this->campaign( 50, $replace_purchase, Status::ACTIVE, $conditions, $ends_at );

		if ( $milestone > 0 ) {
			$this->milestone( $milestone );
		}

		$order = $this->check_out_early_renewal();
		$this->assertSame( $expected, $this->pending( $order->get_id() ) );

		// A card payment never passes through on-hold.
		$order->update_status( 'processing' );
		$this->assertSame( $expected, $this->pending( $order->get_id() ) );

		$order->update_status( 'completed' );
		$earned = array_sum( array_map( static fn( LedgerEntry $row ): int => $row->get_points(), ( new LedgerRepository() )->earn_rows_for_order( $order->get_id() ) ) );
		$this->assertSame( $expected + ( null !== $ends_at || [] !== $conditions ? 0 : 50 ), $earned );
	}

	public static function early_renewals(): array {
		$miss = [ [ 'type' => 'user_role', 'operator' => 'in', 'value' => [ 'wholesale' ] ] ];

		return [
			'replaced'                             => [ true, [], null, 0, 0 ],
			'replaced, with a milestone'           => [ true, [], null, 100, 100 ],
			'replacing one misses'                 => [ true, $miss, null, 0, 60 ],
			'replacing one misses, with milestone' => [ true, $miss, null, 100, 160 ],
			'replacing one ended'                  => [ true, [], gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), 0, 60 ],
			'on top of order points'               => [ false, [], null, 0, 60 ],
		];
	}

	/** @group BL-21 */
	public function test_a_paid_renewal_reopened_after_its_campaign_is_paused_stages_nothing() {
		$campaign = $this->campaign( 50, true );
		$order_id = $this->order( true, 'on-hold' );
		wc_get_order( $order_id )->update_status( 'completed' );

		( new CampaignRepository() )->update( $campaign, [ 'status' => Status::PAUSED ] );
		wc_get_order( $order_id )->update_status( 'on-hold' );

		$this->assertSame( 0, $this->pending( $order_id ) );
	}

	/**
	 * @group BL-21
	 * @dataProvider finished_statuses
	 */
	public function test_an_early_renewal_finished_during_checkout_stages_nothing( string $status ) {
		add_action(
			'woocommerce_checkout_order_processed',
			static function ( $order_id ) use ( $status ) {
				wc_get_order( $order_id )->update_status( $status );
			}
		);

		$this->assertSame( 0, $this->pending( $this->check_out_early_renewal()->get_id() ) );
	}

	public static function finished_statuses(): array {
		return [ [ 'completed' ], [ 'cancelled' ] ];
	}

	/** Runs classic checkout's hooks in order for an early renewal, as WooCommerce and WooCommerce Subscriptions fire them. */
	private function check_out_early_renewal(): \WC_Order {
		$order = $this->new_order();
		$save  = static function () use ( $order ) {
			$order->save();
			$order->update_meta_data( '_subscription_renewal', 123 );
		};

		add_filter( 'yay_tests_cart_contains_early_renewal', '__return_true' );
		add_action( 'woocommerce_checkout_create_order', $save );
		do_action( 'woocommerce_checkout_create_order', $order, [] );
		remove_action( 'woocommerce_checkout_create_order', $save );
		$order->save();
		do_action( 'woocommerce_checkout_order_processed', $order->get_id(), [], $order );

		return wc_get_order( $order->get_id() );
	}

	/** A campaign paying $points for the customer's first order. */
	private function milestone( int $points ): void {
		$now = Dates::now();

		( new CampaignRepository() )->insert(
			new Campaign( null, 'First order', 'first-' . wp_rand(), CampaignTrigger::FIRST_ORDER, Status::ACTIVE, 0, [ 'points' => $points ], [], null, null, false, null, $now, $now )
		);
	}

	/** An unsaved $60 order for the customer, with its items, as classic checkout builds one. */
	private function new_order(): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '60' );
		$product->save();

		$order = new \WC_Order();
		$order->set_customer_id( $this->user_id );
		$order->set_date_created( time() );
		$order->add_product( $product, 1 );
		$order->set_total( '60' );

		return $order;
	}

	/** The customer's cached pending points, after checking the order holds the same figure. */
	private function pending( int $order_id ): int {
		$customer = ( new CustomerRepository() )->find_by_user_id( $this->user_id );
		$pending  = null === $customer ? 0 : $customer->get_pending_points();

		$this->assertSame( PendingPoints::unreleased( wc_get_order( $order_id ) ), $pending );

		return $pending;
	}

	/** Sets the daily limit so the customer has $left points left today, after a plain order earned some. */
	private function leave_today( int $left ): void {
		$this->order( false );
		$earned = ( new LedgerRepository() )->points_earned_on_site_day( $this->user_id, Dates::now(), null );
		SettingsHelper::update_settings( [ 'max_points_per_day' => $earned + $left ] );
	}

	/** @return string[] */
	private function notes( int $order_id ): array {
		return array_map( static fn( $note ): string => $note->content, wc_get_order_notes( [ 'order_id' => $order_id ] ) );
	}

	private function row( int $order_id, string $source ): ?LedgerEntry {
		foreach ( ( new LedgerRepository() )->earn_rows_for_order( $order_id ) as $row ) {
			if ( $source === $row->get_source() ) {
				return $row;
			}
		}

		return null;
	}

	/** Refunds $amount off the order's one line, so the clawback has a refunded base to scale by. */
	private function refund( int $order_id, float $amount ): void {
		$items = wc_get_order( $order_id )->get_items();

		wc_create_refund(
			[
				'order_id'   => $order_id,
				'amount'     => $amount,
				'line_items' => [
					(int) key( $items ) => [
						'qty'          => 0,
						'refund_total' => $amount,
					],
				],
			]
		);
	}

	/** A $60 order, completed unless $status says otherwise, for the customer; a renewal one carries WooCommerce Subscriptions' renewal meta. */
	private function order( bool $is_renewal, string $status = 'completed' ): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '60' );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$order->add_product( $product, 1 );
		$order->calculate_totals();
		$order->set_date_created( time() - MINUTE_IN_SECONDS );

		if ( $is_renewal ) {
			$order->update_meta_data( '_subscription_renewal', 123 );
		}

		$order->save();
		$order->update_status( $status );

		return (int) $order->get_id();
	}

	private function campaign( int $points, bool $replace_purchase, string $status = Status::ACTIVE, array $conditions = [], ?string $ends_at = null ): int {
		$now = Dates::now();

		return ( new CampaignRepository() )->insert(
			new Campaign(
				null,
				'Renewal',
				'renewal-' . wp_rand(),
				CampaignTrigger::RENEWAL,
				$status,
				0,
				[
					'points'           => $points,
					'replace_purchase' => $replace_purchase,
				],
				$conditions,
				null,
				$ends_at,
				false,
				null,
				$now,
				$now
			)
		);
	}
}
