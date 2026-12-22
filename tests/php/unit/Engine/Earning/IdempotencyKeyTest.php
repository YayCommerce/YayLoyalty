<?php
namespace YayTests\Unit\Engine\Earning;

use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayTests\Unit\TestCase;

/**
 * @group baseline
 */
final class IdempotencyKeyTest extends TestCase {

	public function test_composes_one_key_per_user_reference_and_qualifier() {
		$this->assertSame( 'earn:7:order:1234:purchase', IdempotencyKey::for_earn( 7, 'order', 1234, 'purchase' ) );
		$this->assertSame( 'redeem:7:order:1234:reward_5', IdempotencyKey::compose( 'redeem', 7, 'order', 1234, 'reward_5' ) );
		$this->assertSame( 'expire:1:user:1:20261112', IdempotencyKey::compose( 'expire', 1, 'user', 1, '20261112' ) );
	}

	/** @group P-26 */
	public function test_a_later_redeem_row_composes_a_numbered_key() {
		$this->assertSame( 'redeem:7:order:1234:flexible_discount_2', IdempotencyKey::compose( 'redeem', 7, 'order', 1234, IdempotencyKey::nth_redeem_qualifier( 'flexible_discount', 2 ) ) );
		$this->assertSame( 'refund_redeem:7:redemption:9:reward_5_12', IdempotencyKey::compose( 'refund_redeem', 7, 'redemption', 9, IdempotencyKey::nth_redeem_qualifier( 'reward_5', 12 ) ) );
	}

	public function test_still_composes_a_pro_trigger_on_a_lite_site() {
		$this->assertSame( 'earn:7:user:7:birthday', IdempotencyKey::for_earn( 7, 'user', 7, 'birthday' ) );
	}

	/**
	 * @dataProvider invalid_parts
	 */
	public function test_refuses_a_part_outside_its_vocabulary( string $type, int $user_id, string $reference_type, int $reference_id, string $qualifier ) {
		$this->expectException( \InvalidArgumentException::class );

		IdempotencyKey::compose( $type, $user_id, $reference_type, $reference_id, $qualifier );
	}

	public function invalid_parts(): array {
		return [
			'unknown ledger type'          => [ 'bogus', 7, 'order', 1, 'purchase' ],
			'no user'                      => [ 'earn', 0, 'order', 1, 'purchase' ],
			'unknown reference type'       => [ 'earn', 7, 'bogus', 1, 'purchase' ],
			'no reference id'              => [ 'earn', 7, 'order', 0, 'purchase' ],
			'reward type as earn trigger'  => [ 'earn', 7, 'order', 1, 'flexible_discount' ],
			'reward id zero'               => [ 'redeem', 7, 'order', 1, 'reward_0' ],
			'reward id with leading zero'  => [ 'redeem', 7, 'order', 1, 'reward_05' ],
			'first redeem row numbered'    => [ 'redeem', 7, 'order', 1, 'reward_5_1' ],
			'redeem number leading zero'   => [ 'redeem', 7, 'order', 1, 'flexible_discount_02' ],
			'reward id with trailing line' => [ 'redeem', 7, 'order', 1, "reward_5\n" ],
			'expire day with dashes'       => [ 'expire', 7, 'user', 7, '2026-11-12' ],
			'milestone campaign zero'      => [ 'earn', 7, 'order', 1, 'ms_0_1' ],
			'milestone step zero'          => [ 'earn', 7, 'order', 1, 'ms_12_0' ],
			'milestone step leading zero'  => [ 'earn', 7, 'order', 1, 'ms_12_05' ],
			'milestone on a redeem key'    => [ 'redeem', 7, 'order', 1, 'ms_12_1' ],
		];
	}

	/**
	 * @group P-8
	 */
	public function test_for_import_composes_adjust_import_key() {
		$this->assertSame( 'adjust:7:import:4503599627370495:import', IdempotencyKey::for_import( 7, 4503599627370495 ) );
	}

	/**
	 * @group P-8
	 */
	public function test_a_restored_refund_still_composes_its_adjust_key() {
		$this->assertSame( 'adjust:7:refund:9:purchase', IdempotencyKey::compose( 'adjust', 7, 'refund', 9, 'purchase' ) );
	}

	/**
	 * @group P-8
	 * @dataProvider invalid_import_parts
	 */
	public function test_refuses_an_adjust_key_that_is_not_an_import( int $user_id, string $reference_type, int $reference_id, string $qualifier ) {
		$this->expectException( \InvalidArgumentException::class );

		IdempotencyKey::compose( 'adjust', $user_id, $reference_type, $reference_id, $qualifier );
	}

	public function invalid_import_parts(): array {
		return [
			'no import id'             => [ 7, 'import', 0, 'import' ],
			'trigger as qualifier'     => [ 7, 'import', 1, 'purchase' ],
			'import on another ref'    => [ 7, 'order', 1, 'import' ],
			'no user'                  => [ 0, 'import', 1, 'import' ],
		];
	}

	/**
	 * @group P-13
	 */
	public function test_a_milestone_step_composes_earn_and_refund_earn_keys() {
		$qualifier = IdempotencyKey::milestone_qualifier( 12, 10 );

		$this->assertSame( 'earn:7:order:1234:ms_12_10', IdempotencyKey::for_earn( 7, 'order', 1234, $qualifier ) );
		$this->assertSame( 'refund_earn:7:refund:88:ms_12_10', IdempotencyKey::compose( 'refund_earn', 7, 'refund', 88, $qualifier ) );
	}

	/**
	 * @group P-13
	 */
	public function test_parses_a_milestone_qualifier_back() {
		$this->assertSame(
			[
				'campaign_id' => 12,
				'step'        => 10,
			],
			IdempotencyKey::parse_milestone( IdempotencyKey::milestone_qualifier( 12, 10 ) )
		);
		$this->assertNull( IdempotencyKey::parse_milestone( 'purchase' ) );
		$this->assertNull( IdempotencyKey::parse_milestone( "ms_12_10\n" ) );
	}

	public function test_reads_the_qualifier_back_from_a_key() {
		$this->assertSame( 'purchase', IdempotencyKey::qualifier_of( 'earn:7:order:1234:purchase' ) );
	}

	public function test_refuses_to_read_a_qualifier_from_a_malformed_key() {
		$this->expectException( \InvalidArgumentException::class );

		IdempotencyKey::qualifier_of( 'earn:7:order:1234:' );
	}
}
