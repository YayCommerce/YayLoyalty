<?php
namespace YayTests\Integration\Pro\Licence;

use ActionScheduler;
use ActionScheduler_Store;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Expiry\ExpiryRunner;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Pro\Enums\ReferralStatus;
use YayLoyalty\Pro\Licence\PauseLog;
use YayLoyalty\Pro\Licence\ResumeJob;
use YayLoyalty\Pro\Referrals\ReferralRunner;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;
use YayTests\Integration\Pro\Referrals\ReferralTestCase;

require_once dirname( __DIR__ ) . '/Referrals/ReferralTestCase.php';

/**
 * On activation the resume job awards orders placed before the pause that completed during it, pays referral holds
 * that came due and sends the emails held back.
 *
 * @group P-17
 */
final class ResumeJobTest extends ReferralTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( PauseLog::OPTION );
		delete_option( EmailQueue::OPTION );
		SettingsHelper::update_settings( [ 'max_points_per_day' => null ] );
		ExpiryRunner::unschedule_group();
	}

	public function tear_down() {
		ExpiryRunner::unschedule_group();
		parent::tear_down();
	}

	public function test_an_order_placed_before_the_pause_and_completed_during_it_earns_once_on_activation() {
		$order_id = $this->complete_order( 100.0, 'friend@example.test', 'processing' );
		$this->pause();
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->assertSame( [], $this->order_rows( $order_id ) );

		$this->resume();

		$this->assertCount( 1, $this->order_rows( $order_id ) );

		ResumeJob::run( $this->pause_start(), 1 );

		$this->assertCount( 1, $this->order_rows( $order_id ) );
	}

	/** @group P-30 */
	public function test_an_order_refunded_in_part_and_completed_during_the_pause_earns_on_what_was_kept() {
		$order_id = $this->complete_order( 100.0, 'friend@example.test', 'processing' );
		$this->pause();
		wc_create_refund(
			[
				'order_id'   => $order_id,
				'amount'     => 40,
				'line_items' => [ (int) key( wc_get_order( $order_id )->get_items() ) => [ 'qty' => 0, 'refund_total' => 40 ] ],
			]
		);
		wc_get_order( $order_id )->update_status( 'completed' );

		$this->resume();

		$this->assertSame( [ 60 ], array_map( static fn( $row ): int => $row->get_points(), $this->order_rows( $order_id ) ) );
	}

	public function test_an_order_refunded_during_the_pause_earns_nothing_on_activation() {
		$order_id = $this->complete_order( 100.0, 'friend@example.test', 'processing' );
		$this->pause();
		wc_get_order( $order_id )->update_status( 'refunded' );

		$this->resume();

		$this->assertSame( [], $this->order_rows( $order_id ) );
	}

	public function test_an_order_completed_before_the_pause_and_edited_during_it_is_not_awarded() {
		update_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT, 1 );
		$order_id = $this->complete_order( 100.0, 'friend@example.test' );
		delete_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT );
		$this->assertSame( [], $this->order_rows( $order_id ) );
		$order = wc_get_order( $order_id );
		$order->set_date_completed( time() - HOUR_IN_SECONDS );
		$order->save();
		$this->pause();
		$order = wc_get_order( $order_id );
		$order->update_meta_data( '_p17_touch', 1 );
		$order->save();

		$this->resume();

		$this->assertSame( [], $this->order_rows( $order_id ) );
	}

	public function test_a_catch_up_cancelled_by_deactivation_is_queued_again() {
		$order_id = $this->complete_order( 100.0, 'friend@example.test', 'processing' );
		$this->pause();
		wc_get_order( $order_id )->update_status( 'completed' );
		update_option( 'yayloyalty_license_key', 'tests-placeholder' );
		ExpiryRunner::unschedule_group();

		ResumeJob::requeue();
		$this->process( ResumeJob::RUN_ACTION );

		$this->assertCount( 1, $this->order_rows( $order_id ) );
		$this->assertFalse( get_option( ResumeJob::PENDING_OPTION ) );
	}

	public function test_catch_ups_of_two_pauses_cancelled_by_deactivation_are_both_queued_again() {
		update_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT, 1 );
		$first  = $this->complete_order( 100.0, 'friend@example.test', 'completed', 300 );
		$second = $this->complete_order( 100.0, 'friend@example.test', 'completed', 150 );
		delete_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT );
		$this->complete_at( $first, time() - 150 );
		$this->complete_at( $second, time() - 50 );
		ResumeJob::queue( Dates::offset( -200 ) );
		ResumeJob::queue( Dates::offset( -100 ) );
		ExpiryRunner::unschedule_group();

		ResumeJob::requeue();
		$this->process( ResumeJob::RUN_ACTION );

		$this->assertCount( 1, $this->order_rows( $first ) );
		$this->assertCount( 1, $this->order_rows( $second ) );
		$this->assertFalse( get_option( ResumeJob::PENDING_OPTION ) );
	}

	public function test_the_daily_limit_counts_each_caught_up_order_on_its_completion_day() {
		SettingsHelper::update_settings( [ 'max_points_per_day' => 150 ] );
		$today = Dates::site_day_start( Dates::now() )->getTimestamp();
		$left  = EarningService::points_left_today( $this->friend_id );
		update_option(
			PauseLog::OPTION,
			[
				[
					'from' => gmdate( Dates::MYSQL_FORMAT, $today - 4 * DAY_IN_SECONDS ),
					'to'   => Dates::offset( -60 ),
				],
			]
		);
		update_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT, 1 );
		$orders = [];
		foreach ( [ 3, 2, 1, 1 ] as $days_ago ) {
			$orders[] = $this->complete_order( 100.0, 'friend@example.test', 'completed', 5 * DAY_IN_SECONDS );
			$this->complete_at( end( $orders ), $today - $days_ago * DAY_IN_SECONDS + HOUR_IN_SECONDS );
		}
		delete_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT );

		ResumeJob::run( gmdate( Dates::MYSQL_FORMAT, $today - 4 * DAY_IN_SECONDS ), 1 );

		$points = array_map( fn( int $id ): int => array_sum( array_map( static fn( $row ): int => $row->get_points(), $this->order_rows( $id ) ) ), $orders );
		$this->assertSame( [ 100, 100, 100, 50 ], $points );
		$this->assertSame( $left, EarningService::points_left_today( $this->friend_id ) );
	}

	public function test_an_order_completed_outside_a_pause_and_awarded_later_counts_today() {
		SettingsHelper::update_settings( [ 'max_points_per_day' => 150 ] );
		update_option(
			PauseLog::OPTION,
			[
				[
					'from' => Dates::offset( -10 * DAY_IN_SECONDS ),
					'to'   => Dates::offset( -9 * DAY_IN_SECONDS ),
				],
			]
		);
		$left = EarningService::points_left_today( $this->friend_id );
		update_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT, 1 );
		$orders = [];
		foreach ( [ 3, 2 ] as $days_ago ) {
			$orders[] = $this->complete_order( 100.0, 'friend@example.test', 'completed', 5 * DAY_IN_SECONDS );
			$this->complete_at( end( $orders ), time() - $days_ago * DAY_IN_SECONDS );
		}
		delete_user_meta( $this->friend_id, ProgramGate::META_OPTED_OUT );

		foreach ( $orders as $order_id ) {
			do_action( OrderListener::AWARD_ACTION, wc_get_order( $order_id ) );
		}

		$points = array_sum( array_map( fn( int $id ): int => array_sum( array_map( static fn( $row ): int => $row->get_points(), $this->order_rows( $id ) ) ), $orders ) );
		$this->assertSame( min( 200, $left ), $points );
		$this->assertSame( max( 0, $left - 200 ), EarningService::points_left_today( $this->friend_id ) );
	}

	public function test_a_hold_that_came_due_during_the_pause_is_paid_on_activation() {
		global $wpdb;
		$this->complete_order( 60.0, 'friend@example.test' );
		$wpdb->update( Table::name( 'referrals' ), [ 'hold_until' => Dates::offset( -60 ) ], [ 'id' => $this->referral_id ] ); // phpcs:ignore WordPress.DB
		$before = $this->balance( $this->advocate_id );
		$this->pause();

		$this->resume();

		$this->assertSame( ReferralStatus::REWARDED, $this->referral()->get_status() );
		$this->assertSame( $before + 1000, $this->balance( $this->advocate_id ) );
	}

	public function test_activation_queues_an_expiry_run_for_the_reminders_held_back() {
		$this->pause();
		update_option( 'yayloyalty_license_key', 'tests-placeholder' );

		$this->assertSame( 1, $this->process( ResumeJob::RUN_ACTION ) );
		$this->assertTrue( as_has_scheduled_action( ExpiryRunner::RUN_ACTION ) );
	}

	public function test_an_email_queued_before_the_pause_is_held_and_sent_on_activation() {
		EmailQueue::queue( Emails::POINTS_ADJUSTED_ACTION, 77 );
		$this->pause();
		$sent = did_action( Emails::POINTS_ADJUSTED_ACTION );

		$this->assertSame( 1, $this->process( EmailQueue::SEND_ACTION ) );
		$this->assertSame( $sent, did_action( Emails::POINTS_ADJUSTED_ACTION ) );
		$this->assertCount( 1, get_option( EmailQueue::OPTION ) );

		$this->resume();

		$this->assertSame( $sent + 1, did_action( Emails::POINTS_ADJUSTED_ACTION ) );
	}

	private function pause(): void {
		delete_option( 'yayloyalty_license_key' );
		$this->assertTrue( PauseLog::is_paused() );
	}

	/** Restores the key, then runs the resume job and the runs it queues, as Action Scheduler would. */
	private function resume(): void {
		update_option( 'yayloyalty_license_key', 'tests-placeholder' );
		$this->assertFalse( PauseLog::is_paused() );

		$this->assertSame( 1, $this->process( ResumeJob::RUN_ACTION ) );
		$this->assertSame( 1, $this->process( ReferralRunner::RUN_ACTION ) );
		$this->process( EmailQueue::SEND_ACTION );
	}

	private function complete_at( int $order_id, int $time ): void {
		$order = wc_get_order( $order_id );
		$order->set_date_completed( $time );
		$order->save();
	}

	private function pause_start(): string {
		return get_option( PauseLog::OPTION )[0]['from'];
	}

	/** Runs the pending actions on $hook and says how many there were. */
	private function process( string $hook ): int {
		$ids = as_get_scheduled_actions(
			[
				'hook'     => $hook,
				'group'    => ExpiryRunner::GROUP,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'per_page' => -1,
			],
			'ids'
		);
		foreach ( $ids as $id ) {
			ActionScheduler::runner()->process_action( $id );
		}

		return count( $ids );
	}

	private function order_rows( int $order_id ): array {
		return array_values(
			array_filter(
				( new LedgerRepository() )->earn_rows_for_order( $order_id ),
				static fn( $row ): bool => null !== $row->get_own_order_id()
			)
		);
	}
}
