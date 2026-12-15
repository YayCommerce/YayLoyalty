<?php
namespace YayTests\Integration\Integrations\PageBuilders;

use WP_UnitTestCase;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Integrations\PageBuilders\PlacementWidgets;

/**
 * The elements' output against the real shortcodes, for a signed-in customer.
 *
 * @group P-2
 * @group P-19
 */
final class PlacementWidgetsTest extends WP_UnitTestCase {

	private const TAGS = [
		PlacementWidgets::POINTS_BALANCE => 'yayloyalty_balance',
		PlacementWidgets::WAYS_TO_EARN   => 'yayloyalty_ways_to_earn',
		PlacementWidgets::WAYS_TO_REDEEM => 'yayloyalty_ways_to_redeem',
		PlacementWidgets::REDEEM_CARD    => 'yayloyalty_redeem',
	];

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'customer' ] ) );
	}

	public function test_live_output_is_the_registered_shortcode_output() {
		foreach ( self::TAGS as $key => $tag ) {
			$this->assertTrue( shortcode_exists( $tag ), $tag . ' is not registered.' );
			$this->assertSame( trim( do_shortcode( '[' . $tag . ']' ) ), PlacementWidgets::output( $key, false ), $key );
		}

		$this->assertStringContainsString( 'yayloyalty-placement', PlacementWidgets::output( PlacementWidgets::POINTS_BALANCE, false ) );
	}

	/** BL-56: the card's empty wrapper is not something a merchant can see in the builder. */
	public function test_an_empty_cart_previews_the_redeem_cards_placeholder() {
		wc_load_cart();
		WC()->cart->empty_cart();

		$this->assertStringContainsString( 'data-yl-redeem-placed', PlacementWidgets::output( PlacementWidgets::REDEEM_CARD, false ) );
		$this->assertStringContainsString( 'yayloyalty-account__state', PlacementWidgets::output( PlacementWidgets::REDEEM_CARD, true ) );
		$this->assertStringNotContainsString( 'yayloyalty-account__state', PlacementWidgets::output( PlacementWidgets::POINTS_BALANCE, true ) );
	}

	public function test_a_title_with_quotes_brackets_and_tags_prints_as_text() {
		foreach ( [ PlacementWidgets::POINTS_BALANCE, PlacementWidgets::WAYS_TO_EARN, PlacementWidgets::WAYS_TO_REDEEM ] as $key ) {
			$html = PlacementWidgets::output( $key, false, [ 'title' => 'Say "hi" [now] <b>x</b>' ] );

			$this->assertStringContainsString( '>Say &quot;hi&quot; [now] x</h', $html, $key );
			$this->assertStringNotContainsString( '<b>', $html, $key );
		}
	}

	public function test_a_switch_turned_off_hides_its_part() {
		$this->assertStringContainsString( 'yayloyalty-account__art', PlacementWidgets::output( PlacementWidgets::POINTS_BALANCE, false, [ 'show_image' => 'yes' ] ) );
		$this->assertStringNotContainsString( 'yayloyalty-account__art', PlacementWidgets::output( PlacementWidgets::POINTS_BALANCE, false, [ 'show_image' => 'no' ] ) );
	}

	public function test_a_paused_program_prints_nothing_live_and_the_placeholder_in_preview() {
		SettingsHelper::update_settings( [ 'enabled' => false ] );

		foreach ( array_keys( self::TAGS ) as $key ) {
			$this->assertSame( '', PlacementWidgets::output( $key, false ), $key );

			$preview = PlacementWidgets::output( $key, true );
			$this->assertStringContainsString( 'yayloyalty-account__state', $preview, $key );
			$this->assertStringContainsString( PlacementWidgets::title( $key ), $preview, $key );
		}
	}
}
