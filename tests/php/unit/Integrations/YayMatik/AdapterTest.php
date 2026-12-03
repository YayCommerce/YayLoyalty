<?php
namespace YayTests\Unit\Integrations\YayMatik;

use Brain\Monkey\Functions;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Integrations\YayMatik\Adapter;
use YayLoyalty\Models\Customer;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\CustomerReader;
use YayTests\Unit\TestCase;

require_once __DIR__ . '/FakeStep.php';

/**
 * @group P-13
 */
final class AdapterTest extends TestCase {

	/** @var array[] The arguments of each award call. */
	private $calls = [];

	/**
	 * @dataProvider steps_that_award_nothing
	 */
	public function test_award_is_never_called_for_a_step_that_must_not_write( FakeStep $step, string $reason ) {
		$this->assertSame( [ 'skip', $reason ], $this->awarding( Outcome::skipped( 'unused' ) )->award_points( [ 'points' => 50 ], $step ) );
		$this->assertSame( [], $this->calls );
	}

	public function steps_that_award_nothing(): array {
		$user = (object) [ 'ID' => 7 ];

		return [
			'guest'         => [ new FakeStep( null ), 'Guests can’t collect points.' ],
			'test'          => [ new FakeStep( $user, '12.345', true ), 'A test gives no points.' ],
			'outside a run' => [ new FakeStep( $user, '' ), 'Points are awarded only inside a workflow run.' ],
		];
	}

	public function test_an_award_and_its_duplicate_return_the_rows_outputs() {
		$entry = new LedgerEntry( 1, 7, 50, 390, 'earn', 'automation' );
		$done  = [
			'done',
			[
				'points_added' => 50,
				'balance'      => 390,
			],
		];

		foreach ( [ Outcome::awarded( $entry ), Outcome::duplicate( $entry ) ] as $outcome ) {
			$this->assertSame( $done, $this->awarding( $outcome )->award_points( [ 'points' => '50' ], $this->step() ) );
		}

		$this->assertSame( [ 7, 50 ], array_slice( $this->calls[0], 0, 2 ) );
	}

	public function test_the_reference_id_is_stable_per_key_positive_and_exact_in_javascript() {
		$adapter = $this->awarding( Outcome::skipped( 'x' ) );

		foreach ( [ '12.345', '12.345', '12.346' ] as $key ) {
			$adapter->award_points( [ 'points' => 1 ], $this->step( $key ) );
		}

		list( $first, $again, $other ) = array_column( $this->calls, 2 );

		$this->assertSame( $first, $again );
		$this->assertNotSame( $first, $other );
		$this->assertGreaterThan( 0, $first );
		$this->assertLessThanOrEqual( 9007199254740991, $first );
	}

	/**
	 * @dataProvider gate_reasons
	 */
	public function test_a_gate_skips_the_step_with_its_sentence( string $reason, string $sentence ) {
		$this->assertSame( [ 'skip', $sentence ], $this->awarding( Outcome::skipped( $reason ) )->award_points( [ 'points' => 50 ], $this->step() ) );
	}

	public function gate_reasons(): array {
		return [
			[ 'program_paused', 'The loyalty program is paused.' ],
			[ 'opted_out', 'The customer opted out of the loyalty program.' ],
			[ 'excluded_role', 'The customer’s role is excluded from the loyalty program.' ],
			[ 'anything_else', 'The customer can’t earn points right now.' ],
		];
	}

	public function test_an_exception_is_logged_and_fails_the_step() {
		$logger = \Mockery::mock();
		$logger->shouldReceive( 'log' )->once()->with( 'error', \Mockery::pattern( '/user #7: boom/' ), \Mockery::any() );
		Functions\when( 'wc_get_logger' )->justReturn( $logger );

		$adapter = new Adapter(
			$this->customers( null ),
			static function () {
				throw new \RuntimeException( 'boom' );
			},
			true
		);

		$this->assertSame( 'fail', $adapter->award_points( [ 'points' => 50 ], $this->step() )[0] );
	}

	/**
	 * @dataProvider customers_with_fields
	 */
	public function test_points_and_tier_fields( int $user_id, ?array $row, bool $is_pro, bool $tiers_enabled, int $points, string $tier ) {
		$this->given_settings( [ 'tiers_enabled' => $tiers_enabled ] );
		$adapter  = new Adapter( $this->customers( $row ), null, $is_pro );
		$customer = $this->customer_view( $user_id );

		$this->assertSame( $points, $adapter->customer_points( $customer ) );
		$this->assertSame( $tier, $adapter->customer_tier( $customer ) );
	}

	public function customers_with_fields(): array {
		$row = [
			'user_id' => 7,
			'balance' => 340,
			'tier_id' => 3,
		];

		return [
			'in a tier'              => [ 7, $row, true, true, 340, '3' ],
			'no tier'                => [ 7, [ 'tier_id' => null ] + $row, true, true, 340, '' ],
			'guest'                  => [ 0, $row, true, true, 0, '' ],
			'missing row'            => [ 7, null, true, true, 0, '' ],
			'tiers off'              => [ 7, $row, true, false, 340, '' ],
			'Lite, tiers left on'    => [ 7, $row, false, true, 340, '' ],
		];
	}

	/**
	 * @dataProvider setup_issues
	 */
	public function test_tier_setup_issue( bool $is_pro, bool $tiers_enabled, string $issue ) {
		$this->given_settings( [ 'tiers_enabled' => $tiers_enabled ] );

		$this->assertSame( $issue, ( new Adapter( $this->customers( null ), null, $is_pro ) )->tier_setup_issue() );
	}

	public function setup_issues(): array {
		return [
			'Lite'                => [ false, false, 'Needs YayLoyalty PRO with tiers turned on.' ],
			'Lite, tiers left on' => [ false, true, 'Needs YayLoyalty PRO with tiers turned on.' ],
			'Pro, tiers off'      => [ true, false, 'Turn on tiers in YayLoyalty to use this trigger.' ],
			'Pro, tiers on'       => [ true, true, '' ],
		];
	}

	private function awarding( Outcome $outcome ): Adapter {
		return new Adapter(
			$this->customers( null ),
			function ( ...$args ) use ( $outcome ): Outcome {
				$this->calls[] = $args;

				return $outcome;
			},
			true
		);
	}

	private function step( string $key = '12.345' ): FakeStep {
		return new FakeStep( (object) [ 'ID' => 7 ], $key );
	}

	private function customers( ?array $row ): CustomerReader {
		$reader = \Mockery::mock( CustomerReader::class );
		$reader->shouldReceive( 'find_by_user_id' )->with( 7 )->andReturn( null === $row ? null : Customer::from_row( $row ) );

		return $reader;
	}

	private function customer_view( int $user_id ): object {
		$view = \Mockery::mock();
		$view->shouldReceive( 'user_id' )->andReturn( $user_id );

		return $view;
	}
}
