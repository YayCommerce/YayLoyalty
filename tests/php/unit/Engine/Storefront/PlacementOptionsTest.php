<?php
namespace YayTests\Unit\Engine\Storefront;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Pro\Storefront\RewardsPanel;
use YayTests\Unit\TestCase;

/**
 * @group P-19
 */
final class PlacementOptionsTest extends TestCase {

	private const PLACEMENTS = [ PlacementOptions::POINTS_BALANCE, PlacementOptions::WAYS_TO_EARN, PlacementOptions::WAYS_TO_REDEEM, PlacementOptions::REDEEM_CARD ];

	protected function set_up() {
		parent::set_up();
		Functions\when( 'sanitize_text_field' )->alias(
			static function ( $text ) {
				return trim( strip_tags( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- WordPress is not loaded.
			}
		);
	}

	private function given_pro(): void {
		Filters\expectApplied( PlacementOptions::OPTIONS_FILTER )->zeroOrMoreTimes()->andReturnUsing( [ new RewardsPanel(), 'placement_options' ] );
	}

	/** @return string[] */
	private function offered_parts(): array {
		$parts = [];

		foreach ( self::PLACEMENTS as $placement ) {
			$parts = array_merge( $parts, array_diff( array_keys( PlacementOptions::controls( $placement ) ), [ 'title', 'show_title' ] ) );
		}

		return $parts;
	}

	/**
	 * @dataProvider values
	 *
	 * @param mixed $value
	 */
	public function test_only_no_or_false_hides( $value, bool $expected ) {
		foreach ( [ 'show_title', 'show_pending', 'show_worth', 'show_button', 'show_expiry', 'show_image' ] as $name ) {
			$this->assertSame( $expected, PlacementOptions::read( PlacementOptions::POINTS_BALANCE, [ $name => $value ] )[ $name ], $name );
		}
	}

	public function values(): array {
		return [
			'no'             => [ 'no', false ],
			'spaced and up'  => [ ' NO ', false ],
			'false'          => [ 'false', false ],
			'upper false'    => [ 'FALSE', false ],
			'a block\'s off' => [ false, false ],
			'yes'            => [ 'yes', true ],
			'empty'          => [ '', true ],
			'zero'           => [ '0', true ],
			'int zero'       => [ 0, true ],
			'off'            => [ 'off', true ],
			'a block\'s on'  => [ true, true ],
			'null'           => [ null, true ],
			'not a scalar'   => [ [ 'no' ], true ],
		];
	}

	public function test_missing_options_show_everything_even_without_attributes() {
		foreach ( [ '', null, [] ] as $raw ) {
			$this->assertSame(
				[
					'title'      => '',
					'show_title' => true,
					'show_limit' => true,
				],
				PlacementOptions::read( PlacementOptions::WAYS_TO_EARN, $raw )
			);
		}
	}

	public function test_an_unknown_name_is_dropped() {
		$this->assertSame(
			[ 'title', 'show_title', 'show_limit' ],
			array_keys(
				PlacementOptions::read(
					PlacementOptions::WAYS_TO_EARN,
					[
						'titel'        => 'x',
						'show_balance' => 'no',
						0              => 'no',
					]
				)
			)
		);
	}

	public function test_a_title_is_plain_text() {
		$this->assertSame( 'Say "hi" [now] x', PlacementOptions::read( PlacementOptions::REDEEM_CARD, [ 'title' => 'Say "hi" [now] <b>x</b>' ] )['title'] );
		$this->assertSame( '', PlacementOptions::read( PlacementOptions::REDEEM_CARD, [ 'title' => [ 'x' ] ] )['title'] );
	}

	public function test_lite_offers_six_parts_and_a_stored_pro_option_still_shows() {
		$this->assertCount( 6, $this->offered_parts() );

		$options = PlacementOptions::read( PlacementOptions::WAYS_TO_REDEEM, [ 'show_discount' => 'no', 'show_rewards' => false ] );
		$this->assertTrue( $options['show_discount'] );
		$this->assertTrue( $options['show_rewards'] );
		$this->assertTrue( PlacementOptions::read( PlacementOptions::WAYS_TO_EARN, [ 'show_limit' => 'no' ] )['show_limit'] );
		$this->assertArrayHasKey( 'show_rewards', PlacementOptions::attributes( PlacementOptions::WAYS_TO_REDEEM ) );
	}

	public function test_pro_offers_nine_parts() {
		$this->given_pro();

		$this->assertCount( 9, $this->offered_parts() );
		$this->assertFalse( PlacementOptions::read( PlacementOptions::WAYS_TO_EARN, [ 'show_limit' => 'no' ] )['show_limit'] );
		$this->assertFalse( PlacementOptions::read( PlacementOptions::WAYS_TO_REDEEM, [ 'show_discount' => 'no' ] )['show_discount'] );
		$this->assertTrue( PlacementOptions::read( PlacementOptions::WAYS_TO_REDEEM, [ 'show_discount' => 'no' ] )['show_rewards'] );
	}

	public function test_the_title_options_come_first() {
		foreach ( self::PLACEMENTS as $placement ) {
			$this->assertSame( [ 'show_title', 'title' ], array_slice( array_keys( PlacementOptions::controls( $placement ) ), 0, 2 ), $placement );
		}
	}
}
