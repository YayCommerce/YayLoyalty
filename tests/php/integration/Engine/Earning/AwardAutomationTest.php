<?php
namespace YayTests\Integration\Engine\Earning;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\LotStatus;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Models\Customer;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

/**
 * A workflow's award is one earn row per step, whatever happens between a retry and the first run.
 *
 * @group P-13
 */
final class AwardAutomationTest extends WP_UnitTestCase {

	private const STEP = 4503599627370495;

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();

		// Created by an admin, so the built-in signup campaign (self-registration only) awards nothing.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
	}

	public function test_a_step_awards_once_across_a_retry_and_a_replay() {
		$first  = $this->award( self::STEP );
		$retry  = $this->award( self::STEP );
		$replay = EarningService::build()->award_automation( $this->user_id, 999, self::STEP );

		$this->assertSame( Outcome::AWARDED, $first->get_status() );
		$this->assertSame( LedgerType::EARN, $first->get_entry()->get_type() );
		$this->assertSame( LedgerSource::AUTOMATION, $first->get_entry()->get_source() );
		$this->assertSame( ReferenceType::AUTOMATION, $first->get_entry()->get_reference_type() );
		$this->assertNull( $first->get_entry()->get_order_id() );

		foreach ( [ $retry, $replay ] as $again ) {
			$this->assertSame( Outcome::DUPLICATE, $again->get_status() );
			$this->assertSame( $first->get_entry()->get_id(), $again->get_entry()->get_id() );
			$this->assertSame( 50, $again->get_entry()->get_points() );
			$this->assertSame( 50, $again->get_entry()->get_balance_after() );
		}

		$this->assertSame( 50, $this->customer()->get_balance() );
		$this->assertSame( 50, $this->customer()->get_lifetime_earned() );
		$this->assertSame( 50, $this->open_lot_points() );
		$this->assertSame( 50, ( new LedgerRepository() )->window_total( $this->user_id, Dates::offset( -DAY_IN_SECONDS ), Dates::offset( DAY_IN_SECONDS ) ) );
	}

	public function test_another_step_awards_again() {
		$this->award( self::STEP );
		$this->award( self::STEP - 1 );

		$this->assertSame( 100, $this->customer()->get_balance() );
	}

	public function test_a_retry_after_the_customer_opted_out_answers_with_the_first_award() {
		$first = $this->award( self::STEP );
		update_user_meta( $this->user_id, ProgramGate::META_OPTED_OUT, 1 );

		$this->assertSame( $first->get_entry()->get_id(), $this->award( self::STEP )->get_entry()->get_id() );
		$this->assertSame( ProgramGate::REASON_OPTED_OUT, $this->award( self::STEP - 1 )->get_reason() );
		$this->assertSame( 50, $this->customer()->get_balance() );
	}

	public function test_a_refund_of_another_order_leaves_the_award_alone() {
		$this->award( self::STEP );

		$product = new \WC_Product_Simple();
		$product->set_regular_price( '20' );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$order->add_product( $product );
		$order->calculate_totals();
		$order->update_status( 'completed' );
		$this->assertGreaterThan( 50, $this->customer()->get_balance() );

		wc_create_refund(
			[
				'order_id' => $order->get_id(),
				'amount'   => $order->get_total(),
			]
		);

		$this->assertSame( 50, $this->customer()->get_balance() );
		$this->assertSame( 50, $this->open_lot_points() );
	}

	public function test_the_award_is_not_todays_earning() {
		$this->award( self::STEP );

		$this->assertSame( 0, ( new LedgerRepository() )->points_earned_on_site_day( $this->user_id, Dates::now(), null ) );
	}

	private function award( int $reference_id ): Outcome {
		return EarningService::build()->award_automation( $this->user_id, 50, $reference_id );
	}

	private function customer(): Customer {
		return ( new CustomerRepository() )->find_by_user_id( $this->user_id );
	}

	private function open_lot_points(): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(remaining), 0) FROM `' . esc_sql( Table::name( 'lots' ) ) . '` WHERE user_id = %d AND status = %s',
				$this->user_id,
				LotStatus::OPEN
			)
		);
	}
}
