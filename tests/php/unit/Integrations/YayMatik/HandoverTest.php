<?php
namespace YayTests\Unit\Integrations\YayMatik;

use Brain\Monkey\Functions;
use YayLoyalty\Integrations\YayMatik\Handover;
use YayTests\Unit\TestCase;

require_once __DIR__ . '/FakeWpUser.php';

/**
 * @group P-14
 */
final class HandoverTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		Functions\when( 'home_url' )->justReturn( 'https://example.test/store' );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wpautop' )->alias(
			static function ( $text ) {
				return '<p>' . $text . '</p>';
			}
		);
	}

	public function test_without_yaymatik_the_email_sends() {
		$handover = new Handover();

		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User() ) );
		$this->assertFalse( $handover->is_email_enabled( false, new \WP_User() ) );
	}

	/**
	 * In its own process, so the fake YayMatik class doesn't reach the other tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_only_a_send_is_skipped_and_only_while_replaced() {
		require_once __DIR__ . '/FakeYayMatik.php';
		$handover = new Handover();

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::FEATURE ];
		$this->assertFalse( $handover->is_email_enabled( true, new \WP_User() ), 'A workflow sends it.' );
		$this->assertTrue( $handover->is_email_enabled( true, null ), 'The merchant’s switch keeps its value.' );
		$this->assertFalse( $handover->is_email_enabled( false, null ), 'Switched off stays off.' );
		$this->assertFalse( $handover->is_email_enabled( false, new \WP_User() ), 'Switched off stays off.' );

		\YayMatik\Extension\YayMatik::$replaced = [ 'another_feature' ];
		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User() ) );

		\YayMatik\Extension\YayMatik::$throws = true;
		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User() ), 'A YayMatik error sends.' );
	}

	public function test_no_state_without_yaymatik() {
		$this->assertNull( Handover::state() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_state_names_the_workflows_that_hold_it() {
		require_once __DIR__ . '/FakeYayMatik.php';
		Functions\when( 'esc_url_raw' )->returnArg();

		\YayMatik\Extension\YayMatik::$replaced  = [ Handover::FEATURE ];
		\YayMatik\Extension\YayMatik::$workflows = [
			Handover::FEATURE => [
				[
					'id'     => 4,
					'name'   => 'Expiry reminder',
					'active' => true,
					'url'    => 'https://example.test/wf/4',
				],
			],
		];

		$this->assertSame(
			[
				'replaced'       => true,
				'trigger_active' => false,
				'workflows'      => [
					[
						'name'   => 'Expiry reminder',
						'url'    => 'https://example.test/wf/4',
						'active' => true,
					],
				],
				'upgrade_url'    => 'https://example.test/upgrade/' . Handover::FEATURE,
			],
			Handover::state()
		);

		\YayMatik\Extension\YayMatik::$replaced  = [];
		\YayMatik\Extension\YayMatik::$workflows = [];
		\YayMatik\Extension\YayMatik::$active    = [ 'yayloyalty_points_expiring' ];

		$this->assertTrue( Handover::state()['trigger_active'], 'A workflow that was not handed the email still uses the trigger.' );
	}

	public function test_without_yaymatik_the_row_is_unchanged() {
		$row = [ 'id' => Handover::EMAIL_ID ];

		$this->assertSame( $row, ( new Handover() )->add_email_state( $row, (object) [ 'id' => Handover::EMAIL_ID ] ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_only_the_expiring_email_row_gets_the_state() {
		require_once __DIR__ . '/FakeYayMatik.php';
		Functions\when( 'esc_url_raw' )->returnArg();
		$handover = new Handover();

		$this->assertArrayHasKey( 'handover', $handover->add_email_state( [ 'id' => 'x' ], (object) [ 'id' => Handover::EMAIL_ID ] ) );
		$this->assertSame( [ 'id' => 'x' ], $handover->add_email_state( [ 'id' => 'x' ], (object) [ 'id' => 'yayloyalty_points_earned' ] ) );
	}

	public function test_the_draft_from_the_default_settings() {
		$this->given_settings( [] );
		$draft = $this->draft( [] );

		$this->assertSame(
			[
				[
					'id'   => 'trigger',
					'step' => 'yayloyalty_points_expiring',
				],
				[
					'id'     => 'email',
					'step'   => 'send_email',
					'config' => [
						'to'      => '{{ customer.email }}',
						'subject' => '[{{ site.name }}]: Your points expire soon',
						'heading' => 'Your points expire soon',
						'message' => '<p>Hi {{ customer.first_name | default: "there" }},</p><p><strong>{{ trigger.points }} points</strong> will expire in {{ trigger.days_left }} days. Earn or redeem before then to keep them.</p><p>{{ site.shop_button }}</p>',
					],
				],
			],
			$draft
		);
	}

	public function test_the_draft_maps_the_merchants_text_and_every_placeholder() {
		$this->given_settings( [ 'points_label_plural' => 'Stars' ] );

		$config = $this->draft(
			[
				'subject'            => '{site_title}: {points} {points_label} go {expiry_date}',
				'heading'            => 'Hurry, https://{site_url}/shop',
				'additional_content' => 'Thanks from {site_address}, {store_email}',
			]
		)[1]['config'];

		$this->assertSame( '{{ site.name }}: {{ trigger.points }} Stars go in {{ trigger.days_left }} days', $config['subject'] );
		$this->assertSame( 'Hurry, https://example.test/shop', $config['heading'] );
		$this->assertStringContainsString( '<strong>{{ trigger.points }} Stars</strong>', $config['message'] );
		$this->assertStringEndsWith( '<p>{{ site.shop_button }}</p><p>Thanks from example.test, store@example.test</p>', $config['message'] );
	}

	public function test_batch_mode_has_no_keep_sentence() {
		$this->given_batch_mode_is_available();
		$this->given_settings(
			[
				'expiry' => [
					'enabled' => true,
					'mode'    => 'batch',
				],
			]
		);

		$message = $this->draft( [] )[1]['config']['message'];

		$this->assertStringContainsString( 'will expire, starting in {{ trigger.days_left }} days.', $message );
		$this->assertStringNotContainsString( 'Earn or redeem', $message );
	}

	public function test_no_string_names_the_paid_edition() {
		$this->given_settings( [] );
		$draft = wp_json_encode_stub( $this->draft( [ 'additional_content' => 'x' ] ) );

		$this->assertDoesNotMatchRegularExpression( '/\bpro\b/i', $draft );
	}

	public function test_no_email_gives_no_draft() {
		$this->assertSame(
			[],
			( new Handover(
				static function () {
					return null;
				}
			) )->points_expiring_draft()
		);
	}

	/**
	 * @param array<string, string> $saved The email's saved WooCommerce settings.
	 */
	private function draft( array $saved ): array {
		$email = new class( $saved ) {

			/** @var array<string, string> */
			private $saved;

			public function __construct( array $saved ) {
				$this->saved = $saved;
			}

			public function get_option( $key, $empty_value = null ) {
				$value = $this->saved[ $key ] ?? '';

				return '' === $value && null !== $empty_value ? $empty_value : $value;
			}

			public function get_from_address() {
				return 'store@example.test';
			}

			public function get_default_subject() {
				return '[{site_title}]: Your {points_label} expire soon';
			}

			public function get_default_heading() {
				return 'Your {points_label} expire soon';
			}
		};

		return ( new Handover(
			static function () use ( $email ) {
				return $email;
			}
		) )->points_expiring_draft();
	}
}

/** The draft as one string, to search every value in it. */
function wp_json_encode_stub( array $value ): string {
	return (string) json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
}
