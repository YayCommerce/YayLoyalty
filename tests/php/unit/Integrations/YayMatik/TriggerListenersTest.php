<?php
namespace YayTests\Unit\Integrations\YayMatik;

use Brain\Monkey\Actions;
use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Expiry\ExpiryReminders;
use YayLoyalty\Integrations\YayMatik\Adapter;
use YayLoyalty\Integrations\YayMatik\Declarations;
use YayLoyalty\Integrations\YayMatik\TriggerListeners;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Models\Tier;
use YayLoyalty\Repositories\CustomerReader;
use YayLoyalty\Utils\Dates;
use YayTests\Unit\TestCase;

/**
 * @group P-13
 */
final class TriggerListenersTest extends TestCase {

	/** @var array[] [ trigger id, payload ] of each yaymatik_fire. */
	private $fired = [];

	/** @var TriggerListeners */
	private $listeners;

	protected function set_up() {
		parent::set_up();
		defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );

		Actions\expectDone( 'yaymatik_fire' )->zeroOrMoreTimes()->whenHappen(
			function ( $trigger_id, $payload ) {
				$this->fired[] = [ $trigger_id, $payload ];
			}
		);

		// Tier 10 (the starting tier, at 0 points) < 1 < 2 < 3; tier 99 has no row.
		$this->listeners = new TriggerListeners(
			static function ( array $ids ): array {
				$tiers = [];

				foreach ( array_intersect( [ 1, 2, 3 ], $ids ) as $id ) {
					$tiers[ $id ] = new Tier( $id, 'Tier ' . $id, $id * 100, $id, '1.00', 0, '#000000', '', '', 1 === $id ? '2026-01-01 00:00:00' : null );
				}

				if ( in_array( 10, $ids, true ) ) {
					$tiers[10] = new Tier( 10, 'Starting tier', 0, 0, '1.00', 0, '#000000', '', '', null );
				}

				// Deleted between tiers 2 and 3, so it kept the rank tier 3 has now.
				if ( in_array( 20, $ids, true ) ) {
					$tiers[20] = new Tier( 20, 'Deleted tier', 250, 3, '1.00', 0, '#000000', '', '', '2026-01-01 00:00:00' );
				}

				return $tiers;
			},
			null,
			static function ( LedgerEntry $entry ): bool {
				return 10 !== $entry->get_id();
			}
		);
	}

	public function test_points_earned_fires_for_a_positive_earn_row() {
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'order', 25 ) );
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'review', 10 ) );

		$this->assertSame(
			[
				[ 'yayloyalty_points_earned', [ 'user_id' => 7, 'points' => 25, 'source' => 'order', 'event_id' => '1' ] ],
				[ 'yayloyalty_points_earned', [ 'user_id' => 7, 'points' => 10, 'source' => 'review', 'event_id' => '1' ] ],
			],
			$this->fired
		);
	}

	/**
	 * @group P-57
	 */
	public function test_points_earned_leaves_out_the_sources_with_their_own_trigger() {
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'automation', 10 ) );
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'birthday', 100 ) );
		$this->listeners->on_ledger_recorded( new LedgerEntry( 3, 7, 1000, 1000, 'earn', 'referral', 'referral', 5 ) );

		$this->assertNotContains( 'yayloyalty_points_earned', array_column( $this->fired, 0 ) );
	}

	/**
	 * @group P-57
	 */
	public function test_an_orders_milestones_start_points_earned_once_with_their_total() {
		$listeners = new TriggerListeners(
			static function (): array {
				return [];
			},
			static function ( int $order_id, int $user_id ): int {
				return 5516 === $order_id && 7 === $user_id ? 300 : 0;
			}
		);
		$first     = new LedgerEntry( 20, 7, 100, 100, 'earn', 'milestone', 'campaign', 1, 1, null, 5516 );
		$last      = new LedgerEntry( 21, 7, 200, 300, 'earn', 'milestone', 'campaign', 2, 2, null, 5516 );

		$listeners->on_ledger_recorded( $first );
		$listeners->on_ledger_recorded( $last );
		$this->assertSame( [], $this->fired, 'Each milestone row alone starts nothing.' );

		$listeners->on_milestones_awarded( $last );
		$listeners->on_milestones_awarded( new LedgerEntry( 22, 7, 50, 50, 'earn', 'milestone' ) );
		$this->assertSame(
			[ [ 'yayloyalty_points_earned', [ 'user_id' => 7, 'points' => 300, 'source' => 'milestone', 'event_id' => '21' ] ] ],
			$this->fired
		);
	}

	/**
	 * @group P-57
	 */
	public function test_awards_that_send_no_earned_email_start_no_workflow() {
		Emails::without_earned_emails(
			function (): void {
				$this->listeners->on_ledger_recorded( $this->row( 'earn', 'order', 25 ) );
				$this->listeners->on_ledger_recorded( new LedgerEntry( 3, 7, 1000, 1000, 'earn', 'referral', 'referral', 5 ) );
			}
		);
		$this->assertSame( [], $this->fired );

		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'order', 25 ) );
		$this->assertCount( 1, $this->fired, 'The next award starts it again.' );
	}

	public function test_two_equal_awards_fire_with_different_event_ids() {
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'order', 20, 7, 41 ) );
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'order', 20, 7, 42 ) );

		$this->assertSame(
			[
				[ 'yayloyalty_points_earned', [ 'user_id' => 7, 'points' => 20, 'source' => 'order', 'event_id' => '41' ] ],
				[ 'yayloyalty_points_earned', [ 'user_id' => 7, 'points' => 20, 'source' => 'order', 'event_id' => '42' ] ],
			],
			$this->fired
		);
	}

	public function test_points_earned_ignores_every_other_row() {
		foreach ( [ $this->row( 'earn', 'tier_bonus', 25 ), $this->row( 'adjust', 'manual', 25 ), $this->row( 'adjust', 'import', 25 ), $this->row( 'refund_earn', 'order', -25 ), $this->row( 'earn', 'order', 0 ), $this->row( 'earn', 'order', 25, 0 ), 'not a row' ] as $row ) {
			$this->listeners->on_ledger_recorded( $row );
		}

		$this->assertSame( [], $this->fired );
	}

	/**
	 * @dataProvider tier_changes
	 */
	public function test_tier_reached_fires_only_upward_and_for_its_reasons( ?int $from, ?int $to, string $reason, bool $fires ) {
		$this->listeners->on_tier_changed( 7, $from, $to, $reason );

		$this->assertSame( $fires ? [ [ 'yayloyalty_tier_reached', [ 'user_id' => 7, 'tier' => (string) $to ] ] ] : [], $this->fired );
	}

	public function tier_changes(): array {
		return [
			'first tier'                  => [ null, 2, 'earn', true ],
			'starting tier'               => [ null, 10, 'earn', false ],
			'up from the starting tier'   => [ 10, 2, 'earn', true ],
			'up by earning'               => [ 2, 3, 'earn', true ],
			'up by staff adjustment'      => [ 2, 3, 'adjustment', true ],
			'up by staff assignment'      => [ 2, 3, 'manual', true ],
			'up from a deleted tier'      => [ 1, 2, 'earn', true ],
			'up from a deleted tier whose rank the new one took' => [ 20, 3, 'earn', true ],
			'from an id with no row'      => [ 99, 2, 'earn', true ],
			'to an id with no row'        => [ 2, 99, 'earn', false ],
			'down'                        => [ 3, 2, 'adjustment', false ],
			'out of every tier'           => [ 3, null, 'adjustment', false ],
			'placement'                   => [ null, 2, 'placement', false ],
			'mode change'                 => [ 2, 3, 'mode_change', false ],
			'threshold change'            => [ 2, 3, 'threshold_change', false ],
			'tier deleted'                => [ 1, 2, 'tier_deleted', false ],
			'refund'                      => [ 2, 3, 'refund', false ],
		];
	}

	public function test_a_customer_who_drops_and_climbs_back_starts_it_again() {
		$this->listeners->on_tier_changed( 7, 2, 3, 'earn' );
		$this->listeners->on_tier_changed( 7, 3, 2, 'adjustment' );
		$this->listeners->on_tier_changed( 7, 2, 3, 'earn' );

		$this->assertSame( [ '3', '3' ], array_column( array_column( $this->fired, 1 ), 'tier' ) );
	}

	public function test_an_import_never_starts_tier_reached_even_when_it_paid_a_bonus() {
		$this->listeners->on_ledger_recorded( $this->row( 'adjust', 'import', 500 ) );
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'tier_bonus', 25 ) );
		$this->listeners->on_tier_changed( 7, 2, 3, 'adjustment' );

		$this->assertSame( [], $this->fired );
	}

	public function test_a_staff_adjustment_after_an_import_starts_it_again() {
		$this->listeners->on_ledger_recorded( $this->row( 'adjust', 'import', 500 ) );
		$this->listeners->on_tier_changed( 8, 2, 3, 'adjustment' );
		$this->listeners->on_ledger_recorded( $this->row( 'adjust', 'manual', 500 ) );
		$this->listeners->on_tier_changed( 7, 2, 3, 'adjustment' );

		$this->assertSame( [ 8, 7 ], array_column( array_column( $this->fired, 1 ), 'user_id' ) );
	}

	/**
	 * @dataProvider days_left
	 */
	public function test_days_left_rounds_up_and_is_at_least_one( int $seconds, int $days_left ) {
		$this->listeners->on_points_expiring( 7, 150, Dates::offset( $seconds ) );

		$this->assertSame( [ [ 'yayloyalty_points_expiring', [ 'user_id' => 7, 'points' => 150, 'days_left' => $days_left ] ] ], $this->fired );
	}

	public function days_left(): array {
		return [
			'six and a half days' => [ 561600, 7 ],
			'one hour'            => [ 3600, 1 ],
			'already past'        => [ -3600, 1 ],
		];
	}

	public function test_reminders_are_claimed_when_yaymatik_has_no_trigger_check() {
		$this->assertFalse( is_callable( [ 'YayMatik\\Extension\\YayMatik', 'is_trigger_active' ] ) );
		$this->assertTrue( $this->listeners->is_claiming_reminders( false ) );
	}

	/**
	 * In its own process, so the fake YayMatik class doesn't reach the test above.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_reminders_are_claimed_only_for_an_active_workflow_or_the_email() {
		require_once __DIR__ . '/FakeYayMatik.php';

		\YayMatik\Extension\YayMatik::$active = [ 'yayloyalty_points_earned' ];
		$this->assertFalse( $this->listeners->is_claiming_reminders( false ) );
		$this->assertTrue( $this->listeners->is_claiming_reminders( true ), 'The WooCommerce email still needs the claim.' );

		\YayMatik\Extension\YayMatik::$active = [ 'yayloyalty_points_expiring' ];
		$this->assertTrue( $this->listeners->is_claiming_reminders( false ) );
	}

	public function test_nothing_is_hooked_unless_the_module_registered() {
		$this->register_module( false );

		$this->assertFalse( has_action( 'yayloyalty_ledger_recorded' ) );
		$this->assertFalse( has_action( 'yayloyalty_tier_changed' ) );
		$this->assertFalse( has_action( Emails::POINTS_EXPIRING_SOON_ACTION ) );
		$this->assertFalse( has_filter( ExpiryReminders::CLAIM_FILTER ) );

		$this->register_module( true );

		$this->assertTrue( has_action( 'yayloyalty_ledger_recorded' ) );
		$this->assertTrue( has_action( 'yayloyalty_tier_changed' ) );
		$this->assertTrue( has_action( Emails::POINTS_EXPIRING_SOON_ACTION ) );
		$this->assertTrue( has_filter( ExpiryReminders::CLAIM_FILTER ) );
		$this->assertTrue( has_action( 'yayloyalty_referral_created' ) );
	}

	private function register_module( bool $is_ok ): void {
		defined( 'YAYLOYALTY_PLUGIN_URL' ) || define( 'YAYLOYALTY_PLUGIN_URL', 'https://example.test/' );

		$module = \Mockery::mock();
		$module->shouldReceive( 'ok' )->andReturn( $is_ok );
		$module->shouldReceive( 'data_fields', 'trigger', 'action', 'template' )->times( $is_ok ? null : 0 )->andReturn( true );

		$registrar = \Mockery::mock();
		$registrar->shouldReceive( 'module' )->once()->andReturn( $module );

		( new Declarations( new Adapter( \Mockery::mock( CustomerReader::class ), null, true ) ) )->register( $registrar );
	}

	/**
	 * @group P-57
	 */
	public function test_a_referral_payout_fires_referral_points_rewarded_for_the_advocate() {
		$this->listeners->on_ledger_recorded( new LedgerEntry( 3, 7, 1000, 1000, 'earn', 'referral', 'referral', 5 ) );

		$this->assertSame(
			[
				[ 'yayloyalty_referral_points_rewarded', [ 'user_id' => 7, 'points' => 1000, 'event_id' => '3' ] ],
			],
			$this->fired
		);
	}

	/**
	 * @group P-57
	 */
	public function test_birthday_points_fire_their_own_trigger() {
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'birthday', 100, 7, 15 ) );
		$this->listeners->on_ledger_recorded( $this->row( 'earn', 'order', 30, 7, 16 ) );

		$this->assertSame(
			[
				[ 'yayloyalty_birthday_points', [ 'user_id' => 7, 'points' => 100, 'event_id' => '15' ] ],
				[ 'yayloyalty_points_earned', [ 'user_id' => 7, 'points' => 30, 'source' => 'order', 'event_id' => '16' ] ],
			],
			$this->fired
		);
	}

	/**
	 * @group P-57
	 */
	public function test_only_a_referral_payout_fires_referral_points_rewarded() {
		$this->listeners->on_ledger_recorded( new LedgerEntry( 3, 7, 50, 50, 'earn', 'referral' ) );
		$this->listeners->on_ledger_recorded( new LedgerEntry( 4, 7, 50, 50, 'earn', 'order', 'referral', 5 ) );

		$this->assertSame( [ 'yayloyalty_points_earned' ], array_column( $this->fired, 0 ), 'A referral row without its referral fires nothing; an order row with a referral reference is an order.' );
	}

	/**
	 * @group P-57
	 */
	public function test_a_referral_created_fires_referred_friend_signed_up_for_the_advocate_without_the_friend() {
		$this->given_settings( [] );
		$this->given_advocates( [ 7 => [ 'customer' ] ] );

		$this->listeners->on_referral_created( 5, 12, 7 );
		$this->listeners->on_referral_created( 6, 13, 7 );
		$this->listeners->on_referral_created( 7, 14, 0 );

		$this->assertSame(
			[
				[ 'yayloyalty_referred_friend_signed_up', [ 'user_id' => 7, 'event_id' => '5' ] ],
				[ 'yayloyalty_referred_friend_signed_up', [ 'user_id' => 7, 'event_id' => '6' ] ],
			],
			$this->fired
		);
	}

	/**
	 * @group P-57
	 */
	public function test_an_advocate_the_program_would_not_pay_starts_nothing() {
		$this->given_settings( [ 'excluded_roles' => [ 'wholesale' ] ] );
		$this->given_advocates(
			[
				7 => [ 'customer' ],
				8 => [ 'wholesale' ],
				9 => [ 'customer' ],
			],
			[ 9 ]
		);

		$this->listeners->on_referral_created( 1, 12, 8 );
		$this->listeners->on_referral_created( 2, 12, 9 );
		$this->listeners->on_referral_created( 3, 12, 404 );
		$this->assertSame( [], $this->fired, 'Excluded role, opted out, no such user.' );

		$this->listeners->on_referral_created( 4, 12, 7 );
		$this->assertCount( 1, $this->fired );
	}

	/**
	 * @group P-57
	 */
	public function test_an_advocate_at_the_referral_reward_limit_starts_nothing() {
		$this->given_settings( [] );
		$this->given_advocates( [ 7 => [ 'customer' ] ] );
		\Brain\Monkey\Filters\expectApplied( 'yayloyalty_referral_advocate_capped' )->once()->with( false, 7 )->andReturn( true );

		$this->listeners->on_referral_created( 4, 12, 7 );

		$this->assertSame( [], $this->fired );
	}

	/**
	 * @group P-57
	 */
	public function test_a_paused_program_starts_no_referral_sign_up() {
		$this->given_settings( [ 'enabled' => false ] );
		$this->given_advocates( [ 7 => [ 'customer' ] ] );

		$this->listeners->on_referral_created( 4, 12, 7 );

		$this->assertSame( [], $this->fired );
	}

	/**
	 * @group P-57
	 */
	public function test_a_staff_grant_starts_points_earned_only_when_its_admin_asked_to_notify() {
		$grant = new LedgerEntry( 9, 7, 40, 40, 'earn', 'order', 'order', 5516, null, null, 5516, 'Missing order points', 1 );

		$this->listeners->on_ledger_recorded( $grant );
		$this->assertSame( [], $this->fired, 'The commit alone starts nothing: the notify choice comes after it.' );

		$this->listeners->on_order_points_granted( $grant, false );
		$this->assertSame( [], $this->fired, 'Not notified: no email, so no workflow either.' );

		$this->listeners->on_order_points_granted( $grant, true );
		$this->listeners->on_order_points_granted( 'not a row', true );
		$this->assertSame(
			[ [ 'yayloyalty_points_earned', [ 'user_id' => 7, 'points' => 40, 'source' => 'order', 'event_id' => '9' ] ] ],
			$this->fired
		);
	}

	/**
	 * @group P-57
	 */
	public function test_a_staff_grant_earlier_refunds_took_back_starts_nothing() {
		$this->listeners->on_order_points_granted( new LedgerEntry( 10, 7, 100, 100, 'earn', 'order', 'order', 5516, null, null, 5516, null, 1 ), true );

		$this->assertSame( [], $this->fired );
	}

	/**
	 * @group P-57
	 */
	public function test_a_review_approved_again_starts_nothing() {
		foreach ( [ 'review', 'review_2', 'review_3' ] as $id => $qualifier ) {
			$key = IdempotencyKey::for_earn( 7, 'comment', 33, $qualifier );
			$this->listeners->on_ledger_recorded( new LedgerEntry( $id + 1, 7, 50, 50, 'earn', 'review', 'comment', 33, 1, null, null, null, null, Dates::now(), $key ) );
		}

		$this->assertSame( [ '1' ], array_column( array_column( $this->fired, 1 ), 'event_id' ) );
	}

	/**
	 * @param array<int, string[]> $roles     User id => roles; any other id is no user.
	 * @param int[]                $opted_out
	 */
	private function given_advocates( array $roles, array $opted_out = [] ): void {
		\Brain\Monkey\Functions\when( 'get_userdata' )->alias(
			static function ( $user_id ) use ( $roles ) {
				return isset( $roles[ $user_id ] ) ? (object) [ 'roles' => $roles[ $user_id ] ] : false;
			}
		);
		\Brain\Monkey\Functions\when( 'get_user_meta' )->alias(
			static function ( $user_id ) use ( $opted_out ) {
				return in_array( (int) $user_id, $opted_out, true ) ? '1' : '';
			}
		);
	}

	private function row( string $type, string $source, int $points, int $user_id = 7, int $id = 1 ): LedgerEntry {
		return new LedgerEntry( $id, $user_id, $points, $points, $type, $source );
	}
}
