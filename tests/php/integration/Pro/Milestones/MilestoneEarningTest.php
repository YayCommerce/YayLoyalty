<?php
namespace YayTests\Integration\Pro\Milestones;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Points\Multiplier;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Integrations\YayCurrency\OrderRateSnapshot;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Pro\Milestones\MilestoneEarnRow;
use YayLoyalty\Pro\Milestones\MilestoneStanding;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

/**
 * A completed order pays each milestone step it takes its shopper to, once; refunds take back the steps the
 * shopper no longer reaches, whole.
 *
 * @group P-13
 */
final class MilestoneEarningTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'max_points_per_day' => null ] );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	public function test_a_first_order_pays_once() {
		$campaign = $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$order_id = $this->order( 60 );

		wc_get_order( $order_id )->update_status( 'processing' );
		wc_get_order( $order_id )->update_status( 'completed' );
		$this->order( 60 );

		$this->assertSame( [ 'ms_' . $campaign . '_1' => 100 ], $this->paid() );
	}

	/** @group P-30 */
	public function test_an_order_fully_refunded_before_completion_pays_no_milestone() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$order = $this->open_order( 60 );
		$this->refund( $order->get_id(), 60 );

		wc_get_order( $order->get_id() )->update_status( 'completed' );

		$this->assertSame( [], $this->paid() );
	}

	/** @group P-30 */
	public function test_a_fully_refunded_completed_order_uses_up_no_order_count_step() {
		$campaign = $this->campaign( CampaignTrigger::ORDER_COUNT, [ 'points' => 200, 'order_count' => 2, 'repeat' => false ] );
		$this->order( 10 );
		$refunded = $this->open_order( 60 );
		$this->refund( $refunded->get_id(), 60 );
		wc_get_order( $refunded->get_id() )->update_status( 'completed' );
		$this->assertSame( [], $this->paid() );

		$this->order( 10 );

		$this->assertSame( [ 'ms_' . $campaign . '_2' => 200 ], $this->paid() );
	}

	public function test_an_earlier_refunded_order_counts_as_the_first() {
		wc_get_order( $this->order( 60 ) )->update_status( 'refunded' );
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );

		$this->order( 60 );

		$this->assertSame( [], $this->paid() );
	}

	public function test_an_order_count_with_repeat_pays_every_fifth_order() {
		$campaign = $this->campaign(
			CampaignTrigger::ORDER_COUNT,
			[
				'points'      => 200,
				'order_count' => 5,
				'repeat'      => true,
			]
		);

		for ( $i = 1; $i <= 6; $i++ ) {
			$this->order( 10 );
		}

		$this->assertSame( [ 'ms_' . $campaign . '_5' => 200 ], $this->paid() );

		for ( $i = 7; $i <= 10; $i++ ) {
			$this->order( 10 );
		}

		$this->assertSame( 2, count( $this->paid() ) );
	}

	public function test_one_order_pays_two_spend_steps() {
		$this->order( 400 );
		$campaign = $this->spend_campaign( true );

		$order_id = $this->order( 700 );

		$this->assertSame(
			[
				'ms_' . $campaign . '_500000'  => 500,
				'ms_' . $campaign . '_1000000' => 500,
			],
			$this->paid()
		);
		$this->assertCount( 2, $this->milestone_rows( $order_id ) );
	}

	public function test_one_order_pays_a_first_order_and_spend_steps() {
		$first = $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$spend = $this->spend_campaign( true );

		$this->order( 1100 );

		$this->assertSame(
			[
				'ms_' . $first . '_1'       => 100,
				'ms_' . $spend . '_500000'  => 500,
				'ms_' . $spend . '_1000000' => 500,
			],
			$this->paid()
		);
	}

	/** @group B-16 */
	public function test_an_order_paying_several_steps_gets_one_note_per_campaign() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$this->spend_campaign( true );

		$order_id = $this->order( 1600 );
		$earned   = array_filter(
			array_column( wc_get_order_notes( [ 'order_id' => $order_id ] ), 'content' ),
			fn( string $note ): bool => 1 === preg_match( '/^Earned (100|500|1500) points/', $note )
		);

		sort( $earned );
		$this->assertCount( 2, $earned );
		$this->assertStringContainsString( 'Earned 100 points', $earned[0] );
		$this->assertStringContainsString( 'Earned 1500 points', $earned[1] );
	}

	public function test_an_order_paying_several_steps_sends_one_email_with_their_total() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$this->spend_campaign( true );
		$relayed = [];
		add_action(
			Emails::POINTS_EARNED_ACTION,
			function ( $entry_id ) use ( &$relayed ) {
				$relayed[] = ( new LedgerRepository() )->find( (int) $entry_id );
			}
		);

		$this->order( 1100 );

		$milestones = array_values( array_filter( $relayed, fn( LedgerEntry $row ): bool => LedgerSource::MILESTONE === $row->get_source() ) );
		$this->assertCount( 1, $milestones, 'Three steps, one email.' );

		$values = ( new \ReflectionMethod( PointsEarnedEmail::class, 'placeholder_values' ) );
		$values->setAccessible( true );
		$this->assertSame( SettingsHelper::format_number( 1100 ), $values->invoke( new PointsEarnedEmail(), $milestones[0] )['points'] );
	}

	/** @group P-57 */
	public function test_a_step_that_fails_still_announces_the_steps_paid_before_it() {
		$this->spend_campaign( true );
		$awarded = 0;
		$relayed = [];
		add_action(
			Emails::MILESTONES_AWARDED_ACTION,
			static function ( LedgerEntry $last ) use ( &$relayed ) {
				$relayed[] = $last->get_id();
			}
		);
		add_filter(
			EarningService::AWARD_POINTS_FILTER,
			static function ( $points, $trigger ) use ( &$awarded ) {
				if ( CampaignTrigger::SPEND_MILESTONE === $trigger && 2 === ++$awarded ) {
					throw new \RuntimeException( 'The second step fails.' );
				}

				return $points;
			},
			20,
			2
		);

		$rows = $this->milestone_rows( $this->order( 1100 ) );

		$this->assertCount( 1, $rows );
		$this->assertSame( [ $rows[0]->get_id() ], $relayed );
	}

	public function test_a_step_already_passed_is_not_back_paid() {
		$this->order( 600 );
		$this->spend_campaign( false );

		$this->order( 100 );

		$this->assertSame( [], $this->paid() );
	}

	public function test_ways_to_earn_hides_first_order_once_the_viewer_has_an_order() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$this->spend_campaign( false );
		$labels = fn( int $viewer ): array => array_column( ( new MilestoneEarnRow() )->add_rows( [], [], $viewer ), 'label' );

		$this->assertSame( [ 'First order', 'Spend $500' ], $labels( $this->user_id ) );
		$this->assertSame( [ 'First order', 'Spend $500' ], $labels( 0 ), 'A guest still sees it.' );

		wc_get_order( $this->order( 60 ) )->update_status( 'refunded' );

		$this->assertSame( [ 'Spend $500' ], $labels( $this->user_id ), 'A refunded first order still counts.' );
	}

	public function test_ways_to_earn_hides_a_one_time_step_the_viewer_already_reached() {
		$this->campaign(
			CampaignTrigger::ORDER_COUNT,
			[
				'points'      => 200,
				'order_count' => 2,
				'repeat'      => false,
			]
		);
		$this->spend_campaign( false );
		$labels = fn( int $viewer ): array => array_column( ( new MilestoneEarnRow() )->add_rows( [], [], $viewer ), 'label' );

		$this->order( 300 );
		$this->assertSame( [ 'Place 2 orders', 'Spend $500' ], $labels( $this->user_id ), 'Neither step is reached yet.' );

		$this->order( 100 );
		$this->assertSame( [ 'Spend $500' ], $labels( $this->user_id ), 'Two orders reach the one-time count step.' );

		$this->order( 100 );
		$this->assertSame( [], $labels( $this->user_id ), '$500 spent reaches the one-time spend step.' );
		$this->assertSame( [ 'Place 2 orders', 'Spend $500' ], $labels( 0 ), 'A guest still sees both.' );

		$this->spend_campaign( true );
		$this->assertSame( [ 'Spend $500' ], $labels( $this->user_id ), 'A repeating step stays listed.' );
	}

	public function test_a_claimed_open_order_pays_its_milestones_when_it_completes() {
		$first   = $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$spend   = $this->spend_campaign( false );
		$claimed = $this->claimed_guest_order( 'pending' );

		$claimed->update_status( 'completed' );

		$this->assertSame(
			[
				'ms_' . $first . '_1'      => 100,
				'ms_' . $spend . '_500000' => 500,
			],
			$this->paid(),
			'A claimed order counts as the shopper\'s own, though it was paid before the account existed.'
		);
	}

	public function test_claiming_a_completed_order_pays_its_milestones() {
		$first   = $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$claimed = $this->claimed_guest_order( 'completed' );

		// As AccountClaimOrder::claim() fires it once the claimed order is awarded.
		do_action( 'yayloyalty_order_claimed', $claimed );
		$this->assertSame( [ 'ms_' . $first . '_1' => 100 ], $this->paid() );

		$this->order( 60 );
		$this->assertSame( [ 'ms_' . $first . '_1' => 100 ], $this->paid(), 'The next order is no longer the first.' );
	}

	public function test_an_open_order_stages_the_milestones_it_would_pay_as_pending() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$this->spend_campaign( true );

		$first = $this->open_order( 600 );
		$this->assertSame( 600, $this->pending_bonus( $first ), 'First order and the $500 step.' );

		wc_get_order( $first->get_id() )->update_status( 'completed' );
		$this->assertSame( 0, ( new CustomerRepository() )->find_by_user_id( $this->user_id )->get_pending_points(), 'Completing releases the whole figure.' );

		$second = $this->open_order( 300 );
		$this->assertSame( 0, $this->pending_bonus( $second ), '$900 crosses no new step, and First order is behind the shopper.' );

		$third = $this->open_order( 500 );
		$this->assertSame( 500, $this->pending_bonus( $third ), 'Open orders never count for each other: $1,100 crosses $1,000.' );
	}

	public function test_an_order_saved_before_its_items_stages_its_milestones_once_it_has_them() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '60' );
		$product->save();

		// Saved empty first, as wc_create_order() and the admin's new order screen do.
		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$order->add_product( $product, 1 );
		$order->calculate_totals( false );
		$order->update_status( 'on-hold' );

		$this->assertSame( 100, $this->pending_bonus( wc_get_order( $order->get_id() ) ) );
	}

	public function test_a_checkout_order_paid_before_the_account_existed_never_counts_toward_a_milestone() {
		$this->earlier_order( 'store-api' );
		$first = $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$this->spend_campaign( false );

		$this->order( 60 );

		$this->assertSame( [ 'ms_' . $first . '_1' => 100 ], $this->paid(), 'A guest checkout order assigned later is neither a first order nor spend.' );
	}

	public function test_an_imported_order_paid_before_the_account_existed_still_counts() {
		$this->earlier_order( '' );
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$this->spend_campaign( false );

		$this->order( 60 );
		$this->assertSame( [], $this->paid(), 'A store moved from another platform keeps its history: $660 was past $500 before this order, and it is not the first.' );

		$this->assertSame( [], array_column( ( new MilestoneEarnRow() )->add_rows( [], [], $this->user_id ), 'label' ), 'Both one-time steps are behind the shopper.' );
	}

	public function test_a_first_order_behind_a_page_of_assigned_checkout_orders_is_still_found() {
		$this->earlier_order( '', 2 * DAY_IN_SECONDS );

		for ( $i = 0; $i < 10; $i++ ) {
			$this->earlier_order( 'checkout', DAY_IN_SECONDS );
		}

		$this->assertTrue( MilestoneStanding::has_order( $this->user_id ), 'The oldest order, an import, is read after the ten newer assigned ones.' );
	}

	public function test_another_currency_counts_at_the_rate_saved_on_the_order() {
		$spend = $this->spend_campaign( true );

		$this->foreign_order( 'GBP', 1000, null );
		$this->assertSame( [], $this->paid(), 'Without a saved rate an order in another currency counts nothing.' );

		$this->foreign_order( 'EUR', 300, '0.5' );
		$this->assertSame( [ 'ms_' . $spend . '_500000' => 500 ], $this->paid(), '€300 at 0.5 per base unit is $600.' );
	}

	public function test_orders_before_an_erase_never_count_toward_a_milestone() {
		$old = wc_get_order( $this->order( 600 ) );
		$old->set_date_created( time() - HOUR_IN_SECONDS );
		$old->save();
		update_user_meta( $this->user_id, ErasedAccount::META_KEY, Dates::offset( -30 * MINUTE_IN_SECONDS ) );
		$first = $this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		$spend = $this->spend_campaign( true );

		$this->order( 600 );

		$this->assertSame(
			[
				'ms_' . $first . '_1'      => 100,
				'ms_' . $spend . '_500000' => 500,
			],
			$this->paid(),
			'The first order after the erase pays as a first order, and spend starts from zero.'
		);
	}

	public function test_a_partial_refund_reverses_only_the_steps_no_longer_reached() {
		$campaign = $this->spend_campaign( true );
		$this->order( 600 );
		$second = $this->order( 500 );

		$this->refund( $second, 50 );
		$this->assertSame( 2, count( $this->paid() ), 'Spend 1050 still reaches step 2.' );

		$this->refund( $second, 200 );
		$this->assertSame( [ 'ms_' . $campaign . '_500000' => 500 ], $this->paid() );

		$this->order( 250 );
		$this->assertSame( 2, count( $this->paid() ), 'A later order crossing step 2 again pays it again.' );
	}

	public function test_a_raised_spend_amount_never_takes_back_steps_paid_under_the_old_one() {
		$campaign = $this->spend_campaign( true );
		$order_id = $this->order( 1100 );
		$this->assertCount( 2, $this->paid() );

		( new CampaignRepository() )->update( $campaign, [ 'config' => wp_json_encode( [ 'points' => 500, 'spend_amount' => 5000, 'repeat' => true ] ) ] );
		$this->refund( $order_id, 1 );

		$this->assertCount( 2, $this->paid(), 'Spend 1099 still reaches the 500 and 1000 steps it was paid for.' );

		$this->refund( $order_id, 200 );
		$this->assertSame( [ 'ms_' . $campaign . '_500000' => 500 ], $this->paid() );
	}

	/**
	 * Lite has no reconcile: a partial refund takes a milestone's share back, as it does for order points.
	 *
	 * @group B-15
	 */
	public function test_without_pro_a_partial_refund_takes_back_a_share_of_the_milestone() {
		$this->spend_campaign( false );
		$order_id = $this->order( 600 );

		remove_all_filters( 'yayloyalty_milestones_reconciled' );
		remove_all_actions( 'yayloyalty_order_reversed' );

		$row = $this->milestone_rows( $order_id )[0];
		$this->refund( $order_id, 150 );
		$this->assertSame( 125, ( new LedgerRepository() )->sum_refunded_for( $row, false ) );

		$this->refund( $order_id, 450 );
		$this->assertSame( 500, ( new LedgerRepository() )->sum_refunded_for( $row, false ), 'A full refund takes the rest.' );
	}

	public function test_a_step_re_earned_after_a_refund_is_reversed_again_by_the_same_order() {
		$this->spend_campaign( true );
		$first = $this->order( 600 );
		$this->refund( $first, 200 );
		$this->order( 200 );
		$this->assertCount( 1, $this->paid(), 'Spend 600 re-earns step 1 on the second order.' );

		wc_get_order( $first )->update_status( 'refunded' );

		$this->assertSame( [], $this->paid() );
	}

	public function test_another_orders_cancel_never_spends_the_key_of_its_own_rows() {
		$this->spend_campaign( true );
		$first = $this->order( 450 );
		$this->order( 100 );
		$this->assertCount( 1, $this->paid(), 'The second order crosses step 1.' );

		wc_get_order( $first )->update_status( 'cancelled' );
		$this->assertSame( [], $this->paid(), 'Spend 100 no longer reaches step 1.' );

		wc_get_order( $first )->update_status( 'completed' );
		$this->assertCount( 1, $this->paid(), 'Completing the first order again crosses step 1 again.' );

		wc_get_order( $first )->update_status( 'cancelled' );
		$this->assertSame( [], $this->paid() );
	}

	public function test_a_deleted_refund_restores_no_step_the_shopper_no_longer_reaches() {
		$this->spend_campaign( true );
		$order_id = $this->order( 600 );
		$first    = $this->refund( $order_id, 200 );
		$this->refund( $order_id, 300 );

		wc_get_order( $first )->delete( true );
		do_action( 'woocommerce_refund_deleted', $first, $order_id );

		$this->assertSame( [], $this->paid(), 'Spend 300 is still under step 1.' );
	}

	public function test_cancelling_the_crossing_order_reverses_its_steps() {
		$this->spend_campaign( true );
		$order_id = $this->order( 1100 );
		$this->assertCount( 2, $this->paid() );

		wc_get_order( $order_id )->update_status( 'cancelled' );

		$this->assertSame( [], $this->paid() );
	}

	public function test_a_full_refund_reverses_its_steps() {
		$this->spend_campaign( true );
		$order_id = $this->order( 600 );
		$this->assertCount( 1, $this->paid() );

		$this->refund( $order_id, 600 );

		$this->assertSame( [], $this->paid() );
	}

	public function test_deleting_a_partial_refund_restores_the_step() {
		$this->spend_campaign( true );
		$order_id  = $this->order( 600 );
		$refund_id = $this->refund( $order_id, 200 );
		$this->assertSame( [], $this->paid() );

		wc_get_order( $refund_id )->delete( true );
		do_action( 'woocommerce_refund_deleted', $refund_id, $order_id );

		$this->assertSame( 1, count( $this->paid() ) );
	}

	public function test_purchase_points_are_still_clawed_back_pro_rata() {
		$this->spend_campaign( true );
		$order_id = $this->order( 600 );

		$this->refund( $order_id, 300 );

		$purchase = null;

		foreach ( ( new LedgerRepository() )->earn_rows_for_order( $order_id ) as $row ) {
			if ( LedgerSource::ORDER === $row->get_source() ) {
				$purchase = $row;
			}
		}

		$this->assertSame( 600, $purchase->get_points() );
		$this->assertSame( 300, ( new LedgerRepository() )->sum_refunded_for( $purchase, false ) );
	}

	public function test_the_tier_multiplier_applies_to_a_milestone_row() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );
		add_filter( PointsEngine::MULTIPLIER_FILTER, fn() => new Multiplier( '2.00', null ) );

		$this->order( 60 );

		$this->assertSame( [ 200 ], array_values( $this->paid() ) );
	}

	public function test_a_guest_order_writes_no_milestone_row() {
		$this->campaign( CampaignTrigger::FIRST_ORDER, [ 'points' => 100 ] );

		$order_id = $this->order( 60, 0 );

		$this->assertSame( [], $this->milestone_rows( $order_id ) );
	}

	/**
	 * The shopper's live milestone rows: qualifier => points, for rows not wholly taken back.
	 *
	 * @return array<string, int>
	 */
	private function paid(): array {
		$ledger = new LedgerRepository();
		$paid   = [];

		foreach ( $ledger->earn_rows_by_source( $this->user_id, LedgerSource::MILESTONE ) as $row ) {
			if ( $row->get_points() > $ledger->sum_refunded_for( $row, false ) ) {
				$paid[ IdempotencyKey::qualifier_of( (string) $row->get_idempotency_key() ) ] = $row->get_points();
			}
		}

		ksort( $paid, SORT_NATURAL );

		return $paid;
	}

	/** @return LedgerEntry[] */
	private function milestone_rows( int $order_id ): array {
		return array_values(
			array_filter(
				( new LedgerRepository() )->earn_rows_for_order( $order_id ),
				fn( LedgerEntry $row ): bool => LedgerSource::MILESTONE === $row->get_source()
			)
		);
	}

	/** Refunds $amount off the order's one line, so purchase points have a refunded base to scale by. */
	private function refund( int $order_id, float $amount ): int {
		$items = wc_get_order( $order_id )->get_items();

		$refund = wc_create_refund(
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

		return (int) $refund->get_id();
	}

	/** A completed order of one $total line, for the shopper unless $user_id is given (0 for a guest). */
	private function order( float $total, ?int $user_id = null ): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $total );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $user_id ?? $this->user_id ] );
		$order->add_product( $product, 1 );
		$order->calculate_totals();
		$order->set_date_created( time() - MINUTE_IN_SECONDS );
		$order->save();
		$order->update_status( 'completed' );

		return (int) $order->get_id();
	}

	/** An on-hold order of one $total line for the shopper, staged as checkout stages it. */
	private function open_order( float $total ): \WC_Order {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $total );
		$product->save();

		// Saved once, with its items, as checkout saves it.
		$order = new \WC_Order();
		$order->set_customer_id( $this->user_id );
		$order->add_product( $product, 1 );
		$order->calculate_totals( false );
		$order->set_status( 'on-hold' );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/** What the order staged beyond its purchase preview: the milestone bonus. */
	private function pending_bonus( \WC_Order $order ): int {
		$purchase = EarningService::build()->preview( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) );

		return PendingPoints::unreleased( $order ) - ( $purchase->is_awarded() ? $purchase->get_points() : 0 );
	}

	/** A completed $600 order placed and paid $ago before the account and assigned to it later, made by $created_via ('' for an import). */
	private function earlier_order( string $created_via, int $ago = DAY_IN_SECONDS ): void {
		$order = wc_create_order( [ 'customer_id' => 0 ] );
		$order->set_created_via( $created_via );
		$order->set_total( 600 );
		$order->set_date_created( time() - $ago );
		$order->set_date_paid( time() - $ago );
		$order->set_status( 'completed' );
		$order->save();
		$order->set_customer_id( $this->user_id );
		$order->save();
	}

	/** A $600 guest order paid a day before the account, then claimed as AccountClaimOrder::claim() records it. */
	private function claimed_guest_order( string $status ): \WC_Order {
		$order = wc_create_order( [ 'customer_id' => 0 ] );
		$order->set_total( 600 );
		$order->set_date_paid( time() - DAY_IN_SECONDS );
		$order->set_status( $status );
		$order->save();
		$order->set_customer_id( $this->user_id );
		$order->save();
		update_user_meta( $this->user_id, AccountClaimOrder::CLAIMED_META, [ (int) $order->get_id() ] );

		return $order;
	}

	/** A completed order of $total in $currency for the shopper, with $rate saved as checkout saves it (null: none). */
	private function foreign_order( string $currency, float $total, ?string $rate ): void {
		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$order->set_currency( $currency );
		$order->set_total( $total );

		if ( null !== $rate ) {
			$order->update_meta_data( OrderRateSnapshot::META_KEY, $rate );
		}

		$order->save();
		$order->update_status( 'completed' );
	}

	private function spend_campaign( bool $repeat ): int {
		return $this->campaign(
			CampaignTrigger::SPEND_MILESTONE,
			[
				'points'       => 500,
				'spend_amount' => 500,
				'repeat'       => $repeat,
			]
		);
	}

	private function campaign( string $trigger, array $config ): int {
		$now = Dates::now();

		return ( new CampaignRepository() )->insert(
			new Campaign( null, $trigger, $trigger . '-' . wp_rand(), $trigger, Status::ACTIVE, 0, $config, [], null, null, false, null, $now, $now )
		);
	}
}
