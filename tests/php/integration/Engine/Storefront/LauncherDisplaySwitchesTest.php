<?php
namespace YayTests\Integration\Engine\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Engine\Storefront\Launcher;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Helpers\SettingsHelper;

/**
 * Design › Visibility's launcher switches: the launcher, its new points notice and its links to My Points.
 *
 * @group P-18
 */
final class LauncherDisplaySwitchesTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		delete_option( DesignHelper::OPTION_DESIGN );
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- another test's page enqueued the same handles.
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- as above.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		wp_set_current_user( $this->user_id );
		$this->go_to( home_url( '/' ) );
	}

	/**
	 * @dataProvider viewers
	 */
	public function test_the_launcher_off_prints_and_enqueues_nothing( bool $is_guest ) {
		if ( $is_guest ) {
			wp_set_current_user( 0 );
		}
		DesignHelper::update_design( [ 'visibility' => [ 'show_launcher' => false ] ] );

		$this->assertSame( '', $this->render() );
		$this->assertFalse( wp_style_is( ScriptName::STOREFRONT_STYLE ) );
		$this->assertFalse( wp_script_is( ScriptName::STOREFRONT_SCRIPT ) );
	}

	public function viewers(): array {
		return [
			'guest'  => [ true ],
			'member' => [ false ],
		];
	}

	public function test_the_launcher_on_prints_and_enqueues() {
		$this->assertStringContainsString( 'yayloyalty-launcher', $this->render() );
		$this->assertTrue( wp_style_is( ScriptName::STOREFRONT_STYLE ) );
	}

	public function test_the_program_switch_hides_the_launcher_whatever_its_own_switch_says() {
		SettingsHelper::update_settings( [ 'enabled' => false ] );

		$this->assertSame( '', $this->render() );
	}

	public function test_the_notice_off_drops_new_points_and_keeps_the_seen_route() {
		$off = Launcher::view( $this->design( [ 'show_new_points_notice' => false ] ), $this->payload(), true );
		$on  = Launcher::view( $this->design( [ 'show_new_points_notice' => true ] ), $this->payload(), true );

		$this->assertArrayNotHasKey( 'new_points', $off['member'] );
		$this->assertNotEmpty( $off['seen_url'] );
		$this->assertArrayHasKey( 'new_points', $on['member'] );
	}

	/**
	 * @dataProvider link_switches
	 */
	public function test_the_my_points_switches_empty_the_launchers_links( array $visibility, bool $has_history, bool $has_tier ) {
		$view = Launcher::view( $this->design( $visibility ), $this->payload(), false );

		$this->assertSame( $has_history ? 'https://shop.test/history' : '', $view['history_url'] );
		$this->assertSame( $has_tier ? 'https://shop.test/tier' : '', $view['tier_url'] );
	}

	public function link_switches(): array {
		return [
			'all on'       => [ [], true, true ],
			'tab off'      => [ [ 'show_my_points' => false ], false, false ],
			'history off'  => [ [ 'show_section_history' => false ], false, true ],
			'tier off'     => [ [ 'show_section_tier' => false ], true, false ],
		];
	}

	public function test_an_empty_history_link_prints_no_view_all() {
		$view = Launcher::view( $this->design( [ 'show_section_history' => false ] ), $this->payload(), false );

		ob_start();
		require YAYLOYALTY_PLUGIN_DIR . 'includes/Engine/Storefront/templates/recent-activity.php';
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'View all', $html );
	}

	private function render(): string {
		$launcher = new Launcher();
		$launcher->prepare();
		$launcher->enqueue();
		ob_start();
		$launcher->render();

		return (string) ob_get_clean();
	}

	private function design( array $visibility ): array {
		DesignHelper::update_design( [ 'visibility' => $visibility ] );

		return DesignHelper::get_design();
	}

	private function payload(): array {
		return [
			'member'      => [ 'balance' => 10 ],
			'offers'      => [],
			'history_url' => 'https://shop.test/history',
			'tier_url'    => 'https://shop.test/tier',
		];
	}
}
