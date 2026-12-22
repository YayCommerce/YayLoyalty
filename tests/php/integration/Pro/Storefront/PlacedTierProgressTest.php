<?php
namespace YayTests\Integration\Pro\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Storefront\AccountMyPoints;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Tier;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Dates;

/**
 * [yayloyalty_tier_progress]: a member's tier card, and nothing for anyone without a tier.
 *
 * @group P-28
 */
final class PlacedTierProgressTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	/** @var array<string, int> */
	private $tiers = [];

	public function set_up() {
		parent::set_up();
		SettingsHelper::update_settings( [ 'enabled' => true, 'tiers_enabled' => true, 'excluded_roles' => [] ] );

		$repository = new TierRepository();
		foreach ( $repository->live() as $tier ) {
			$repository->soft_delete( (int) $tier->get_id(), Dates::now() );
		}
		foreach ( [ [ 'P28 Base', 0, '1.00' ], [ 'P28 Silver', 1000, '1.50' ], [ 'P28 Gold', 2500, '2.00' ] ] as [ $name, $threshold, $multiplier ] ) {
			$this->tiers[ $name ] = $repository->insert( new Tier( null, $name, $threshold, 0, $multiplier, 0, '#94a3b8', Dates::now(), Dates::now(), null ) );
		}
		$repository->rerank();

		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		( new CustomerRepository() )->ensure_row( $this->user_id );
		$this->hold( 'P28 Silver', 1800 );
		wp_set_current_user( $this->user_id );
	}

	public function test_a_member_sees_their_tier_multiplier_and_progress() {
		$html = do_shortcode( '[yayloyalty_tier_progress]' );

		$this->assertStringContainsString( '>Your tier</h3>', $html );
		$this->assertStringContainsString( 'P28 Silver tier', $html );
		$this->assertStringContainsString( '1.5× ', $html );
		$this->assertStringContainsString( 'Progress to P28 Gold', $html );
		$this->assertStringContainsString( '700 ', $html );
		$this->assertStringContainsString( '--yayloyalty-tier-color', $html );
		$this->assertStringNotContainsString( 'All tiers', $html );
	}

	public function test_a_tier_without_a_multiplier_shows_none() {
		$this->hold( 'P28 Base', 200 );

		$html = do_shortcode( '[yayloyalty_tier_progress]' );

		$this->assertStringContainsString( 'P28 Base tier', $html );
		$this->assertStringNotContainsString( '×', $html );
	}

	public function test_the_title_options_apply() {
		$this->assertStringContainsString( '>VIP</h3>', do_shortcode( '[yayloyalty_tier_progress title="VIP"]' ) );
		$this->assertStringNotContainsString( '<h3', do_shortcode( '[yayloyalty_tier_progress show_title="no"]' ) );
	}

	public function test_the_bar_keeps_its_values_and_my_points_card_shows_no_multiplier() {
		ob_start();
		AccountMyPoints::render();
		$tab  = (string) ob_get_clean();
		$card = substr( $tab, (int) strpos( $tab, 'yayloyalty-account__tiers-head' ), (int) strpos( $tab, 'All tiers' ) - (int) strpos( $tab, 'yayloyalty-account__tiers-head' ) );

		foreach ( [ do_shortcode( '[yayloyalty_tier_progress]' ), $card ] as $html ) {
			$this->assertStringContainsString( 'aria-valuemin="0"', $html );
			$this->assertStringContainsString( 'aria-valuemax="2500"', $html );
			$this->assertStringContainsString( 'aria-valuenow="1800"', $html );
		}
		$this->assertStringContainsString( 'P28 Silver tier', $card );
		$this->assertStringNotContainsString( '×', $card );
	}

	/** @dataProvider ineligible */
	public function test_anyone_without_a_tier_gets_nothing( callable $given ) {
		$given( $this->user_id );

		$this->assertSame( '', do_shortcode( '[yayloyalty_tier_progress title="VIP"]' ) );
	}

	public function ineligible(): array {
		return [
			'a guest'           => [ static function () { wp_set_current_user( 0 ); } ],
			'opted out'         => [ static function ( int $user_id ) { update_user_meta( $user_id, ProgramGate::META_OPTED_OUT, 1 ); } ],
			'an excluded role'  => [ static function () { SettingsHelper::update_settings( [ 'excluded_roles' => [ 'customer' ] ] ); } ],
			'no tier yet'       => [ static function ( int $user_id ) { ( new CustomerRepository() )->set_tier_state( $user_id, [ 'tier_id' => null ] ); } ],
			'tiers off'         => [ static function () { SettingsHelper::update_settings( [ 'tiers_enabled' => false ] ); } ],
			'the program off'   => [ static function () { SettingsHelper::update_settings( [ 'enabled' => false ] ); } ],
			'no key'            => [ static function () { delete_option( 'yayloyalty_license_key' ); } ],
			'Lite, without Pro' => [ static function () { remove_all_filters( AccountMyPoints::MEMBER_TIER_FILTER ); } ],
		];
	}

	private function hold( string $tier, int $progress ): void {
		( new CustomerRepository() )->set_tier_state( $this->user_id, [ 'tier_id' => $this->tiers[ $tier ], 'tier_progress_value' => $progress ] );
	}
}
