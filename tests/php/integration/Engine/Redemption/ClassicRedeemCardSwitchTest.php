<?php
namespace YayTests\Integration\Engine\Redemption;

use WP_UnitTestCase;
use YayLoyalty\Engine\Redemption\SessionIntent;
use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\LedgerService;

/**
 * Design › Visibility's cart and checkout switches decide the card in the classic totals tables, each on its own hook.
 * A guest gets the sign-in card whatever the cart holds, so a guest with one item proves the row prints.
 *
 * @group P-18
 */
final class ClassicRedeemCardSwitchTest extends WP_UnitTestCase {

	private const CART_HOOK     = 'woocommerce_cart_totals_before_order_total';
	private const CHECKOUT_HOOK = 'woocommerce_review_order_before_order_total';

	public function set_up() {
		parent::set_up();
		delete_option( DesignHelper::OPTION_DESIGN );
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- another test's page enqueued the same handles.
		wp_set_current_user( 0 );
		wc_load_cart();
		WC()->cart->empty_cart();

		$product = new \WC_Product_Simple();
		$product->set_name( 'P18 thing' );
		$product->set_regular_price( '20' );
		$product->save();
		WC()->cart->add_to_cart( $product->get_id(), 1 );
	}

	public function tear_down() {
		WC()->cart    = null;
		WC()->session = null;
		parent::tear_down();
	}

	/**
	 * @dataProvider combinations
	 */
	public function test_each_switch_decides_its_own_hook( bool $cart_on, bool $checkout_on ) {
		DesignHelper::update_design(
			[
				'visibility' => [
					'show_redeem_cart'     => $cart_on,
					'show_redeem_checkout' => $checkout_on,
				],
			]
		);

		$this->assertSame( $cart_on, $this->prints_row( self::CART_HOOK ) );
		$this->assertSame( $checkout_on, $this->prints_row( self::CHECKOUT_HOOK ) );
	}

	public function combinations(): array {
		return [
			'both on'       => [ true, true ],
			'cart off'      => [ false, true ],
			'checkout off'  => [ true, false ],
			'both off'      => [ false, false ],
		];
	}

	public function test_the_storefront_gate_hides_the_row_whatever_the_card_switch_says() {
		add_filter( 'yayloyalty_storefront_allowed', '__return_false' );

		$this->assertFalse( $this->prints_row( self::CART_HOOK ) );
	}

	/**
	 * BL-53: a paused program shows a guest nothing either, in the totals row or a placed card.
	 */
	public function test_a_paused_program_hides_the_guest_sign_in_card() {
		$this->assertStringContainsString( 'Sign in', do_shortcode( '[yayloyalty_redeem]' ) );

		\YayLoyalty\Helpers\SettingsHelper::update_settings( [ 'enabled' => false ] );

		$this->assertSame( '', do_shortcode( '[yayloyalty_redeem]' ) );
		$this->assertFalse( $this->prints_row( self::CART_HOOK ) );
		$this->assertFalse( $this->prints_row( self::CHECKOUT_HOOK ) );
	}

	public function test_a_paused_program_loads_no_card_assets_on_the_cart_pages() {
		$cart_page = self::factory()->post->create( [ 'post_type' => 'page' ] );
		update_option( 'woocommerce_cart_page_id', $cart_page );
		$this->go_to( get_permalink( $cart_page ) );
		\YayLoyalty\Helpers\SettingsHelper::update_settings( [ 'enabled' => false ] );

		do_action( 'wp_enqueue_scripts' );
		do_action( 'woocommerce_blocks_enqueue_cart_block_scripts_after' );
		$this->assertFalse( wp_script_is( ScriptName::STOREFRONT_REDEEM_SCRIPT ) );
		$this->assertFalse( wp_script_is( ScriptName::STOREFRONT_REDEEM_BLOCKS_SCRIPT ) );

		\YayLoyalty\Helpers\SettingsHelper::update_settings( [ 'enabled' => true ] );
		do_action( 'wp_enqueue_scripts' );
		do_action( 'woocommerce_blocks_enqueue_cart_block_scripts_after' );
		$this->assertTrue( wp_script_is( ScriptName::STOREFRONT_REDEEM_SCRIPT ) );
		$this->assertTrue( wp_script_is( ScriptName::STOREFRONT_REDEEM_BLOCKS_SCRIPT ) );
	}

	public function test_an_empty_cart_prints_nothing() {
		WC()->cart->empty_cart();

		$this->assertFalse( $this->prints_row( self::CART_HOOK ) );
	}

	public function test_the_cart_page_skips_the_assets_while_its_switch_is_off() {
		$cart_page = self::factory()->post->create( [ 'post_type' => 'page' ] );
		update_option( 'woocommerce_cart_page_id', $cart_page );
		DesignHelper::update_design( [ 'visibility' => [ 'show_redeem_cart' => false ] ] );
		$this->go_to( get_permalink( $cart_page ) );
		$this->assertTrue( is_cart() );

		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_script_is( ScriptName::STOREFRONT_REDEEM_SCRIPT ) );

		DesignHelper::update_design( [ 'visibility' => [ 'show_redeem_cart' => true ] ] );
		do_action( 'wp_enqueue_scripts' );
		$this->assertTrue( wp_script_is( ScriptName::STOREFRONT_REDEEM_SCRIPT ) );
	}

	/**
	 * @dataProvider order_endpoints
	 */
	public function test_the_checkout_block_skips_the_assets_on_an_order_endpoint( string $endpoint ) {
		$query_var = WC()->query->get_query_vars()[ $endpoint ];
		$GLOBALS['wp']->query_vars[ $query_var ] = '1';
		do_action( 'woocommerce_blocks_enqueue_checkout_block_scripts_after' );
		$this->assertFalse( wp_script_is( ScriptName::STOREFRONT_REDEEM_BLOCKS_SCRIPT ) );

		unset( $GLOBALS['wp']->query_vars[ $query_var ] );
		do_action( 'woocommerce_blocks_enqueue_checkout_block_scripts_after' );
		$this->assertTrue( wp_script_is( ScriptName::STOREFRONT_REDEEM_BLOCKS_SCRIPT ) );
	}

	public function order_endpoints(): array {
		return [
			'order-pay'      => [ 'order-pay' ],
			'order-received' => [ 'order-received' ],
		];
	}

	public function test_the_redeem_card_block_shows_with_both_switches_off_and_is_empty_for_an_empty_cart() {
		DesignHelper::update_design(
			[
				'visibility' => [
					'show_redeem_cart'     => false,
					'show_redeem_checkout' => false,
				],
			]
		);
		$block = '<!-- wp:yayloyalty/redeem-card /-->';

		$this->assertStringContainsString( 'data-yl-redeem', do_blocks( $block ) );
		$this->assertStringContainsString( 'wp-block-yayloyalty-redeem-card', do_blocks( $block ) );

		WC()->cart->empty_cart();

		$this->assertMatchesRegularExpression( '#data-yl-redeem-placed[^>]*></div></div>$#', trim( do_blocks( $block ) ) );
	}

	public function test_a_request_checkout_would_refuse_shows_the_card_with_its_switch_off() {
		wp_set_current_user( 1 );
		$user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		( new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() ) )->adjust( $user_id, 50, 'test', 1 );
		wp_set_current_user( $user_id );
		( new SessionIntent() )->apply( null, 100 );
		DesignHelper::update_design( [ 'visibility' => [ 'show_redeem_checkout' => false ] ] );

		$this->assertTrue( $this->prints_row( self::CHECKOUT_HOOK ) );

		( new SessionIntent() )->clear();

		$this->assertFalse( $this->prints_row( self::CHECKOUT_HOOK ) );
	}

	private function prints_row( string $hook ): bool {
		ob_start();
		do_action( $hook );

		return false !== strpos( (string) ob_get_clean(), 'yayloyalty-redeem-row' );
	}
}
