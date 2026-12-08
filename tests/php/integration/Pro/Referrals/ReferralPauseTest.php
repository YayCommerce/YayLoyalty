<?php
namespace YayTests\Integration\Pro\Referrals;

use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Pro\Enums\ReferralStatus;
use YayLoyalty\Pro\Licence\PauseLog;
use YayLoyalty\Pro\Referrals\ReferralLifecycle;
use YayLoyalty\Pro\Referrals\ReferralPayout;
use YayLoyalty\Pro\Referrals\ReferralRunner;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

require_once __DIR__ . '/ReferralTestCase.php';

/**
 * A friend's first order placed during a pause rejects the referral; a hold that ends during one stays on hold.
 *
 * @group P-17
 */
final class ReferralPauseTest extends ReferralTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( PauseLog::OPTION );
	}

	public function test_a_first_order_placed_during_a_pause_is_not_qualifying() {
		update_option(
			PauseLog::OPTION,
			[
				[
					'from' => Dates::offset( -2 * HOUR_IN_SECONDS ),
					'to'   => Dates::offset( -HOUR_IN_SECONDS ),
				],
			]
		);

		$this->complete_order( 60.0, 'friend@example.test', 'completed', 90 * MINUTE_IN_SECONDS );

		$this->assertSame( ReferralStatus::REJECTED, $this->referral()->get_status() );
		$this->assertSame( ReferralRejectReason::NOT_QUALIFYING, $this->referral()->to_array()['reject_reason'] );
	}

	public function test_a_hold_that_ended_while_paused_stays_on_hold() {
		global $wpdb;
		$this->complete_order( 60.0, 'friend@example.test' );
		$wpdb->update( Table::name( 'referrals' ), [ 'hold_until' => Dates::offset( -60 ) ], [ 'id' => $this->referral_id ] ); // phpcs:ignore WordPress.DB
		delete_option( 'yayloyalty_license_key' );
		$before = $this->balance( $this->advocate_id );

		$this->runner()->run();

		$this->assertSame( ReferralStatus::ON_HOLD, $this->referral()->get_status() );
		$this->assertSame( $before, $this->balance( $this->advocate_id ) );
	}

	private function runner(): ReferralRunner {
		$payout = new ReferralPayout( new ReferralRepository() );

		return new ReferralRunner( new ReferralRepository(), $payout, new ReferralLifecycle( new ReferralRepository(), $payout ) );
	}
}
