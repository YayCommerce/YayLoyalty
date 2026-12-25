<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

/**
 * A tier filter never widens to every customer: a deleted tier, tiers turned off or an unusable value matches
 * no one, on every route that takes the Customers page's filters.
 *
 * @group P-42
 */
final class CustomerTierFilterTest extends WP_UnitTestCase {

	/** @var int[] Bronze, Silver, Gold ids. */
	private $tiers;

	/** @var int[] user ids by name. */
	private $users;

	public function set_up() {
		parent::set_up();

		$user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		get_userdata( $user_id )->add_cap( Capabilities::VIEW );
		get_userdata( $user_id )->add_cap( Capabilities::MANAGE_POINTS );
		wp_set_current_user( $user_id );

		SettingsHelper::update_settings( [ 'tiers_enabled' => true ] );

		$this->tiers = array_map( static fn( $tier ) => (int) $tier->get_id(), ( new TierRepository() )->live() );
		$this->assertCount( 3, $this->tiers );

		$this->users = [
			'silver' => $this->customer( 'P42 silver', 500, $this->tiers[1] ),
			'gold'   => $this->customer( 'P42 gold', 5000, $this->tiers[2] ),
			'none'   => $this->customer( 'P42 none', 10, null ),
		];
	}

	public function test_live_tiers_match_their_members() {
		$this->assertMatches( [ 'gold' ], (string) $this->tiers[2] );
		$this->assertMatches( [ 'none', 'silver', 'gold' ], '' );
	}

	public function test_a_deleted_tier_matches_no_one_while_customers_still_hold_it() {
		$gold = $this->tiers[2];
		( new TierRepository() )->soft_delete( $gold, Dates::now() );

		$this->assertMatches( [], (string) $gold );
		$this->assertMatches( [], (string) $gold, [ 'balance_range' => '1000-10000' ] );
		$this->assertMatches( [ 'silver' ], $gold . ',' . $this->tiers[1] );
		$this->assertMatches( [ 'none' ], $gold . ',none' );
	}

	public function test_any_tier_filter_matches_no_one_while_tiers_are_off() {
		SettingsHelper::update_settings( [ 'tiers_enabled' => false ] );

		$this->assertMatches( [], (string) $this->tiers[2] );
		$this->assertMatches( [], 'none' );
		$this->assertMatches( [ 'none', 'silver', 'gold' ], '' );
	}

	public function test_unusable_values_match_no_one() {
		$this->assertMatches( [], '0' );
		$this->assertMatches( [], 'gold' );
		$this->assertMatches( [], '999999' );
	}

	/**
	 * The list, the export and the Adjust points preview answer alike.
	 *
	 * @param string[] $names In balance order, lowest first.
	 */
	private function assertMatches( array $names, string $tier, array $filters = [] ) {
		$expected = array_map( fn( $name ) => $this->users[ $name ], $names );
		$filters += [
			'search' => 'P42',
			'tier'   => $tier,
		];

		$list = $this->get( '/yayloyalty/v1/customers', $filters );
		$this->assertSame( $expected, wp_list_pluck( $list['data'], 'user_id' ), 'list' );
		$this->assertSame( $expected, $this->get( '/yayloyalty/v1/customers/export', $filters )['user_ids'], 'export' );

		$preview = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/adjust/preview' );
		$preview->set_body_params( [ 'filters' => $filters ] );
		$data = rest_do_request( $preview )->get_data();
		$this->assertSame( count( $expected ), $data['count'], 'preview count' );
		$this->assertSame( [] === $expected, 0 === $data['selected_liability_points'], 'preview liability' );
	}

	private function get( string $route, array $params ): array {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params + [ 'order' => 'asc' ] );

		return rest_do_request( $request )->get_data();
	}

	private function customer( string $name, int $balance, ?int $tier_id ): int {
		$user_id = self::factory()->user->create( [ 'display_name' => $name ] );
		$GLOBALS['wpdb']->replace(
			Table::name( 'customers' ),
			[
				'user_id' => $user_id,
				'balance' => $balance,
				'tier_id' => $tier_id,
			]
		);

		return $user_id;
	}
}
