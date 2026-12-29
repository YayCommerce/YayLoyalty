<?php
namespace YayTests\Unit\Integrations\YayMatik;

use Brain\Monkey\Functions;
use YayLoyalty\Integrations\YayMatik\Adapter;
use YayLoyalty\Integrations\YayMatik\Declarations;
use YayLoyalty\Integrations\YayMatik\Handover;
use YayLoyalty\Repositories\CustomerReader;
use YayTests\Unit\TestCase;

/**
 * @group P-14
 * @group P-57
 */
final class DeclarationsTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		defined( 'YAYLOYALTY_PLUGIN_URL' ) || define( 'YAYLOYALTY_PLUGIN_URL', 'https://example.test/' );
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
	}

	public function test_the_expiring_and_earned_emails_are_features_a_workflow_can_take_over() {
		$module = new class() {

			/** @var array<string, array> */
			public $features = [];

			public function ok(): bool {
				return true;
			}

			public function feature( string $id, array $args ): bool {
				$this->features[ $id ] = $args;

				return true;
			}

			public function __call( $name, $args ) {
				return true;
			}
		};

		$this->register( $module );

		$this->assertSame( [ Handover::EXPIRING_FEATURE, Handover::REFERRAL_FEATURE, Handover::BIRTHDAY_FEATURE, Handover::EARNED_FEATURE ], array_keys( $module->features ) );

		$expected = [
			Handover::EXPIRING_FEATURE => [ 'yayloyalty_points_expiring', 'points_expiring_draft', Handover::EXPIRING_EMAIL_ID ],
			Handover::EARNED_FEATURE   => [ 'yayloyalty_points_earned', 'points_earned_draft', Handover::EARNED_EMAIL_ID ],
		];

		foreach ( $expected as $key => list( $trigger, $draft, $email_id ) ) {
			$feature = $module->features[ $key ];
			$this->assertSame( [ $trigger ], $feature['triggers'], $key );
			$this->assertSame( 'https://example.test/wp-admin/admin.php?page=yayloyalty#/settings/emails', $feature['settings_url'] );
			$this->assertInstanceOf( Handover::class, $feature['draft'][0] );
			$this->assertSame( $draft, $feature['draft'][1] );
			$this->assertCount( 3, $feature['ideas'] );
			$this->assertArrayNotHasKey( 'docs_url', $feature );
			$this->assertDoesNotMatchRegularExpression( '/\bpro\b/i', $feature['label'] . implode( ' ', $feature['ideas'] ) );
			$this->assertNotFalse( has_filter( 'woocommerce_email_enabled_' . $email_id ), $email_id );
		}
	}

	public function test_a_referral_payout_email_is_a_feature_of_the_referral_trigger() {
		$module = new class() {

			/** @var array<string, array> */
			public $features = [];

			public function ok(): bool {
				return true;
			}

			public function feature( string $id, array $args ): bool {
				$this->features[ $id ] = $args;

				return true;
			}

			public function __call( $name, $args ) {
				return true;
			}
		};

		$this->register( $module );

		$feature = $module->features[ Handover::REFERRAL_FEATURE ];
		$this->assertSame( [ 'yayloyalty_referral_points_rewarded' ], $feature['triggers'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=yayloyalty#/referral/settings', $feature['settings_url'] );
		$this->assertArrayNotHasKey( 'draft', $feature );
		$this->assertDoesNotMatchRegularExpression( '/\bpro\b/i', $feature['label'] . implode( ' ', $feature['ideas'] ) );

		$birthday = $module->features[ Handover::BIRTHDAY_FEATURE ];
		$this->assertSame( [ 'yayloyalty_birthday_points' ], $birthday['triggers'] );
		$this->assertSame( 'points_birthday_draft', $birthday['draft'][1] );
		$this->assertDoesNotMatchRegularExpression( '/\bpro\b/i', $birthday['label'] . implode( ' ', $birthday['ideas'] ) );
	}

	public function test_a_yaymatik_without_features_still_loads_the_module() {
		$module = \Mockery::mock();
		$module->shouldReceive( 'ok' )->andReturn( true );
		$module->shouldReceive( 'data_fields', 'trigger', 'action', 'template' )->andReturn( true );

		$this->register( $module );

		$this->assertNotFalse( has_filter( 'woocommerce_email_enabled_' . Handover::EARNED_EMAIL_ID ) );
	}

	public function test_nothing_is_hooked_unless_the_module_registered() {
		$module = \Mockery::mock();
		$module->shouldReceive( 'ok' )->andReturn( false );

		$this->register( $module );

		$this->assertFalse( has_filter( 'woocommerce_email_enabled_' . Handover::EARNED_EMAIL_ID ) );
	}

	public function test_lite_offers_no_feature_for_an_email_only_pro_sends() {
		$module = new class() {

			/** @var array<string, array> */
			public $features = [];

			public function ok(): bool {
				return true;
			}

			public function feature( string $id, array $args ): bool {
				$this->features[ $id ] = $args;

				return true;
			}

			public function __call( $name, $args ) {
				return true;
			}
		};

		$this->register( $module, false );

		$this->assertSame( [ Handover::EXPIRING_FEATURE, Handover::EARNED_FEATURE ], array_keys( $module->features ) );
	}

	/**
	 * @param object $module What the registrar hands back.
	 * @param bool   $is_pro
	 */
	private function register( $module, bool $is_pro = true ): void {
		$registrar = \Mockery::mock();
		$registrar->shouldReceive( 'module' )->once()->andReturn( $module );

		( new Declarations( new Adapter( \Mockery::mock( CustomerReader::class ), null, $is_pro ) ) )->register( $registrar );
	}
}
