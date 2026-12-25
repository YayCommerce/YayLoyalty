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

	/** @group P-40 */
	public function test_for_adjust_run_composes_one_key_per_user_and_run() {
		$this->assertSame( 'adjust:7:run:9007199254740991:bulk', IdempotencyKey::for_adjust_run( 7, 9007199254740991 ) );
	}

	/** @group P-40 */
	public function test_for_adjust_run_refuses_a_run_without_an_id() {
		$this->expectException( \InvalidArgumentException::class );

		IdempotencyKey::for_adjust_run( 7, 0 );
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
	 * @group P-38
	 * @dataProvider order_claims
	 */
	public function test_only_an_orders_earn_key_claims_the_order( ?string $claim, ?string $key ) {
		$this->assertSame( $claim, IdempotencyKey::order_claim_of( $key ) );
	}

	public static function order_claims(): array {
		return [
			'order points'          => [ 'order:1234:purchase', IdempotencyKey::for_earn( 7, 'order', 1234, 'purchase' ) ],
			'another customer'      => [ 'order:1234:purchase', IdempotencyKey::for_earn( 8, 'order', 1234, 'purchase' ) ],
			'a milestone step'      => [ 'order:1234:ms_12_1', IdempotencyKey::for_earn( 7, 'order', 1234, 'ms_12_1' ) ],
			'the next step'         => [ 'order:1234:ms_12_2', IdempotencyKey::for_earn( 7, 'order', 1234, 'ms_12_2' ) ],
			'a referral'            => [ null, IdempotencyKey::for_earn( 7, 'referral', 1234, 'referral' ) ],
			'a review'              => [ null, IdempotencyKey::for_earn( 7, 'comment', 1234, 'review' ) ],
			'a cancelled order'     => [ null, IdempotencyKey::compose( 'refund_earn', 7, 'order', 1234, 'purchase' ) ],
			'points spent on it'    => [ null, IdempotencyKey::compose( 'redeem', 7, 'order', 1234, 'reward_5' ) ],
			'a manual adjustment'   => [ null, null ],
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

	public function test_for_automation_composes_an_earn_key_within_the_column() {
		$this->assertSame( 'earn:7:automation:9007199254740991:automation', IdempotencyKey::for_automation( 7, 9007199254740991 ) );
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

	/**
	 * @group P-13
	 * @dataProvider invalid_automation_parts
	 */
	public function test_refuses_automation_outside_an_earn_key_with_its_own_reference( string $type, string $reference_type, string $qualifier ) {
		$this->expectException( \InvalidArgumentException::class );

		IdempotencyKey::compose( $type, 7, $reference_type, 1, $qualifier );
	}

	public function invalid_automation_parts(): array {
		return [
			'qualifier on an order'         => [ 'earn', 'order', 'automation' ],
			'qualifier on a tier'           => [ 'earn', 'tier', 'automation' ],
			'qualifier on a clawback'       => [ 'refund_earn', 'automation', 'automation' ],
			'trigger on the reference'      => [ 'earn', 'automation', 'purchase' ],
			'tier bonus on the reference'   => [ 'earn', 'automation', 'tier_bonus' ],
			'reward type on the reference'  => [ 'redeem', 'automation', 'flexible_discount' ],
			'expire day on the reference'   => [ 'expire', 'automation', '20261112' ],
		];
	}

	public function test_reads_the_qualifier_back_from_a_key() {
		$this->assertSame( 'purchase', IdempotencyKey::qualifier_of( 'earn:7:order:1234:purchase' ) );
	}

	public function test_refuses_to_read_a_qualifier_from_a_malformed_key() {
		$this->expectException( \InvalidArgumentException::class );

		IdempotencyKey::qualifier_of( 'earn:7:order:1234:' );
	}
}
