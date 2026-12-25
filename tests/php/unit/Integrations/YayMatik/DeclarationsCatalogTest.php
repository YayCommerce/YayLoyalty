<?php
namespace YayTests\Unit\Integrations\YayMatik;

use Brain\Monkey\Functions;
use YayLoyalty\Integrations\YayMatik\Adapter;
use YayLoyalty\Integrations\YayMatik\Declarations;
use YayLoyalty\Integrations\YayMatik\Handover;
use YayLoyalty\Repositories\CustomerReader;
use YayTests\Unit\TestCase;

/**
 * What the module declares to YayMatik: the P-13 contract kept, and what P-15 adds.
 *
 * @group P-15
 */
final class DeclarationsCatalogTest extends TestCase {

	/** @var object The module the declarations wrote to. */
	private $module;

	/** @var Adapter */
	private $adapter;

	protected function set_up() {
		parent::set_up();
		defined( 'YAYLOYALTY_PLUGIN_URL' ) || define( 'YAYLOYALTY_PLUGIN_URL', 'https://example.test/' );
		Functions\when( 'admin_url' )->returnArg();

		$this->module = new class() {

			/** @var array<string, array<string, array>> Kind => id => args. */
			public $declared = [];

			public function ok(): bool {
				return true;
			}

			public function trigger( string $id, array $args ): bool {
				$this->declared['trigger'][ $id ] = $args;

				return true;
			}

			public function template( string $id, array $args ): bool {
				$this->declared['template'][ $id ] = $args;

				return true;
			}

			public function __call( $name, $args ) {
				return true;
			}
		};

		$registrar = \Mockery::mock();
		$registrar->shouldReceive( 'module' )->andReturn( $this->module );

		$this->adapter = new Adapter( \Mockery::mock( CustomerReader::class ), null, true );
		( new Declarations( $this->adapter ) )->register( $registrar );
	}

	public function test_the_p13_triggers_and_templates_keep_their_ids_and_labels() {
		$labels = static function ( array $declared ): array {
			return array_map(
				static function ( array $args ): string {
					return $args['label'];
				},
				$declared
			);
		};

		$this->assertSame(
			[
				'yayloyalty_points_earned'   => 'Customer earned points',
				'yayloyalty_tier_reached'    => 'Customer reached a tier',
				'yayloyalty_points_expiring' => 'Points expiring soon',
			],
			array_slice( $labels( $this->module->declared['trigger'] ), 0, 3 )
		);
		$this->assertSame(
			[
				'yayloyalty_points_balance'  => 'Points balance email',
				'yayloyalty_tier_coupon'     => 'Tier reward coupon',
				'yayloyalty_points_expiring' => 'Points expiring reminder',
				'yayloyalty_points_waiting'  => 'Points waiting win-back',
			],
			array_slice( $labels( $this->module->declared['template'] ), 0, 4 )
		);
		$this->assertSame(
			[
				'label' => 'Points earned',
				'type'  => 'number',
			],
			$this->module->declared['trigger']['yayloyalty_points_earned']['facts']['points']
		);
	}

	public function test_points_earned_has_a_source_fact_with_the_adapters_options() {
		$source = $this->module->declared['trigger']['yayloyalty_points_earned']['facts']['source'];

		$this->assertSame( 'enum', $source['type'] );
		$this->assertSame( [ $this->adapter, 'source_options' ], $source['options'] );
		$this->assertSame( [ 'order', 'signup', 'review', 'social', 'referral', 'birthday', 'milestone', 'renewal', 'automation' ], array_keys( $this->adapter->source_options() ) );
	}

	public function test_the_referral_triggers_run_for_the_advocate_and_carry_no_personal_data() {
		foreach ( [ 'yayloyalty_referred_friend_signed_up', 'yayloyalty_referral_points_rewarded' ] as $id ) {
			$trigger = $this->module->declared['trigger'][ $id ];

			$this->assertSame( [ 'customer' ], $trigger['provides'], $id );
			$this->assertSame( [], array_diff( array_keys( $trigger['facts'] ?? [] ), [ 'points' ] ), $id );
			$this->assertSame( [ $this->adapter, 'referral_setup_issue' ], $trigger['setup_issue'], $id );
			$this->assertStringEndsWith( '(YayLoyalty PRO)', $trigger['description'], $id );
		}

		$this->assertSame( 'number', $this->module->declared['trigger']['yayloyalty_referral_points_rewarded']['facts']['points']['type'] );
	}

	public function test_points_earned_for_an_action_emails_on_every_branch_but_what_the_email_skips() {
		$steps = $this->module->declared['template']['yayloyalty_points_for_action']['steps'];

		$this->assertSame( 'yayloyalty_points_earned', $steps[0]['step'] );
		$this->assertSame( [ 'order', 'review', 'signup', 'social' ], self::branch_sources( $steps[1] ) );

		$last = self::last_branch( $steps[1] );
		$this->assertSame( Handover::earned_email_condition(), $last['config'] );
		$this->assertTrue( self::ends_in_email( $last['then'] ) );
		$this->assertArrayNotHasKey( 'otherwise', $last, 'Birthday points and a workflow award send nothing.' );
	}

	public function test_the_points_balance_email_skips_what_the_email_skips() {
		$steps = $this->module->declared['template']['yayloyalty_points_balance']['steps'];

		$this->assertSame( Handover::earned_email_condition(), $steps[1]['config'] );
		$this->assertTrue( self::ends_in_email( $steps[1]['then'] ) );
	}

	public function test_the_earned_email_condition_skips_birthday_and_workflow_awards() {
		$this->assertSame(
			[
				[ 'trigger.source', 'is_not', 'birthday' ],
				[ 'trigger.source', 'is_not', 'automation' ],
			],
			array_map(
				static function ( array $rule ): array {
					return [ $rule['field'], $rule['operator'], $rule['value'] ];
				},
				Handover::earned_email_condition()['rules']
			)
		);
		$this->assertSame( 'all', Handover::earned_email_condition()['match'] );
	}

	public function test_the_new_templates_start_from_their_triggers() {
		$templates = $this->module->declared['template'];

		$this->assertSame( 'yayloyalty_birthday_points', $templates['yayloyalty_birthday_coupon']['steps'][0]['step'] );
		$this->assertSame( 'yayloyalty_referred_friend_signed_up', $templates['yayloyalty_referral_friend_joined']['steps'][0]['step'] );
		$this->assertSame( 'yayloyalty_referral_points_rewarded', $templates['yayloyalty_referral_reward']['steps'][0]['step'] );

		foreach ( [ 'yayloyalty_birthday_coupon', 'yayloyalty_referral_friend_joined', 'yayloyalty_referral_reward' ] as $id ) {
			$this->assertTrue( self::ends_in_email( array_slice( $templates[ $id ]['steps'], 1 ) ), $id );
		}
	}

	public function test_birthday_points_have_their_own_trigger_outside_the_hand_over() {
		$trigger = $this->module->declared['trigger']['yayloyalty_birthday_points'];

		$this->assertSame( [ 'points' ], array_keys( $trigger['facts'] ) );
		$this->assertSame( [ $this->adapter, 'birthday_setup_issue' ], $trigger['setup_issue'] );
		$this->assertStringEndsWith( '(YayLoyalty PRO)', $trigger['description'] );
		$this->assertSame( '', $this->adapter->birthday_setup_issue() );
		$this->assertSame( 'Needs YayLoyalty PRO with a birthday points campaign.', ( new Adapter( \Mockery::mock( CustomerReader::class ), null, false ) )->birthday_setup_issue() );
	}

	public function test_no_text_names_the_paid_edition_except_as_pro() {
		$this->assertDoesNotMatchRegularExpression( '/\bPro\b/', (string) json_encode( $this->module->declared ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}

	public function test_the_referral_setup_issue_per_edition_and_program_state() {
		$lite = new Adapter( \Mockery::mock( CustomerReader::class ), null, false );
		$this->assertSame( 'Needs YayLoyalty PRO with the referral program turned on.', $lite->referral_setup_issue() );

		$this->given_settings( [ 'enabled' => false ] );
		$this->assertSame( 'Turn on the loyalty program in YayLoyalty to use this trigger.', $this->adapter->referral_setup_issue() );

		$this->given_settings( [] );
		$this->assertSame( 'Turn on the referral program in YayLoyalty to use this trigger.', $this->adapter->referral_setup_issue() );

		\Brain\Monkey\Filters\expectApplied( 'yayloyalty_referral_program_live' )->andReturn( true );
		$this->assertSame( '', $this->adapter->referral_setup_issue() );
	}

	/**
	 * Whether a list of steps ends in a customer email, on every path through its conditions.
	 *
	 * @param array[] $steps
	 */
	private static function ends_in_email( array $steps ): bool {
		$last = end( $steps );

		if ( ! $last ) {
			return false;
		}

		if ( 'condition' === $last['step'] ) {
			return self::ends_in_email( $last['then'] ?? [] ) && self::ends_in_email( $last['otherwise'] ?? [] );
		}

		return 'send_email' === $last['step'] && '{{ customer.email }}' === $last['config']['to'];
	}

	/**
	 * @return string[] The source each branch checks, in order, up to the last condition.
	 */
	private static function branch_sources( array $step ): array {
		$sources = [];

		while ( isset( $step['otherwise'] ) ) {
			$sources[] = $step['config']['rules'][0]['value'];
			$step      = $step['otherwise'][0];
		}

		return $sources;
	}

	/** The condition every other branch falls through to. */
	private static function last_branch( array $step ): array {
		while ( isset( $step['otherwise'] ) ) {
			$step = $step['otherwise'][0];
		}

		return $step;
	}
}
