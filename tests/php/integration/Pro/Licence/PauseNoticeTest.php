<?php
namespace YayTests\Integration\Pro\Licence;

use WP_UnitTestCase;
use YayLoyalty\Pro\Licence\PauseLog;
use YayLoyalty\Pro\Licence\PauseNotice;

/**
 * While paused, an admin sees the notice on the YayCommerce screens and Plugins, and nowhere else.
 *
 * @group P-17
 */
final class PauseNoticeTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( PauseLog::OPTION );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		delete_option( 'yayloyalty_license_key' );
	}

	public function tear_down() {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_it_shows_on_yaycommerce_screens_and_plugins() {
		$this->assertStringContainsString( 'YayLoyalty Pro is paused', $this->render_on( 'yaycommerce_page_yayloyalty' ) );
		$this->assertStringContainsString( 'page=yaycommerce-licenses', $this->render_on( 'plugins' ) );
	}

	public function test_it_stays_off_other_screens_and_once_the_key_is_back() {
		$this->assertSame( '', $this->render_on( 'dashboard' ) );

		update_option( 'yayloyalty_license_key', 'tests-placeholder' );

		$this->assertSame( '', $this->render_on( 'plugins' ) );
	}

	public function test_it_is_hidden_from_a_customer() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'customer' ] ) );

		$this->assertSame( '', $this->render_on( 'plugins' ) );
	}

	private function render_on( string $screen ): string {
		set_current_screen( $screen );
		ob_start();
		PauseNotice::render();

		return (string) ob_get_clean();
	}
}
