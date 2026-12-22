<?php
namespace YayTests\Integration\Pro\Storefront;

use WP_Block_Type_Registry;
use WP_UnitTestCase;
use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Engine\Storefront\Placements;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Pro\Referrals\ReferralSettings;
use YayLoyalty\Pro\Storefront\AccountReferrals;
use YayLoyalty\Pro\Storefront\AccountTier;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\TierRepository;

/**
 * The Referral link and Tier progress blocks: offered with Pro only, printing what their shortcodes print.
 *
 * @group P-28
 */
final class PlacedProBlocksTest extends WP_UnitTestCase {

	private const PRO  = [ 'yayloyalty/referral-link', 'yayloyalty/tier-progress' ];
	private const LITE = [ 'yayloyalty/points-balance', 'yayloyalty/ways-to-earn', 'yayloyalty/ways-to-redeem' ];

	public function tear_down() {
		parent::tear_down();
		$this->register_again();
	}

	public function test_pro_offers_both_blocks_with_their_title_options() {
		$options = $this->register_again();

		foreach ( self::PRO as $name ) {
			$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( $name ), $name );
			$this->assertSame( [ 'show_title', 'title' ], array_keys( $options[ $name ] ) );
		}
	}

	public function test_without_pro_neither_block_is_registered_or_sent_to_the_editor() {
		$options = $this->register_again( false );

		foreach ( self::PRO as $name ) {
			$this->assertFalse( WP_Block_Type_Registry::get_instance()->is_registered( $name ), $name );
			$this->assertArrayNotHasKey( $name, $options );
		}
		foreach ( self::LITE as $name ) {
			$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( $name ), $name );
		}
		$this->assertSame( '', trim( do_blocks( '<!-- wp:yayloyalty/referral-link /--><!-- wp:yayloyalty/tier-progress /-->' ) ) );
	}

	public function test_the_blocks_print_the_shortcodes_and_follow_the_title_options() {
		update_option( ReferralSettings::OPTION, [ 'enabled' => true ] );
		SettingsHelper::update_settings( [ 'enabled' => true, 'tiers_enabled' => true, 'excluded_roles' => [] ] );
		$user_id   = self::factory()->user->create( [ 'role' => 'customer' ] );
		$customers = new CustomerRepository();
		$customers->ensure_row( $user_id );
		$tier = ( new TierRepository() )->live()[0];
		$customers->set_tier_state( $user_id, [ 'tier_id' => $tier->get_id() ] );
		wp_set_current_user( $user_id );

		$link = do_blocks( '<!-- wp:yayloyalty/referral-link {"title":"Invite"} /-->' );
		$card = do_blocks( '<!-- wp:yayloyalty/tier-progress {"show_title":false} /-->' );

		$this->assertStringContainsString( 'wp-block-yayloyalty-referral-link', $link );
		$this->assertStringContainsString( '>Invite</h3>', $link );
		$this->assertStringContainsString( '?yl_ref=' . $customers->find_referral_code( $user_id ), $link );
		$this->assertStringContainsString( 'wp-block-yayloyalty-tier-progress', $card );
		$this->assertStringContainsString( $tier->get_name() . ' tier', $card );
		$this->assertStringNotContainsString( '<h3', $card );
	}

	/** @return array<string, array<string, string>> What the editor script is sent. */
	private function register_again( bool $with_pro = true ): array {
		foreach ( array_merge( self::PRO, self::LITE ) as $name ) {
			if ( WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				unregister_block_type( $name );
			}
		}

		wp_deregister_script( ScriptName::BLOCKS_EDITOR_SCRIPT );
		Placements::register_editor_script();
		Placements::register_blocks();

		if ( $with_pro ) {
			AccountReferrals::register_block();
			( new AccountTier() )->register_block();
		}

		preg_match_all( '/\{\}, (\{.+\}) \);/', implode( "\n", (array) wp_scripts()->get_data( ScriptName::BLOCKS_EDITOR_SCRIPT, 'before' ) ), $sent );

		return array_merge( ...array_map( static function ( string $json ): array { return json_decode( $json, true ); }, $sent[1] ) );
	}
}
