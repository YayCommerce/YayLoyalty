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

	public function test_the_expiring_email_is_a_feature_a_workflow_can_take_over() {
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

		$feature = $module->features[ Handover::FEATURE ];
		$this->assertSame( [ Handover::FEATURE ], array_keys( $module->features ) );
		$this->assertSame( [ 'yayloyalty_points_expiring' ], $feature['triggers'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=yayloyalty#/settings/emails', $feature['settings_url'] );
		$this->assertInstanceOf( Handover::class, $feature['draft'][0] );
		$this->assertSame( 'points_expiring_draft', $feature['draft'][1] );
		$this->assertCount( 3, $feature['ideas'] );
		$this->assertArrayNotHasKey( 'docs_url', $feature );
		$this->assertDoesNotMatchRegularExpression( '/\bpro\b/i', $feature['label'] . implode( ' ', $feature['ideas'] ) );
		$this->assertNotFalse( has_filter( 'woocommerce_email_enabled_' . Handover::EMAIL_ID ) );
	}

	public function test_a_yaymatik_without_features_still_loads_the_module() {
		$module = \Mockery::mock();
		$module->shouldReceive( 'ok' )->andReturn( true );
		$module->shouldReceive( 'data_fields', 'trigger', 'action', 'template' )->andReturn( true );

		$this->register( $module );

		$this->assertNotFalse( has_filter( 'woocommerce_email_enabled_' . Handover::EMAIL_ID ) );
	}

	public function test_nothing_is_hooked_unless_the_module_registered() {
		$module = \Mockery::mock();
		$module->shouldReceive( 'ok' )->andReturn( false );

		$this->register( $module );

		$this->assertFalse( has_filter( 'woocommerce_email_enabled_' . Handover::EMAIL_ID ) );
	}

	/**
	 * @param object $module What the registrar hands back.
	 */
	private function register( $module ): void {
		$registrar = \Mockery::mock();
		$registrar->shouldReceive( 'module' )->once()->andReturn( $module );

		( new Declarations( new Adapter( \Mockery::mock( CustomerReader::class ), null, true ) ) )->register( $registrar );
	}
}
