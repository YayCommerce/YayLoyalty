<?php
namespace YayTests\Unit\Integrations\YayMatik;

use Brain\Monkey\Functions;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Integrations\YayMatik\Handover;
use YayLoyalty\Models\LedgerEntry;
use YayTests\Unit\TestCase;

require_once __DIR__ . '/FakeWpUser.php';

/**
 * @group P-14
 * @group P-15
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

		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User(), self::email( Handover::EXPIRING_EMAIL_ID ) ) );
		$this->assertFalse( $handover->is_email_enabled( false, new \WP_User(), self::email( Handover::EXPIRING_EMAIL_ID ) ) );
		$this->assertTrue( $handover->is_email_enabled( true, self::award(), self::email( Handover::EARNED_EMAIL_ID ) ) );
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
		$email    = self::email( Handover::EXPIRING_EMAIL_ID );

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::EXPIRING_FEATURE ];
		$this->assertFalse( $handover->is_email_enabled( true, new \WP_User(), $email ), 'A workflow sends it.' );
		$this->assertTrue( $handover->is_email_enabled( true, null, $email ), 'The merchant’s switch keeps its value.' );
		$this->assertFalse( $handover->is_email_enabled( false, null, $email ), 'Switched off stays off.' );
		$this->assertFalse( $handover->is_email_enabled( false, new \WP_User(), $email ), 'Switched off stays off.' );
		$this->assertTrue( $handover->is_email_enabled( true, self::award(), self::email( Handover::EARNED_EMAIL_ID ) ), 'The other email still sends.' );
		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User(), self::email( 'yayloyalty_points_adjusted' ) ), 'An email no feature covers sends.' );

		\YayMatik\Extension\YayMatik::$replaced = [ 'another_feature' ];
		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User(), $email ) );

		\YayMatik\Extension\YayMatik::$throws = true;
		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User(), $email ), 'A YayMatik error sends.' );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_earned_email_skips_its_send_of_an_award_while_replaced() {
		require_once __DIR__ . '/FakeYayMatik.php';
		$handover = new Handover();
		$email    = self::email( Handover::EARNED_EMAIL_ID );

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::EARNED_FEATURE ];
		$this->assertFalse( $handover->is_email_enabled( true, self::award(), $email ), 'A workflow sends it.' );
		$this->assertTrue( $handover->is_email_enabled( true, null, $email ), 'The merchant’s switch keeps its value.' );
		$this->assertTrue( $handover->is_email_enabled( true, new \WP_User(), self::email( Handover::EXPIRING_EMAIL_ID ) ), 'The other email still sends.' );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_referral_workflow_takes_over_only_the_referral_payouts_email() {
		require_once __DIR__ . '/FakeYayMatik.php';
		$handover = new Handover();
		$email    = self::email( Handover::EARNED_EMAIL_ID );
		$payout   = new LedgerEntry( 8, 3, 1000, 1150, LedgerType::EARN, LedgerSource::REFERRAL, 'referral', 5 );

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::REFERRAL_FEATURE ];
		$this->assertFalse( $handover->is_email_enabled( true, $payout, $email ), 'The referral workflow sends it.' );
		$this->assertTrue( $handover->is_email_enabled( true, self::award(), $email ), 'An order award still gets the email.' );
		$this->assertTrue( $handover->is_email_enabled( true, null, $email ), 'The merchant’s switch keeps its value.' );

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::EARNED_FEATURE ];
		$this->assertTrue( $handover->is_email_enabled( true, $payout, $email ), 'Points earned never starts for a payout, so its workflow can’t send it.' );
		$this->assertFalse( $handover->is_email_enabled( true, self::award(), $email ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_birthday_workflow_takes_over_the_birthday_points_email() {
		require_once __DIR__ . '/FakeYayMatik.php';
		$handover = new Handover();
		$email    = self::email( Handover::BIRTHDAY_EMAIL_ID );
		$gift     = new LedgerEntry( 9, 3, 150, 300, LedgerType::EARN, LedgerSource::BIRTHDAY );

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::BIRTHDAY_FEATURE ];
		$this->assertFalse( $handover->is_email_enabled( true, $gift, $email ), 'The birthday workflow sends it.' );
		$this->assertTrue( $handover->is_email_enabled( true, null, $email ), 'The merchant’s switch keeps its value.' );
		$this->assertTrue( $handover->is_email_enabled( true, self::award(), self::email( Handover::EARNED_EMAIL_ID ) ), 'Points earned still sends.' );

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::EARNED_FEATURE ];
		$this->assertTrue( $handover->is_email_enabled( true, $gift, $email ), 'Points earned never starts for a birthday, so its workflow can’t send it.' );
	}

	public function test_no_referral_workflows_without_yaymatik() {
		$this->assertSame( [ 'x' => 1 ], ( new Handover() )->add_referral_workflows( [ 'x' => 1 ] ) );
		$this->assertSame( [ 'x' => 1 ], ( new Handover() )->add_tier_workflows( [ 'x' => 1 ] ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_tiers_page_gets_whether_a_workflow_celebrates_a_tier() {
		require_once __DIR__ . '/FakeYayMatik.php';
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		$handover = new Handover();

		$this->assertSame(
			[
				'reached_active' => false,
				'template_url'   => 'https://example.test/wp-admin/admin.php?page=yaymatik#/workflows/templates/yayloyalty_tier_coupon',
				'workflows_url'  => 'https://example.test/wp-admin/admin.php?page=yaymatik#/workflows',
			],
			$handover->add_tier_workflows( [] )['yaymatik_tier']
		);

		\YayMatik\Extension\YayMatik::$active = [ 'yayloyalty_tier_reached' ];
		$this->assertTrue( $handover->add_tier_workflows( [] )['yaymatik_tier']['reached_active'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_referral_page_gets_who_sends_its_emails_and_the_templates() {
		require_once __DIR__ . '/FakeYayMatik.php';
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		\YayMatik\Extension\YayMatik::$active = [ 'yayloyalty_referred_friend_signed_up' ];
		$disabled                               = new class() {

			/** @var string */
			public $id = Handover::EARNED_EMAIL_ID;

			public function is_enabled(): bool {
				return false;
			}
		};

		$data = ( new Handover( static fn() => $disabled ) )->add_referral_workflows( [] )['yaymatik_referral'];

		$this->assertFalse( $data['reward']['replaced'] );
		$this->assertFalse( $data['reward_email_enabled'] );
		$this->assertTrue( $data['friend_joined_active'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=yaymatik#/workflows/templates/yayloyalty_referral_reward', $data['reward_template_url'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=yaymatik#/workflows/templates/yayloyalty_referral_friend_joined', $data['friend_joined_template_url'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=yaymatik#/workflows', $data['workflows_url'] );
	}

	public function test_no_state_without_yaymatik() {
		$this->assertNull( Handover::state( Handover::EARNED_FEATURE ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_state_names_the_workflows_that_hold_it() {
		require_once __DIR__ . '/FakeYayMatik.php';
		Functions\when( 'esc_url_raw' )->returnArg();

		\YayMatik\Extension\YayMatik::$replaced  = [ Handover::EXPIRING_FEATURE ];
		\YayMatik\Extension\YayMatik::$workflows = [
			Handover::EXPIRING_FEATURE => [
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
				'upgrade_url'    => 'https://example.test/upgrade/' . Handover::EXPIRING_FEATURE,
			],
			Handover::state( Handover::EXPIRING_FEATURE )
		);

		\YayMatik\Extension\YayMatik::$replaced  = [];
		\YayMatik\Extension\YayMatik::$workflows = [];
		\YayMatik\Extension\YayMatik::$active    = [ 'yayloyalty_points_expiring' ];

		$this->assertTrue( Handover::state( Handover::EXPIRING_FEATURE )['trigger_active'], 'A workflow that was not handed the email still uses the trigger.' );
	}

	public function test_without_yaymatik_the_row_is_unchanged() {
		$row = [ 'id' => Handover::EXPIRING_EMAIL_ID ];

		$this->assertSame( $row, ( new Handover() )->add_email_state( $row, self::email( Handover::EXPIRING_EMAIL_ID ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_only_the_expiring_earned_and_birthday_email_rows_get_the_state() {
		require_once __DIR__ . '/FakeYayMatik.php';
		Functions\when( 'esc_url_raw' )->returnArg();
		$handover = new Handover();

		\YayMatik\Extension\YayMatik::$replaced = [ Handover::EARNED_FEATURE ];

		$this->assertFalse( $handover->add_email_state( [ 'id' => 'x' ], self::email( Handover::EXPIRING_EMAIL_ID ) )['handover']['replaced'] );
		$this->assertTrue( $handover->add_email_state( [ 'id' => 'x' ], self::email( Handover::EARNED_EMAIL_ID ) )['handover']['replaced'] );
		$this->assertFalse( $handover->add_email_state( [ 'id' => 'x' ], self::email( Handover::BIRTHDAY_EMAIL_ID ) )['handover']['replaced'] );
		$this->assertSame( [ 'id' => 'x' ], $handover->add_email_state( [ 'id' => 'x' ], self::email( 'yayloyalty_points_adjusted' ) ) );
	}

	public function test_a_workflow_holding_a_capped_email_stops_at_the_weekly_limit() {
		$this->given_customer_with_sends( 1, 1 );
		$handover = new Handover();
		$send     = self::send( [ Handover::EARNED_FEATURE ] );

		$this->assertSame( 'The customer reached YayLoyalty’s weekly email limit.', $handover->hold_capped_send( '', $send ) );
		$this->assertSame( 'The customer reached YayLoyalty’s weekly email limit.', $handover->hold_capped_send( '', self::send( [ Handover::REFERRAL_FEATURE ] ) ) );
		$this->assertSame( 'The customer reached YayLoyalty’s weekly email limit.', $handover->hold_capped_send( '', self::send( [ Handover::BIRTHDAY_FEATURE ] ) ) );
		$this->assertSame( '', $handover->hold_capped_send( '', self::send( [ Handover::EXPIRING_FEATURE ] ) ), 'The expiry reminder is uncapped.' );
		$this->assertSame( '', $handover->hold_capped_send( '', self::send( [ 'another_plugin_feature' ] ) ), 'Another plugin’s workflow.' );
		$this->assertSame( '', $handover->hold_capped_send( '', [ 'audience' => 'staff' ] + $send ), 'A staff email.' );
		$this->assertSame( 'held', $handover->hold_capped_send( 'held', $send ), 'Another reason stays.' );
	}

	public function test_a_workflow_holding_a_capped_email_sends_below_the_limit() {
		$this->given_customer_with_sends( 3, 1 );

		$this->assertSame( '', ( new Handover() )->hold_capped_send( '', self::send( [ Handover::EARNED_FEATURE ] ) ) );
	}

	public function test_a_workflows_email_counts_toward_the_week_only_for_a_yayloyalty_feature() {
		$this->given_customer_with_sends( 3, 0 );
		$recorded = [];
		Functions\when( 'update_user_meta' )->alias(
			static function ( $user_id, $key, $value ) use ( &$recorded ) {
				$recorded[] = [ $user_id, $key, count( $value ) ];
				return true;
			}
		);
		$handover = new Handover();

		$handover->count_send( self::send( [ Handover::EXPIRING_FEATURE ] ) );
		$handover->count_send( self::send( [ 'another_plugin_feature' ] ) );

		$this->assertSame( [ [ 5, '_yayloyalty_email_sends', 1 ] ], $recorded, 'Uncapped still counts, as YayLoyalty counts its reminder.' );
	}

	public function test_the_limit_follows_the_account_when_the_billing_email_differs() {
		// #5 signs in as ann@example.test and is billed at billing@example.test; #9 is billed at #5's account address.
		$this->given_customer_with_sends(
			3,
			3,
			'billing@example.test',
			[
				'billing@example.test' => 5,
				'ann@example.test'     => 9,
			]
		);
		$recorded = [];
		Functions\when( 'update_user_meta' )->alias(
			static function ( $user_id ) use ( &$recorded ) {
				$recorded[] = $user_id;
				return true;
			}
		);
		$handover = new Handover();
		$to_ann   = self::send( [ Handover::EARNED_FEATURE ] );
		$to_5     = [ 'to' => 'billing@example.test' ] + $to_ann;

		$this->assertSame( 'The customer reached YayLoyalty’s weekly email limit.', $handover->hold_capped_send( '', $to_5 ) );
		$handover->count_send( $to_5 );
		$handover->count_send( $to_ann );
		$handover->count_send( [ 'to' => 'nobody@example.test' ] + $to_ann );
		$this->assertSame( [ 5, 9 ], $recorded );
	}

	public function test_an_account_address_nobody_is_billed_at_still_counts_for_the_account() {
		$this->given_customer_with_sends( 3, 3, 'billing@example.test' );

		$this->assertSame( 'The customer reached YayLoyalty’s weekly email limit.', ( new Handover() )->hold_capped_send( '', self::send( [ Handover::EARNED_FEATURE ] ) ) );
	}

	/**
	 * A customer #5 at ann@example.test with $sent sends this week, under a weekly limit of $cap.
	 *
	 * @param int                $cap
	 * @param int                $sent
	 * @param string             $billing_email #5's own; '' before a first checkout.
	 * @param array<string, int> $billed        Billing address => the user billed at it.
	 */
	private function given_customer_with_sends( int $cap, int $sent, string $billing_email = '', array $billed = [] ): void {
		defined( 'WEEK_IN_SECONDS' ) || define( 'WEEK_IN_SECONDS', 604800 );
		$this->given_settings( [ 'emails' => [ 'throttle_per_week' => $cap ] ] );
		$user = new class() extends \WP_User {

			/** @var int */
			public $ID = 5;
		};
		Functions\when( 'get_user_by' )->alias(
			static function ( $field, $value ) use ( $user ) {
				return 'email' === $field && 'ann@example.test' === $value ? $user : false;
			}
		);
		Functions\when( 'get_users' )->alias(
			static function ( $args ) use ( $billed ) {
				return isset( $billed[ $args['meta_value'] ] ) ? [ (string) $billed[ $args['meta_value'] ] ] : [];
			}
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( $user_id, $key ) use ( $sent, $billing_email ) {
				return 'billing_email' === $key ? $billing_email : array_fill( 0, $sent, time() - 60 );
			}
		);
	}

	/**
	 * What YayMatik passes for a customer email of a workflow holding $features.
	 *
	 * @param string[] $features
	 */
	private static function send( array $features ): array {
		return [
			'to'          => 'ann@example.test',
			'audience'    => 'customer',
			'workflow_id' => 7,
			'features'    => $features,
			'mark'        => '7.1',
		];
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
		$this->assertSame(
			[],
			( new Handover(
				static function () {
					return null;
				}
			) )->points_earned_draft()
		);
	}

	public function test_the_earned_draft_from_the_default_settings() {
		$this->given_settings( [] );

		$this->assertSame(
			[
				[
					'id'   => 'trigger',
					'step' => 'yayloyalty_points_earned',
				],
				[
					'id'     => 'email',
					'step'   => 'send_email',
					'config' => [
						'to'      => '{{ customer.email }}',
						'subject' => '[{{ site.name }}]: You earned {{ trigger.points }} points',
						'heading' => 'You earned points',
						'message' => '<p>Hi {{ customer.first_name | default: "there" }},</p><p>You earned <strong>{{ trigger.points }} points</strong>. Your balance is now <strong>{{ customer.yayloyalty_points }} points</strong>.</p><p>{{ site.shop_button }}</p>',
					],
				],
			],
			$this->earned_draft( [] )
		);
	}

	public function test_the_birthday_draft_from_the_default_settings() {
		$this->given_settings( [] );

		$this->assertSame(
			[
				[
					'id'   => 'trigger',
					'step' => 'yayloyalty_birthday_points',
				],
				[
					'id'     => 'email',
					'step'   => 'send_email',
					'config' => [
						'to'      => '{{ customer.email }}',
						'subject' => '[{{ site.name }}]: Happy birthday! Here are your points',
						'heading' => 'Happy birthday!',
						'message' => '<p>Hi {{ customer.first_name | default: "there" }},</p><p>To celebrate your birthday, we added <strong>{{ trigger.points }} points</strong> to your account.</p><p>Your balance is now <strong>{{ customer.yayloyalty_points }} points</strong>.</p><p>{{ site.shop_button }}</p>',
					],
				],
			],
			$this->birthday_draft( [] )
		);
	}

	public function test_the_birthday_draft_maps_the_merchants_text() {
		$this->given_settings( [ 'points_label_plural' => 'Stars' ] );

		$config = $this->birthday_draft(
			[
				'subject'            => '{points} {points_label} for you',
				'additional_content' => 'Love, {site_title}',
			]
		)[1]['config'];

		$this->assertSame( '{{ trigger.points }} Stars for you', $config['subject'] );
		$this->assertStringContainsString( '<strong>{{ trigger.points }} Stars</strong>', $config['message'] );
		$this->assertStringEndsWith( '<p>Love, {{ site.name }}</p>', $config['message'] );
	}

	public function test_no_birthday_email_gives_no_birthday_draft() {
		$this->assertSame( [], ( new Handover( static fn() => null ) )->points_birthday_draft(), 'Lite has no Birthday points email.' );
	}

	public function test_the_earned_draft_maps_the_balance_and_the_merchants_text() {
		$this->given_settings( [ 'points_label_plural' => 'Stars' ] );

		$config = $this->earned_draft(
			[
				'subject'            => '{points} {points_label}, {balance} in all',
				'additional_content' => 'Thanks from {site_title}',
			]
		)[1]['config'];

		$this->assertSame( '{{ trigger.points }} Stars, {{ customer.yayloyalty_points }} in all', $config['subject'] );
		$this->assertStringContainsString( '<strong>{{ trigger.points }} Stars</strong>', $config['message'] );
		$this->assertStringEndsWith( '<p>{{ site.shop_button }}</p><p>Thanks from {{ site.name }}</p>', $config['message'] );
	}

	private static function email( string $id ): object {
		return (object) [ 'id' => $id ];
	}

	private static function award(): LedgerEntry {
		return new LedgerEntry( 7, 3, 50, 150, LedgerType::EARN, LedgerSource::ORDER );
	}

	/**
	 * @param array<string, string> $saved The email's saved WooCommerce settings.
	 */
	private function draft( array $saved ): array {
		return ( new Handover( $this->find_email( $saved, '[{site_title}]: Your {points_label} expire soon', 'Your {points_label} expire soon' ) ) )->points_expiring_draft();
	}

	/**
	 * @param array<string, string> $saved The email's saved WooCommerce settings.
	 */
	private function birthday_draft( array $saved ): array {
		return ( new Handover( $this->find_email( $saved, '[{site_title}]: Happy birthday! Here are your points', 'Happy birthday!' ) ) )->points_birthday_draft();
	}

	/**
	 * @param array<string, string> $saved The email's saved WooCommerce settings.
	 */
	private function earned_draft( array $saved ): array {
		return ( new Handover( $this->find_email( $saved, '[{site_title}]: You earned {points} {points_label}', 'You earned {points_label}' ) ) )->points_earned_draft();
	}

	/**
	 * @param array<string, string> $saved The email's saved WooCommerce settings.
	 */
	private function find_email( array $saved, string $subject, string $heading ): callable {
		$email = new class( $saved, $subject, $heading ) {

			/** @var array<string, string> */
			private $saved;

			/** @var string */
			private $subject;

			/** @var string */
			private $heading;

			public function __construct( array $saved, string $subject, string $heading ) {
				$this->saved   = $saved;
				$this->subject = $subject;
				$this->heading = $heading;
			}

			public function get_option( $key, $empty_value = null ) {
				$value = $this->saved[ $key ] ?? '';

				return '' === $value && null !== $empty_value ? $empty_value : $value;
			}

			public function get_from_address() {
				return 'store@example.test';
			}

			public function get_default_subject() {
				return $this->subject;
			}

			public function get_default_heading() {
				return $this->heading;
			}
		};

		return static function () use ( $email ) {
			return $email;
		};
	}
}

/** The draft as one string, to search every value in it. */
function wp_json_encode_stub( array $value ): string {
	return (string) json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
}
