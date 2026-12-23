<?php
namespace YayTests\Integration\Engine\Expiry;

use WP_UnitTestCase;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Emails\PointsExpiringSoonEmail;
use YayLoyalty\Engine\Expiry\ExpiryPolicy;
use YayLoyalty\Engine\Expiry\ExpiryReminders;
use YayLoyalty\Engine\Expiry\ExpiryRunner;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Repositories\LotRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\Dates;

/**
 * With the Points expiring soon email off, a due reminder is claimed and relayed only when the filter says so.
 *
 * @group P-13
 */
final class ExpiryClaimFilterTest extends WP_UnitTestCase {

	/** @var int */
	private $user_id;

	/** @var array[] The arguments of each relayed reminder. */
	private $relayed = [];

	/** @var bool Whether this test added the email to the mailer. */
	private $added_email = false;

	public function set_up() {
		parent::set_up();

		// First: the mailer loads WC_Email, which PointsExpiringSoonEmail extends. It is built once per process.
		$mailer = WC()->mailer();

		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );

		SettingsHelper::update_settings(
			[
				'expiry' => [
					'enabled'         => true,
					'mode'            => 'inactivity',
					'inactivity_days' => 365,
					'reminder_days'   => 30,
				],
			]
		);
		update_option( ExpiryRunner::OPTION_APPLIED, ExpiryPolicy::current()->signature() );

		( new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() ) )->adjust( $this->user_id, 150, 'test', 1 );
		( new CustomerRepository() )->set_expires_at( $this->user_id, Dates::offset( 7 * DAY_IN_SECONDS ) );

		add_filter( 'woocommerce_email_enabled_' . PointsExpiringSoonEmail::ID, '__return_false' );

		// The mailer lacks this email when it was built while expiry was off.
		if ( ! isset( $mailer->emails[ PointsExpiringSoonEmail::ID ] ) ) {
			$mailer->emails[ PointsExpiringSoonEmail::ID ] = new PointsExpiringSoonEmail();
			$this->added_email                             = true;
		}

		add_action(
			Emails::POINTS_EXPIRING_SOON_ACTION,
			function ( ...$args ): void {
				$this->relayed[] = $args;
			},
			10,
			4
		);
		reset_phpmailer_instance();
	}

	public function tear_down() {
		if ( $this->added_email ) {
			unset( WC()->mailer()->emails[ PointsExpiringSoonEmail::ID ] );
		}

		parent::tear_down();
	}

	public function test_nothing_is_claimed_without_the_filter() {
		$this->run_reminders();

		$this->assertSame( [], $this->relayed );
		$this->assertNull( $this->reminder_sent_at() );
	}

	public function test_the_filter_claims_and_relays_once_and_the_email_stays_unsent() {
		add_filter( ExpiryReminders::CLAIM_FILTER, '__return_true' );

		$this->run_reminders();
		$this->run_reminders();

		$this->assertCount( 1, $this->relayed );
		$this->assertSame( [ $this->user_id, 150 ], array_slice( $this->relayed[0], 0, 2 ) );
		$this->assertNotNull( $this->reminder_sent_at() );

		WC()->mailer()->emails[ PointsExpiringSoonEmail::ID ]->trigger( ...$this->relayed[0] );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent() );
	}

	private function run_reminders(): void {
		( new ExpiryReminders( new CustomerRepository(), new LotRepository() ) )->run( ExpiryPolicy::current(), Dates::now() );
	}

	private function reminder_sent_at(): ?string {
		return ( new CustomerRepository() )->find_by_user_id( $this->user_id )->to_row()['reminder_sent_at'];
	}
}
