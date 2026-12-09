<?php
namespace YayTests\Integration\Pro\Licence;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Pro\Licence\PauseLog;
use YayLoyalty\Utils\Dates;

/**
 * Pro pauses while no key is active and resumes when one is; an expired key is no pause.
 *
 * @group P-17
 */
final class PauseLogTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( PauseLog::OPTION );
	}

	public function test_deleting_the_key_opens_a_pause_and_restoring_it_closes_it_once() {
		$resumed = [];
		add_action(
			PauseLog::RESUMED_ACTION,
			static function ( $from, $to ) use ( &$resumed ) {
				$resumed[] = [ $from, $to ];
			},
			10,
			2
		);

		delete_option( 'yayloyalty_license_key' );

		$this->assertTrue( PauseLog::is_paused() );
		$this->assertTrue( PauseLog::covers( Dates::now() ) );

		update_option( 'yayloyalty_license_key', 'tests-placeholder' );

		$this->assertFalse( PauseLog::is_paused() );
		$this->assertCount( 1, $resumed );
		$this->assertFalse( PauseLog::covers( Dates::offset( -DAY_IN_SECONDS, $resumed[0][0] ) ) );
		$this->assertFalse( PauseLog::covers( Dates::offset( DAY_IN_SECONDS ) ) );
	}

	public function test_a_revoked_key_opens_a_pause() {
		update_option( 'yayloyalty_license_info', [ 'license' => 'disabled' ] );

		$this->assertTrue( PauseLog::is_paused() );
	}

	public function test_an_expired_key_opens_no_pause() {
		update_option( 'yayloyalty_license_info', '{"license":"valid","expires":"2020-01-01"}' );

		$this->assertFalse( PauseLog::is_paused() );
		$this->assertTrue( ProgramGate::storefront_allowed() );
	}
}
