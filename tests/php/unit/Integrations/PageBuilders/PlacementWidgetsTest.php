<?php
namespace YayTests\Unit\Integrations\PageBuilders;

use Brain\Monkey\Functions;
use YayLoyalty\Integrations\PageBuilders\PlacementWidgets;
use YayTests\Unit\TestCase;

/**
 * @group P-2
 * @group P-19
 */
final class PlacementWidgetsTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
	}

	protected function tear_down() {
		unset( $GLOBALS['shortcode_tags'] );
		parent::tear_down();
	}

	/** Registers $tag as a shortcode that prints $html and records the attributes it gets. */
	private function given_shortcode( string $tag, string $html ): \ArrayObject {
		$calls = new \ArrayObject();

		$GLOBALS['shortcode_tags'] = [ // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress is not loaded.
			$tag => static function ( $atts ) use ( $html, $calls ) {
				$calls->append( $atts );

				return $html;
			},
		];

		return $calls;
	}

	public function test_output_is_the_shortcode_or_a_placeholder_only_in_preview() {
		$this->given_shortcode( 'yayloyalty_balance', '<div class="yayloyalty-placement">42</div>' );

		$this->assertSame( '<div class="yayloyalty-placement">42</div>', PlacementWidgets::output( PlacementWidgets::POINTS_BALANCE, false ) );
		$this->assertSame( '<div class="yayloyalty-placement">42</div>', PlacementWidgets::output( PlacementWidgets::POINTS_BALANCE, true ) );
	}

	public function test_empty_output_stays_empty_on_the_live_page_and_becomes_the_placeholder_in_preview() {
		$this->given_shortcode( 'yayloyalty_redeem', '' );

		$this->assertSame( '', PlacementWidgets::output( PlacementWidgets::REDEEM_CARD, false ) );

		$preview = PlacementWidgets::output( PlacementWidgets::REDEEM_CARD, true );

		$this->assertStringContainsString( 'yayloyalty-account__state', $preview );
		$this->assertStringContainsString( 'Redeem card', $preview );
	}

	public function test_an_unknown_key_prints_nothing() {
		$this->given_shortcode( '', 'x' );

		$this->assertSame( '', PlacementWidgets::output( 'nope', true ) );
	}

	public function test_a_shortcode_nobody_registered_prints_nothing_live() {
		$this->given_shortcode( 'other', 'x' );

		$this->assertSame( '', PlacementWidgets::output( PlacementWidgets::POINTS_BALANCE, false ) );
	}

	public function test_the_options_reach_the_shortcode_as_they_are() {
		$calls   = $this->given_shortcode( 'yayloyalty_redeem', 'x' );
		$options = [
			'title'        => 'Say "hi" [now]',
			'show_balance' => 'no',
		];

		PlacementWidgets::output( PlacementWidgets::REDEEM_CARD, false, $options );

		$this->assertSame( [ $options ], $calls->getArrayCopy() );
	}

	public function test_a_builders_off_value_reads_as_no_and_its_other_settings_stay_out() {
		$settings = [
			'title'        => '',
			'show_title'   => '',
			'show_balance' => 'yes',
			'_margin'      => '',
		];

		$this->assertSame(
			[
				'title'        => '',
				'show_title'   => 'no',
				'show_balance' => 'yes',
			],
			PlacementWidgets::options( PlacementWidgets::REDEEM_CARD, $settings, '' )
		);
		$this->assertSame( [ 'show_balance' => 'no' ], PlacementWidgets::options( PlacementWidgets::REDEEM_CARD, [ 'show_balance' => 'off' ], 'off' ) );
	}
}
