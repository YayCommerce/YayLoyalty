<?php
namespace YayTests\Integration\Database;

use WP_UnitTestCase;
use YayLoyalty\Database\Installer;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\DashboardRepository;
use YayLoyalty\Services\Dashboard\DashboardNotices;

/**
 * A fresh install starts with the program off; an updating site keeps the switch it had.
 */
final class InstallerProgramSwitchTest extends WP_UnitTestCase {

	public function test_fresh_install_stores_the_program_off() {
		delete_option( Installer::OPTION_DB_VERSION );
		delete_option( SettingsHelper::OPTION_SETTINGS );

		Installer::install();

		$this->assertFalse( ProgramGate::program_enabled() );
		$this->assertFalse( get_option( SettingsHelper::OPTION_SETTINGS )['enabled'] );
	}

	public function test_update_that_never_saved_the_switch_keeps_the_program_on() {
		update_option( Installer::OPTION_DB_VERSION, '1.0.0' );
		delete_option( SettingsHelper::OPTION_SETTINGS );

		Installer::install();

		$this->assertTrue( ProgramGate::program_enabled() );
		$this->assertFalse( get_option( SettingsHelper::OPTION_SETTINGS ) );
	}

	public function test_lite_replaced_by_pro_keeps_a_program_that_never_saved_the_switch() {
		// What includes/Fallback.php stores when Pro takes over from Lite.
		update_option( Installer::OPTION_DB_VERSION, '0' );
		delete_option( SettingsHelper::OPTION_SETTINGS );

		Installer::install();

		$this->assertTrue( ProgramGate::program_enabled() );
	}

	public function test_update_keeps_a_program_that_was_off() {
		update_option( Installer::OPTION_DB_VERSION, '1.0.0' );
		SettingsHelper::update_settings( [ 'enabled' => false ] );

		Installer::install();

		$this->assertFalse( ProgramGate::program_enabled() );
	}

	public function test_reinstall_with_settings_but_no_version_keeps_the_switch() {
		delete_option( Installer::OPTION_DB_VERSION );
		SettingsHelper::update_settings( [ 'enabled' => true ] );

		Installer::install();

		$this->assertTrue( ProgramGate::program_enabled() );
	}

	public function test_dashboard_notice_follows_the_switch() {
		$notices = new DashboardNotices( new DashboardRepository(), new CampaignRepository() );

		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->assertSame( 'program_off', $notices->program_off()['key'] );

		SettingsHelper::update_settings( [ 'enabled' => true ] );
		$this->assertNull( $notices->program_off() );
	}
}
