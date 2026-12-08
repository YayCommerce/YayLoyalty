<?php
namespace YayTests\Integration\Pro\Tiers;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Models\Tier;
use YayLoyalty\Pro\Services\OrderTierSnapshot;
use YayLoyalty\Pro\YayLoyaltyPro;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\Dates;

/**
 * Every award from one order pays at the tier the customer held when it was placed (R-25). Gold ×1.50 from
 * 1 000 points, Platinum ×2.00 from 1 170; the customer starts Gold at 1 150, and a $100 order earns 100.
 *
 * @group P-16
 */
final class OrderTierAwardsTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	/** @var int */
	private $gold;

	/** @var int */
	private $platinum;

	public function set_up() {
		parent::set_up();

		if ( ! class_exists( YayLoyaltyPro::class ) ) {
			$this->markTestSkipped( 'Pro is not booted on this site.' );
		}

		SettingsHelper::update_settings( [ 'tiers_enabled' => true, 'max_points_per_day' => null ] );

		$tiers = new TierRepository();
		foreach ( $tiers->live() as $tier ) {
			$tiers->soft_delete( (int) $tier->get_id(), Dates::now() );
		}
		$this->gold     = $this->tier( 'Gold', 1000, '1.50' );
		$this->platinum = $this->tier( 'Platinum', 1170, '2.00' );
		$tiers->rerank();

		$this->user_id = $this->customer( 1150, $this->gold );
	}

	public function test_the_brief_example_pays_150_and_300_and_promotes_after() {
		$this->milestone( 200 );
		$order_id = $this->complete( $this->place( 100 ) );

		$this->assertSame( [ 150, '1.50', $this->gold ], $this->paid( $order_id, LedgerSource::ORDER ) );
		$this->assertSame( [ 300, '1.50', $this->gold ], $this->paid( $order_id, LedgerSource::MILESTONE ) );
		$this->assertSame( $this->platinum, $this->tier_of( $this->user_id ) );
		$this->assertContains( 'Points for this order use the Gold tier (×1.5), the tier held when it was placed.', $this->notes( $order_id ) );
	}

	public function test_the_next_order_earns_at_the_new_tier() {
		$this->complete( $this->place( 100 ) );
		$next = $this->complete( $this->place( 100 ) );

		$this->assertSame( [ 200, '2.00', $this->platinum ], $this->paid( $next, LedgerSource::ORDER ) );
	}

	public function test_a_tier_change_between_placing_and_completing_keeps_the_placed_tier() {
		$up   = $this->place( 100 );
		$down = $this->place( 100 );

		( new CustomerRepository() )->set_tier_state( $this->user_id, [ 'tier_id' => $this->platinum ] );
		$this->next_request( $this->user_id );
		$this->complete( $up );
		( new CustomerRepository() )->set_tier_state( $this->user_id, [ 'tier_id' => null ] );
		$this->next_request( $this->user_id );
		$this->complete( $down );

		$this->assertSame( 150, $this->paid( $up, LedgerSource::ORDER )[0] );
		$this->assertSame( 150, $this->paid( $down, LedgerSource::ORDER )[0] );
	}

	public function test_an_order_placed_tierless_pays_x1_after_a_promotion() {
		$user_id  = $this->customer( 0, null );
		$order_id = $this->place( 100, $user_id );

		( new CustomerRepository() )->set_tier_state( $user_id, [ 'tier_id' => $this->gold ] );
		$this->next_request( $user_id );
		$this->complete( $order_id );

		$this->assertSame( [ 100, null, null ], $this->paid( $order_id, LedgerSource::ORDER ) );
	}

	public function test_an_edited_multiplier_keeps_the_placed_factor() {
		$order_id = $this->place( 100 );

		( new TierRepository() )->update( $this->gold, [ 'multiplier' => '1.75' ] );
		$this->next_request( $this->user_id );
		$this->complete( $order_id );

		$this->assertSame( 150, $this->paid( $order_id, LedgerSource::ORDER )[0] );
	}

	public function test_a_deleted_tier_keeps_the_placed_factor_and_tier() {
		$order_id = $this->place( 100 );

		( new TierRepository() )->soft_delete( $this->gold, Dates::now() );
		$this->next_request( $this->user_id );
		$this->complete( $order_id );

		$this->assertSame( [ 150, '1.50', $this->gold ], $this->paid( $order_id, LedgerSource::ORDER ) );
	}

	public function test_tiers_turned_off_before_completing_pay_x1() {
		$order_id = $this->place( 100 );

		SettingsHelper::update_settings( [ 'tiers_enabled' => false ] );
		$this->complete( $order_id );

		$this->assertSame( [ 100, null, null ], $this->paid( $order_id, LedgerSource::ORDER ) );
	}

	public function test_an_order_without_a_snapshot_reads_the_live_tier_per_award() {
		$this->milestone( 200 );
		remove_action( 'woocommerce_new_order', [ OrderTierSnapshot::class, 'on_new_order' ], 1 );
		$order_id = $this->place( 100 );
		add_action( 'woocommerce_new_order', [ OrderTierSnapshot::class, 'on_new_order' ], 1, 2 );

		$this->assertSame( '', wc_get_order( $order_id )->get_meta( OrderTierSnapshot::META_KEY ) );
		$this->complete( $order_id );

		$this->assertSame( 150, $this->paid( $order_id, LedgerSource::ORDER )[0] );
		$this->assertSame( 400, $this->paid( $order_id, LedgerSource::MILESTONE )[0] );
		$this->assertNotContains( 'Points for this order use the Gold tier (×1.5), the tier held when it was placed.', $this->notes( $order_id ) );
	}

	public function test_an_award_without_an_order_reads_the_live_tier() {
		$campaign = ( new CampaignRepository() )->find_campaign( $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 10 ] ) );
		$ctx      = \YayLoyalty\Engine\Points\ContextFactory::from_user( $this->user_id, Dates::now() );

		$multiplier = apply_filters( PointsEngine::MULTIPLIER_FILTER, \YayLoyalty\Engine\Points\Multiplier::none(), $campaign, $ctx );

		$this->assertSame( '1.50', $multiplier->get_factor() );
	}

	public function test_two_orders_in_one_request_each_pay_their_own_placed_tier() {
		$first  = $this->place( 100 );
		$second = $this->place( 100 );

		$this->complete( $first );
		$this->complete( $second );

		$this->assertSame( $this->platinum, $this->tier_of( $this->user_id ) );
		$this->assertSame( 150, $this->paid( $second, LedgerSource::ORDER )[0] );
	}

	public function test_pending_points_stage_at_the_placed_tier() {
		$order = wc_get_order( $this->place( 100 ) );
		$order->update_status( 'on-hold' );

		$this->assertSame( 150, PendingPoints::unreleased( wc_get_order( $order->get_id() ) ) );
	}

	public function test_classic_checkout_stages_the_snapshot() {
		$order = new \WC_Order();
		$order->set_customer_id( $this->user_id );

		do_action( 'woocommerce_checkout_create_order', $order, [] );

		$this->assertSame( [ 'user_id' => $this->user_id, 'tier_id' => $this->gold, 'multiplier' => '1.50' ], $order->get_meta( OrderTierSnapshot::META_KEY ) );
	}

	public function test_a_block_draft_takes_the_tier_held_when_placed() {
		$order = wc_get_order( $this->place( 100 ) );
		$order->set_status( 'checkout-draft' );
		$order->save();

		( new CustomerRepository() )->set_tier_state( $this->user_id, [ 'tier_id' => $this->platinum ] );
		do_action( 'woocommerce_store_api_checkout_update_order_meta', $order );

		$this->assertSame( $this->platinum, $order->get_meta( OrderTierSnapshot::META_KEY )['tier_id'] );
	}

	public function test_admin_and_renewal_orders_take_a_snapshot_when_created() {
		$order_id = $this->place( 100 );

		$this->assertSame( $this->gold, wc_get_order( $order_id )->get_meta( OrderTierSnapshot::META_KEY )['tier_id'] );
	}

	/** WooCommerce's order attribution saves an admin-created order at new_order priority 2, which runs its status change and award. */
	public function test_an_admin_order_saved_as_completed_snapshots_before_the_award() {
		$this->milestone( 200 );
		$resave = static function ( $order_id, $order ) {
			$order->save();
		};
		add_action( 'woocommerce_new_order', $resave, 2, 2 );

		$product = new \WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->save();
		$order = new \WC_Order();
		$order->set_status( 'auto-draft' );
		$order->save();
		$order = wc_get_order( $order->get_id() );
		$order->set_customer_id( $this->user_id );
		$order->add_product( $product, 1 );
		$order->calculate_totals();
		$order->set_status( 'completed' );
		$order->save();
		remove_action( 'woocommerce_new_order', $resave, 2 );
		$order_id = (int) $order->get_id();

		$this->assertSame( $this->gold, wc_get_order( $order_id )->get_meta( OrderTierSnapshot::META_KEY )['tier_id'] );
		$this->assertSame( [ 150, '1.50', $this->gold ], $this->paid( $order_id, LedgerSource::ORDER ) );
		$this->assertSame( [ 300, '1.50', $this->gold ], $this->paid( $order_id, LedgerSource::MILESTONE ) );
		$this->assertContains( 'Points for this order use the Gold tier (×1.5), the tier held when it was placed.', $this->notes( $order_id ) );
	}

	public function test_a_tierless_customer_gets_a_tierless_snapshot() {
		$order_id = $this->place( 100, $this->customer( 0, null ) );

		$this->assertNull( wc_get_order( $order_id )->get_meta( OrderTierSnapshot::META_KEY )['tier_id'] );
	}

	public function test_guests_and_tiers_off_get_no_snapshot() {
		$guest = $this->place( 100, 0 );
		SettingsHelper::update_settings( [ 'tiers_enabled' => false ] );
		$off = $this->place( 100 );

		$this->assertSame( '', wc_get_order( $guest )->get_meta( OrderTierSnapshot::META_KEY ) );
		$this->assertSame( '', wc_get_order( $off )->get_meta( OrderTierSnapshot::META_KEY ) );
	}

	public function test_the_snapshot_is_never_rewritten_after_placement() {
		$order_id = $this->place( 100 );

		( new CustomerRepository() )->set_tier_state( $this->user_id, [ 'tier_id' => $this->platinum ] );
		$order = wc_get_order( $order_id );
		$order->update_status( 'processing' );
		do_action( 'woocommerce_store_api_checkout_update_order_meta', $order );

		$this->assertSame( $this->gold, wc_get_order( $order_id )->get_meta( OrderTierSnapshot::META_KEY )['tier_id'] );
	}

	/** A pending or failed order checked out again, at classic or block checkout or the pay-for-order page, takes the tier held then. */
	public function test_an_unpaid_order_checked_out_again_takes_the_tier_held_then() {
		foreach ( [ 'pending' => 'woocommerce_checkout_create_order', 'failed' => 'woocommerce_store_api_checkout_update_order_meta', 'pending ' => 'woocommerce_before_pay_action' ] as $status => $hook ) {
			$this->user_id = $this->customer( 1150, $this->gold );
			$order_id      = $this->place( 100 );
			$order         = wc_get_order( $order_id );
			$order->set_status( trim( $status ) );
			$order->save();

			( new CustomerRepository() )->set_tier_state( $this->user_id, [ 'tier_id' => $this->platinum ] );
			$this->next_request( $this->user_id );
			$order = wc_get_order( $order_id );
			do_action( $hook, $order, [] );
			$order->save();
			$this->complete( $order_id );

			$this->assertSame( [ 200, '2.00', $this->platinum ], $this->paid( $order_id, LedgerSource::ORDER ), $hook );
		}
	}

	public function test_subscriptions_never_copies_the_snapshot_to_a_renewal() {
		$data = apply_filters( 'wc_subscriptions_renewal_order_data', [ OrderTierSnapshot::META_KEY => [ 'tier_id' => 1 ], '_other' => 1 ] );

		$this->assertSame( [ '_other' => 1 ], $data );
	}

	public function test_a_reassigned_order_earns_at_its_new_owners_live_tier() {
		$order    = wc_get_order( $this->place( 100 ) );
		$other    = $this->customer( 0, null );
		$order->set_customer_id( $other );
		$order->save();

		$this->assertSame( [ 100, null, null ], $this->paid( $this->complete( (int) $order->get_id() ), LedgerSource::ORDER ) );
	}

	public function test_the_per_order_cap_applies_after_the_multiplier() {
		$purchase = ( new CampaignRepository() )->find_default_purchase();
		( new CampaignRepository() )->update( (int) $purchase->get_id(), [ 'config' => wp_json_encode( array_merge( $purchase->get_config(), [ 'max_points_per_order' => 120 ] ) ) ] );

		$order_id = $this->complete( $this->place( 100 ) );

		$this->assertSame( 120, $this->paid( $order_id, LedgerSource::ORDER )[0] );
	}

	public function test_the_daily_limit_clamps_each_award_in_turn() {
		SettingsHelper::update_settings( [ 'max_points_per_day' => 200 ] );
		$this->milestone( 200 );

		$order_id = $this->complete( $this->place( 100 ) );

		$this->assertSame( 150, $this->paid( $order_id, LedgerSource::ORDER )[0] );
		$this->assertSame( 50, $this->paid( $order_id, LedgerSource::MILESTONE )[0] );
		$this->assertContains( '250 points were held back by an earning limit.', $this->notes( $order_id ) );
	}

	public function test_a_used_up_daily_limit_writes_nothing() {
		SettingsHelper::update_settings( [ 'max_points_per_day' => 150 ] );
		$this->complete( $this->place( 100 ) );

		$order_id = $this->complete( $this->place( 100 ) );

		$this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
	}

	public function test_a_full_refund_takes_back_150_and_300() {
		$this->milestone( 200 );
		$order_id = $this->complete( $this->place( 100 ) );

		$this->refund( $order_id, 100.0 );

		$this->assertSame( 150, $this->refunded( $order_id, LedgerSource::ORDER ) );
		$this->assertSame( 300, $this->refunded( $order_id, LedgerSource::MILESTONE ) );
	}

	public function test_a_half_refund_takes_back_half_the_order_points() {
		$order_id = $this->complete( $this->place( 100 ) );

		$this->refund( $order_id, 50.0 );

		$this->assertSame( 75, $this->refunded( $order_id, LedgerSource::ORDER ) );
	}

	public function test_after_a_refund_the_next_order_uses_the_tier_held_when_it_is_placed() {
		$first = $this->complete( $this->place( 100 ) );
		$this->refund( $first, 100.0 );

		$tier  = $this->tier_of( $this->user_id );
		$next  = $this->complete( $this->place( 100 ) );
		$saved = wc_get_order( $next )->get_meta( OrderTierSnapshot::META_KEY );

		$this->assertSame( $tier, $saved['tier_id'] );
		$this->assertSame( $saved['tier_id'], $this->paid( $next, LedgerSource::ORDER )[2] );
	}

	public function test_a_cancelled_order_takes_back_each_rows_own_points_and_a_restore_pays_nothing_again() {
		$this->milestone( 200 );
		$order_id = $this->complete( $this->place( 100 ) );

		wc_get_order( $order_id )->update_status( 'cancelled' );

		$this->assertSame( 150, $this->refunded( $order_id, LedgerSource::ORDER ) );
		$this->assertSame( 300, $this->refunded( $order_id, LedgerSource::MILESTONE ) );

		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( 0, $this->net( $order_id, LedgerSource::ORDER ) );
		$this->assertSame( 0, $this->net( $order_id, LedgerSource::MILESTONE ) );
	}

	public function test_without_the_tier_multiplier_a_snapshot_order_pays_x1() {
		$order_id = $this->place( 100 );

		remove_all_filters( PointsEngine::MULTIPLIER_FILTER );
		$this->complete( $order_id );

		$this->assertSame( [ 100, null, null ], $this->paid( $order_id, LedgerSource::ORDER ) );
	}

	/** @return array{0: int, 1: string|null, 2: int|null} Points, multiplier and tier of the order's row from $source. */
	private function paid( int $order_id, string $source ): array {
		$row = $this->row( $order_id, $source );
		$this->assertNotNull( $row, 'No ' . $source . ' row on order #' . $order_id );

		return [ $row->get_points(), $row->get_tier_multiplier(), $row->get_tier_id() ];
	}

	private function row( int $order_id, string $source ): ?LedgerEntry {
		foreach ( ( new LedgerRepository() )->earn_rows_for_order( $order_id ) as $row ) {
			if ( $source === $row->get_source() ) {
				return $row;
			}
		}

		return null;
	}

	private function refunded( int $order_id, string $source ): int {
		return ( new LedgerRepository() )->sum_refunded_for( $this->row( $order_id, $source ), false );
	}

	private function net( int $order_id, string $source ): int {
		$net    = 0;
		$ledger = new LedgerRepository();

		foreach ( $ledger->earn_rows_for_order( $order_id ) as $row ) {
			if ( $source === $row->get_source() ) {
				$net += $row->get_points() - $ledger->sum_refunded_for( $row, false );
			}
		}

		return $net;
	}

	/** @return string[] */
	private function notes( int $order_id ): array {
		return array_map( static fn( $note ): string => $note->content, wc_get_order_notes( [ 'order_id' => $order_id ] ) );
	}

	/** Placing and completing run in separate requests: drop the tier multiplier this request read. */
	private function next_request( int $user_id ): void {
		do_action( 'yayloyalty_tier_changed', $user_id );
	}

	private function tier_of( int $user_id ): ?int {
		return ( new CustomerRepository() )->find_by_user_id( $user_id )->get_tier_id();
	}

	/** A pending order of one $total line, as checkout or an admin creates it; $user_id 0 for a guest. */
	private function place( float $total, ?int $user_id = null ): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $total );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $user_id ?? $this->user_id ] );
		$order->add_product( $product, 1 );
		$order->calculate_totals();
		$order->set_date_created( time() - MINUTE_IN_SECONDS );
		$order->save();

		return (int) $order->get_id();
	}

	private function complete( int $order_id ): int {
		wc_get_order( $order_id )->update_status( 'completed' );

		return $order_id;
	}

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

	/** A customer with $points of tier progress, put in $tier_id. */
	private function customer( int $points, ?int $tier_id ): int {
		wp_set_current_user( 1 );
		$user_id   = self::factory()->user->create( [ 'role' => 'customer' ] );
		$customers = new CustomerRepository();
		$customers->ensure_row( $user_id );

		if ( $points > 0 ) {
			( new LedgerService( new LedgerRepository(), $customers, new CampaignRepository() ) )->adjust( $user_id, $points, 'seed', 1 );
		}

		$customers->set_tier_state( $user_id, [ 'tier_id' => $tier_id ] );

		return $user_id;
	}

	private function tier( string $name, int $threshold, string $multiplier ): int {
		$now = Dates::now();

		return ( new TierRepository() )->insert( new Tier( null, $name, $threshold, 0, $multiplier, 0, '#CD7F32', $now, $now, null ) );
	}

	private function milestone( int $points ): int {
		return $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => $points ] );
	}

	private function campaign( string $trigger, array $config ): int {
		$now = Dates::now();

		return ( new CampaignRepository() )->insert(
			new Campaign( null, $trigger, $trigger . '-' . wp_rand(), $trigger, Status::ACTIVE, 0, $config, [], null, null, false, null, $now, $now )
		);
	}
}
