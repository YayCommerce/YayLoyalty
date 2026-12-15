<?php
namespace YayTests\Integration\Engine\Storefront;

use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Helpers\SettingsHelper;
use YayTests\Integration\Engine\Redemption\FreeRewardTestCase;

require_once dirname( __DIR__ ) . '/Redemption/FreeRewardTestCase.php';

/**
 * A placed redeem card follows its options; the built-in ones stay as they were.
 *
 * @group P-19
 */
final class RedeemCardPlacementTest extends FreeRewardTestCase {

	private const BLOCK = '<!-- wp:yayloyalty/redeem-card %s /-->';

	public function set_up() {
		parent::set_up();
		WC()->cart->add_to_cart( $this->product( 20 )->get_id(), 1 );
	}

	/** The card without its wrapper and the ids that change on every render. */
	private function bare( string $html ): string {
		return (string) preg_replace( [ '#^<div data-yl-redeem-placed[^>]*>(.*)</div>$#s', '/yayloyalty-redeem-\d+-list/' ], [ '$1', 'list' ], $html );
	}

	public function test_with_no_options_or_the_defaults_the_card_is_the_built_in_one_in_a_wrapper() {
		$plain = do_shortcode( '[yayloyalty_redeem]' );
		ob_start();
		do_action( 'woocommerce_cart_totals_before_order_total' );
		$row = (string) ob_get_clean();

		$this->assertStringContainsString( 'data-yl-redeem-placed', $plain );
		$this->assertStringNotContainsString( 'data-yl-redeem-placed', $row );
		$this->assertSame( '<tr class="yayloyalty-redeem-row"><td colspan="2">' . $this->bare( $plain ) . '</td></tr>', $this->bare( $row ) );
		$this->assertSame( $this->bare( $plain ), $this->bare( do_shortcode( '[yayloyalty_redeem title="" show_title="yes" show_balance="yes" titel="zzz"]' ) ) );
	}

	public function test_the_title_and_the_balance_go_one_at_a_time() {
		$no_title = do_shortcode( '[yayloyalty_redeem show_title="no"]' );
		$this->assertStringNotContainsString( 'yayloyalty-redeem__title', $no_title );
		$this->assertStringContainsString( 'yayloyalty-redeem__pill', $no_title );

		$no_balance = do_shortcode( '[yayloyalty_redeem show_balance="no"]' );
		$this->assertStringContainsString( 'yayloyalty-redeem__title', $no_balance );
		$this->assertStringNotContainsString( 'yayloyalty-redeem__pill', $no_balance );

		foreach ( [ $no_title, $no_balance ] as $html ) {
			$this->assertStringContainsString( 'data-yl-flexible', $html );
			$this->assertStringContainsString( 'data-yl-update', $html );
		}

		$this->assertStringNotContainsString( '<h3', do_shortcode( '[yayloyalty_redeem show_title="no" show_balance="no"]' ) );
	}

	public function test_the_block_takes_the_same_options() {
		$block = do_blocks( sprintf( self::BLOCK, '{"title":"Wallet","show_balance":false}' ) );

		$this->assertStringContainsString( $this->bare( do_shortcode( '[yayloyalty_redeem title="Wallet" show_balance="no"]' ) ), $this->bare( $block ) );
		$this->assertStringContainsString( '>Wallet</span>', $block );
	}

	public function test_a_title_prints_as_text_and_keeps_the_balance() {
		$html = do_blocks( sprintf( self::BLOCK, '{"title":"Say \u0022hi\u0022 [now] \u003cb\u003ex\u003c/b\u003e"}' ) );

		$this->assertStringContainsString( '<span class="yayloyalty-redeem__title">Say &quot;hi&quot; [now] x</span>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'yayloyalty-redeem__pill', $html );
	}

	public function test_the_wrapper_carries_the_options_and_a_version_that_follows_the_card() {
		$options  = [];
		$versions = [];

		foreach ( [ 0, 0, 100 ] as $points ) {
			$this->intent->set( $points );
			preg_match( '/data-options="([^"]*)" data-version="([^"]*)"/', do_shortcode( '[yayloyalty_redeem title="A &quot;b&quot;"]' ), $match );
			$options[]  = json_decode( html_entity_decode( $match[1] ), true );
			$versions[] = $match[2];
		}

		$this->assertSame( [ 'title' => 'A &quot;b&quot;', 'show_title' => true, 'show_balance' => true ], $options[0] );
		$this->assertSame( $versions[0], $versions[1] );
		$this->assertNotSame( $versions[0], $versions[2] );
	}

	public function test_the_action_prints_the_wrapper() {
		ob_start();
		do_action( RedeemCard::ACTION );

		$this->assertStringContainsString( 'data-yl-redeem-placed', (string) ob_get_clean() );
	}

	public function test_a_guest_sees_the_sign_in_card_with_the_title_options() {
		wp_set_current_user( 0 );
		$html = do_shortcode( '[yayloyalty_redeem title="Wallet"]' );

		$this->assertStringContainsString( 'data-state="guest"', $html );
		$this->assertStringContainsString( '>Wallet</span>', $html );
		$this->assertStringNotContainsString( '<h3', do_shortcode( '[yayloyalty_redeem show_title="no"]' ) );
	}

	public function test_no_key_prints_nothing_and_an_empty_cart_an_empty_wrapper() {
		delete_option( 'yayloyalty_license_key' );
		$this->assertSame( '', do_shortcode( '[yayloyalty_redeem title="Wallet"]' ) );

		update_option( 'yayloyalty_license_key', 'tests-placeholder' );
		$this->assertNotSame( '', do_shortcode( '[yayloyalty_redeem title="Wallet"]' ) );

		// BL-56: redeem.js fills it when a product is added, so its script has to be on the page.
		WC()->cart->empty_cart();
		wp_dequeue_script( ScriptName::STOREFRONT_REDEEM_SCRIPT );
		$this->assertMatchesRegularExpression( '#^<div data-yl-redeem-placed data-options="[^"]*Wallet[^"]*"[^>]*></div>$#', do_shortcode( '[yayloyalty_redeem title="Wallet"]' ) );
		$this->assertTrue( wp_script_is( ScriptName::STOREFRONT_REDEEM_SCRIPT ) );

		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->assertSame( '', do_shortcode( '[yayloyalty_redeem]' ) );
	}
}
