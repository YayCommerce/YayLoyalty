<?php
namespace YayTests\Integration\Pro\Licence;

use WP_UnitTestCase;
use YayLoyalty\Engine\Admin\OrderMissingPoints;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Helpers\EmailsHelper;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Pro\Licence\PauseGate;
use YayLoyalty\Pro\Licence\PauseLog;
use YayLoyalty\Pro\Services\TierRunner;
use YayLoyalty\Pro\Services\TierSweep;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

/**
 * While paused nothing earns, no loyalty email goes out and tier runs wait; refunds still take back.
 * What started inside a pause never earns, and an expired key is no pause.
 *
 * @group P-17
 */
final class PauseGateTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		delete_option( PauseLog::OPTION );
		delete_option( EmailQueue::OPTION );
		SettingsHelper::update_settings( [ 'max_points_per_day' => null ] );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		// The mailer outlives the hooks each test resets, so woocommerce_email may not fire again.
		WC()->mailer();
		PauseGate::register_email_filters();
	}

	public function test_while_paused_an_order_and_a_signup_earn_nothing_and_emails_are_held() {
		$this->pause();

		$order_id = $this->complete( $this->place( 100, MINUTE_IN_SECONDS ) );
		$signup   = EarningService::build()->award( CampaignTrigger::SIGNUP, ContextFactory::from_user( $this->user_id, Dates::now() ) );

		$this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
		$this->assertContains( 'No points earned: Earned nothing while Pro had no active licence.', $this->notes( $order_id ) );
		$this->assertSame( Outcome::SKIPPED, $signup->get_status() );
		$this->assertSame( PauseGate::REASON_LICENCE_PAUSED, $signup->get_reason() );
		$this->assertFalse( EmailsHelper::registered_emails()[ PointsEarnedEmail::ID ]->is_enabled() );

		$sent = did_action( Emails::POINTS_ADJUSTED_ACTION );
		EmailQueue::send( Emails::POINTS_ADJUSTED_ACTION, 77 );

		$this->assertSame( $sent, did_action( Emails::POINTS_ADJUSTED_ACTION ) );
		$this->assertCount( 1, get_option( EmailQueue::OPTION ) );
	}

	public function test_an_email_triggered_during_the_pause_is_dropped() {
		$this->pause();

		EmailQueue::queue( Emails::POINTS_ADJUSTED_ACTION, 78 );

		$this->assertFalse( as_has_scheduled_action( EmailQueue::SEND_ACTION ) );
		$this->assertFalse( get_option( EmailQueue::OPTION ) );
	}

	public function test_an_order_placed_inside_a_closed_pause_never_earns() {
		update_option(
			PauseLog::OPTION,
			[
				[
					'from' => Dates::offset( -2 * HOUR_IN_SECONDS ),
					'to'   => Dates::offset( -HOUR_IN_SECONDS ),
				],
			]
		);

		$order_id = $this->complete( $this->place( 100, 90 * MINUTE_IN_SECONDS ) );

		$this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
		$this->assertContains( 'No points earned: Placed while Pro had no active licence, so it never earns.', $this->notes( $order_id ) );
		$this->assertNotEmpty( ( new LedgerRepository() )->earn_rows_for_order( $this->complete( $this->place( 100, MINUTE_IN_SECONDS ) ) ) );
	}

	public function test_a_refund_during_the_pause_takes_back_at_once() {
		$order_id = $this->complete( $this->place( 100, MINUTE_IN_SECONDS ) );
		$ledger   = new LedgerRepository();
		$row      = $ledger->earn_rows_for_order( $order_id )[0];
		$this->pause();

		$items = wc_get_order( $order_id )->get_items();
		wc_create_refund(
			[
				'order_id'   => $order_id,
				'amount'     => 100.0,
				'line_items' => [
					(int) key( $items ) => [
						'qty'          => 0,
						'refund_total' => 100.0,
					],
				],
			]
		);

		$this->assertSame( $row->get_points(), $ledger->sum_refunded_for( $row, false ) );
	}

	public function test_while_paused_the_tier_run_waits() {
		SettingsHelper::update_settings( [ 'tiers_enabled' => true ] );
		TierSweep::request( TierSweep::MODE_REEVALUATE );
		$this->pause();

		( new TierRunner() )->run();

		$this->assertSame( 0, TierSweep::current()['after_user_id'] );
		$this->assertTrue( TierSweep::is_pending() );

		update_option( 'yayloyalty_license_key', 'tests-placeholder' );
		( new TierRunner() )->run();

		$this->assertFalse( TierSweep::is_pending() );
	}

	public function test_an_expired_key_keeps_earning() {
		update_option( 'yayloyalty_license_info', '{"license":"valid","expires":"2020-01-01"}' );

		$order_id = $this->complete( $this->place( 100, MINUTE_IN_SECONDS ) );

		$this->assertNotEmpty( ( new LedgerRepository() )->earn_rows_for_order( $order_id ) );
	}

	private function pause(): void {
		delete_option( 'yayloyalty_license_key' );
		$this->assertTrue( PauseLog::is_paused() );
	}

	private function place( float $total, int $created_ago ): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( (string) $total );
		$product->save();

		$order = wc_create_order( [ 'customer_id' => $this->user_id ] );
		$order->add_product( $product, 1 );
		$order->calculate_totals();
		$order->set_date_created( time() - $created_ago );
		$order->save();

		return (int) $order->get_id();
	}

	private function complete( int $order_id ): int {
		wc_get_order( $order_id )->update_status( 'completed' );

		return $order_id;
	}

	/** @return string[] */
	private function notes( int $order_id ): array {
		return array_map( static fn( $note ): string => $note->content, wc_get_order_notes( [ 'order_id' => $order_id ] ) );
	}

	public function test_the_order_screen_names_the_pause_reasons_in_words() {
		$this->assertSame( 'Earned nothing while Pro had no active licence.', OrderMissingPoints::reason_label( PauseGate::REASON_LICENCE_PAUSED ) );
		$this->assertSame( 'Placed while Pro had no active licence, so it never earns.', OrderMissingPoints::reason_label( PauseGate::REASON_STARTED_WHILE_PAUSED ) );
		$this->assertSame( 'The customer opted out of the program.', OrderMissingPoints::reason_label( ProgramGate::REASON_OPTED_OUT ) );
	}
}
