<?php
namespace YayTests\Integration\Pro\Helpers;

use WP_UnitTestCase;
use YayLoyalty\Pro\Helpers\CustomerSegmentsHelper;
use YayLoyalty\Pro\YayLoyaltyPro;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Dates;

/**
 * A saved segment keeps the tier it filters on after that tier is deleted, through every later write.
 *
 * @group P-42
 */
final class CustomerSegmentsHelperTest extends WP_UnitTestCase {

	/** @var string */
	private $gold;

	public function set_up() {
		parent::set_up();

		if ( ! class_exists( YayLoyaltyPro::class ) ) {
			$this->markTestSkipped( 'Pro is not booted on this site.' );
		}

		delete_option( CustomerSegmentsHelper::OPTION_SEGMENTS );

		$tiers      = new TierRepository();
		$live       = $tiers->live();
		$gold       = (int) end( $live )->get_id();
		$this->gold = (string) $gold;

		CustomerSegmentsHelper::append_segment( 'Gold members', [ 'tier' => [ $this->gold ] ] );
		$tiers->soft_delete( $gold, Dates::now() );
	}

	public function test_a_deleted_tier_stays_after_another_segment_is_saved_and_removed() {
		$this->assertSame( [ $this->gold ], $this->tier_of( 'Gold members' ) );

		CustomerSegmentsHelper::append_segment( 'Other', [] );
		$this->assertSame( [ $this->gold ], $this->tier_of( 'Gold members' ) );
		$this->assertSame( [], $this->tier_of( 'Other' ) );

		CustomerSegmentsHelper::remove_segment( 'Other' );
		$this->assertSame( [ $this->gold ], $this->tier_of( 'Gold members' ) );
	}

	public function test_values_that_are_no_tier_are_still_dropped() {
		CustomerSegmentsHelper::append_segment( 'Mixed', [ 'tier' => [ 'none', '0', '-1', 'x', [ 1 ], '7', '7' ] ] );

		$this->assertSame( [ 'none', '7' ], $this->tier_of( 'Mixed' ) );
	}

	/** @return string[] The tier filter as stored, not only as read. */
	private function tier_of( string $name ): array {
		$stored = array_column( get_option( CustomerSegmentsHelper::OPTION_SEGMENTS )['items'], 'filters', 'name' );
		$read   = array_column( CustomerSegmentsHelper::get_segments(), 'filters', 'name' );
		$this->assertSame( $stored[ $name ]['tier'], $read[ $name ]['tier'] );

		return $read[ $name ]['tier'];
	}
}
