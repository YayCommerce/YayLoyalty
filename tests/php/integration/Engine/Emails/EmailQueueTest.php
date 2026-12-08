<?php
namespace YayTests\Integration\Engine\Emails;

use ActionScheduler;
use ActionScheduler_Store;
use WP_UnitTestCase;
use YayLoyalty\Engine\ActDeact;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Expiry\ExpiryRunner;
use YayLoyalty\Utils\Dates;

/**
 * Queued loyalty emails are held across deactivation and while held by the filter, and come back on release
 * unless more than seven days late.
 *
 * @group P-17
 */
final class EmailQueueTest extends WP_UnitTestCase {

	private const ENTRY_ID = 424242;

	public function set_up() {
		parent::set_up();
		delete_option( EmailQueue::OPTION );
		ExpiryRunner::unschedule_group();
	}

	public function tear_down() {
		remove_all_filters( 'yayloyalty_hold_emails' );
		delete_option( EmailQueue::OPTION );
		ExpiryRunner::unschedule_group();
		parent::tear_down();
	}

	public function test_an_email_queued_before_deactivation_is_sent_after_reactivation() {
		EmailQueue::queue( Emails::POINTS_ADJUSTED_ACTION, self::ENTRY_ID );

		ActDeact::deactivate();

		$this->assertSame( [], $this->pending_ids() );
		$this->assertCount( 1, get_option( EmailQueue::OPTION ) );

		ActDeact::activate( false );

		$this->assertFalse( get_option( EmailQueue::OPTION ) );
		$ids = $this->pending_ids();
		$this->assertCount( 1, $ids );

		$sent = did_action( Emails::POINTS_ADJUSTED_ACTION );
		ActionScheduler::runner()->process_action( $ids[0] );

		$this->assertSame( $sent + 1, did_action( Emails::POINTS_ADJUSTED_ACTION ) );
	}

	public function test_an_email_queued_by_an_older_build_on_the_raw_hook_is_held_on_deactivation() {
		as_enqueue_async_action( Emails::POINTS_ADJUSTED_ACTION, [ self::ENTRY_ID ], ExpiryRunner::GROUP );

		ActDeact::deactivate();

		$held = get_option( EmailQueue::OPTION );
		$this->assertCount( 1, $held );
		$this->assertSame( Emails::POINTS_ADJUSTED_ACTION, $held[0]['action'] );
		$this->assertSame( self::ENTRY_ID, $held[0]['entry_id'] );
	}

	public function test_an_email_more_than_seven_days_late_is_dropped() {
		update_option(
			EmailQueue::OPTION,
			[
				[
					'action'   => Emails::POINTS_ADJUSTED_ACTION,
					'entry_id' => self::ENTRY_ID,
					'due'      => Dates::offset( -8 * DAY_IN_SECONDS ),
				],
			],
			false
		);

		EmailQueue::release();

		$this->assertFalse( get_option( EmailQueue::OPTION ) );
		$this->assertSame( [], $this->pending_ids() );
	}

	public function test_a_held_send_stores_the_email_and_fires_nothing() {
		add_filter( 'yayloyalty_hold_emails', '__return_true' );
		$sent = did_action( Emails::POINTS_ADJUSTED_ACTION );

		EmailQueue::send( Emails::POINTS_ADJUSTED_ACTION, self::ENTRY_ID );

		$this->assertSame( $sent, did_action( Emails::POINTS_ADJUSTED_ACTION ) );
		$held = get_option( EmailQueue::OPTION );
		$this->assertCount( 1, $held );
		$this->assertSame( self::ENTRY_ID, $held[0]['entry_id'] );

		EmailQueue::release();

		$this->assertCount( 1, get_option( EmailQueue::OPTION ), 'Nothing is released while emails are held.' );
	}

	/** @return int[] */
	private function pending_ids(): array {
		return array_values(
			as_get_scheduled_actions(
				[
					'hook'     => EmailQueue::SEND_ACTION,
					'group'    => ExpiryRunner::GROUP,
					'status'   => ActionScheduler_Store::STATUS_PENDING,
					'per_page' => -1,
				],
				'ids'
			)
		);
	}
}
