<?php
namespace YayTests\Integration\Pro\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Storefront\Placements;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Pro\Referrals\ReferralSettings;
use YayLoyalty\Repositories\CustomerRepository;

/**
 * [yayloyalty_referral_link]: the customer's own link, and nothing for anyone without a Referrals tab.
 *
 * @group P-28
 */
final class PlacedReferralLinkTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	public function set_up() {
		parent::set_up();
		update_option( ReferralSettings::OPTION, [ 'enabled' => true ] );
		SettingsHelper::update_settings( [ 'enabled' => true, 'excluded_roles' => [] ] );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		wp_set_current_user( $this->user_id );
		wp_dequeue_script( 'yayloyalty/script/referral-link' );
	}

	public function test_a_customer_gets_their_own_link_and_the_copy_script() {
		$html = do_shortcode( '[yayloyalty_referral_link]' );
		$code = ( new CustomerRepository() )->find_referral_code( $this->user_id );

		$this->assertStringContainsString( '?yl_ref=' . $code . '"', $html );
		$this->assertStringContainsString( '>Your referral link</h3>', $html );
		$this->assertStringContainsString( 'data-yl-referral-link', $html );
		$this->assertStringContainsString( 'data-copied="Copied"', $html );
		$this->assertTrue( wp_script_is( 'yayloyalty/script/referral-link', 'enqueued' ) );
	}

	public function test_the_title_options_apply() {
		$this->assertStringContainsString( '>Invite friends</h3>', do_shortcode( '[yayloyalty_referral_link title="Invite friends"]' ) );
		$this->assertStringNotContainsString( '<h3', do_shortcode( '[yayloyalty_referral_link show_title="no"]' ) );
	}

	public function test_two_links_on_a_page_have_their_own_field_and_label() {
		preg_match_all( '/<input id="([^"]+)"/', do_shortcode( '[yayloyalty_referral_link][yayloyalty_referral_link]' ), $fields );

		$this->assertCount( 2, array_unique( $fields[1] ) );
		$this->assertNotContains( 'yayloyalty-referral-link', $fields[1] );
	}

	/** @dataProvider ineligible */
	public function test_anyone_without_a_referrals_tab_gets_nothing( callable $given ) {
		$given( $this->user_id );

		$this->assertSame( '', do_shortcode( '[yayloyalty_referral_link title="Invite"]' ) );
		$this->assertFalse( wp_script_is( 'yayloyalty/script/referral-link', 'enqueued' ) );
	}

	public function ineligible(): array {
		return [
			'a guest'              => [ static function () { wp_set_current_user( 0 ); } ],
			'opted out'            => [ static function ( int $user_id ) { update_user_meta( $user_id, ProgramGate::META_OPTED_OUT, 1 ); } ],
			'an excluded role'     => [ static function () { SettingsHelper::update_settings( [ 'excluded_roles' => [ 'customer' ] ] ); } ],
			'the referrals off'    => [ static function () { update_option( ReferralSettings::OPTION, [ 'enabled' => false ] ); } ],
			'the program off'      => [ static function () { SettingsHelper::update_settings( [ 'enabled' => false ] ); } ],
			'no key'               => [ static function () { delete_option( 'yayloyalty_license_key' ); } ],
			'Lite, without Pro'    => [ static function () { remove_all_filters( Placements::REFERRAL_LINK_FILTER ); } ],
		];
	}
}
