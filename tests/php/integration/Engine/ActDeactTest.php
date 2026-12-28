<?php
namespace YayTests\Integration\Engine;

use ActionScheduler_LoggerSchema;
use ActionScheduler_StoreSchema;
use RuntimeException;
use WP_UnitTestCase;
use YayLoyalty\Engine\ActDeact;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Expiry\ExpiryRunner;

/**
 * A deactivation stops the jobs and holds the emails of one site, or of every site of the network. The network
 * tests run only with WP_MULTISITE=1.
 *
 * @group P-55
 */
final class ActDeactTest extends WP_UnitTestCase {

	/** @var int[] */
	private $sites = [];

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$this->clear();
	}

	public function tear_down() {
		remove_all_filters( 'pre_update_option_' . EmailQueue::OPTION );
		$this->clear();
		$this->delete_sites();
		parent::tear_down();
	}

	public function test_a_network_deactivation_stops_every_site() {
		$this->skipWithoutMultisite();
		$other = $this->site();
		$bare  = $this->site( [], false );
		$sites = [ get_current_blog_id(), $other ];
		array_map( [ $this, 'given_a_job_and_an_email' ], $sites );
		$errors = $this->database_errors();

		$this->deactivate_network();

		$this->assertSame( [ 0, 1 ], $this->jobs_and_held( $sites[0] ) );
		$this->assertSame( [ 0, 1 ], $this->jobs_and_held( $other ) );
		$this->assertFalse( get_blog_option( $bare, EmailQueue::OPTION ) );
		$this->assertSame( $errors, $this->database_errors() );
	}

	public function test_deactivating_one_site_leaves_the_others() {
		$this->skipWithoutMultisite();
		$other = $this->site();
		$this->given_a_job_and_an_email( get_current_blog_id() );
		$this->given_a_job_and_an_email( $other );

		ActDeact::deactivate( false );

		$this->assertSame( [ 0, 1 ], $this->jobs_and_held( get_current_blog_id() ) );
		$this->assertSame( [ 2, 0 ], $this->jobs_and_held( $other ) );
	}

	public function test_a_failing_site_does_not_stop_the_next_one() {
		$this->skipWithoutMultisite();
		$failing = $this->site();
		$next    = $this->site();
		$this->given_a_job_and_an_email( $failing );
		$this->given_a_job_and_an_email( $next );
		$here = get_current_blog_id();
		add_filter(
			'pre_update_option_' . EmailQueue::OPTION,
			static function ( $value ) use ( $failing ) {
				if ( get_current_blog_id() === $failing ) {
					throw new RuntimeException( 'no' );
				}

				return $value;
			}
		);

		$this->deactivate_network();

		$this->assertSame( [ 0, 1 ], $this->jobs_and_held( $next ) );
		$this->assertSame( $here, get_current_blog_id() );
	}

	public function test_a_site_of_another_network_keeps_its_jobs() {
		$this->skipWithoutMultisite();
		$network = self::factory()->network->create(
			[
				'domain' => 'jobs-elsewhere.test',
				'path'   => '/',
			]
		);
		$foreign = $this->site(
			[
				'domain'     => 'jobs-elsewhere.test',
				'path'       => '/',
				'network_id' => $network,
			]
		);
		$this->given_a_job_and_an_email( $foreign );

		$this->deactivate_network();

		$this->assertSame( [ 2, 0 ], $this->jobs_and_held( $foreign ) );
	}

	public function test_a_site_that_activated_the_plugin_itself_keeps_running() {
		$this->skipWithoutMultisite();
		$own = $this->site();
		update_blog_option( $own, 'active_plugins', [ YAYLOYALTY_BASE_NAME ] );
		$this->given_a_job_and_an_email( $own );

		$this->deactivate_network();

		$this->assertSame( [ 2, 0 ], $this->jobs_and_held( $own ) );
	}

	/** Until then, a request on a cleaned site would schedule its jobs again. */
	public function test_nothing_stops_before_wordpress_saved_the_deactivation() {
		$this->skipWithoutMultisite();
		$site = $this->site();
		$this->given_a_job_and_an_email( $site );
		$before = null;
		add_action(
			'deactivated_plugin',
			function () use ( $site, &$before ) {
				$before = $this->jobs_and_held( $site );
			}
		);

		$this->deactivate_network();

		$this->assertSame( [ 2, 0 ], $before );
		$this->assertSame( [ 0, 1 ], $this->jobs_and_held( $site ) );
	}

	private function deactivate_network(): void {
		update_site_option( 'active_sitewide_plugins', [ YAYLOYALTY_BASE_NAME => time() ] );
		deactivate_plugins( YAYLOYALTY_BASE_NAME, false, true );
		$this->assertFalse( is_plugin_active_for_network( YAYLOYALTY_BASE_NAME ) );
	}

	/** Real tables, not the suite's temporary ones, which SHOW TABLES doesn't list. */
	private function site( array $args = [], bool $with_job_tables = true ): int {
		remove_filter( 'query', [ $this, '_create_temporary_tables' ] );
		remove_filter( 'query', [ $this, '_drop_temporary_tables' ] );

		$site          = self::factory()->blog->create( $args );
		$this->sites[] = $site;

		if ( $with_job_tables ) {
			switch_to_blog( $site );
			( new ActionScheduler_StoreSchema() )->register_tables( true );
			( new ActionScheduler_LoggerSchema() )->register_tables( true );
			restore_current_blog();
		}

		return $site;
	}

	private function given_a_job_and_an_email( int $site ): void {
		$this->on(
			$site,
			static function () {
				ExpiryRunner::keep_daily( ExpiryRunner::RUN_ACTION );
				EmailQueue::queue( Emails::POINTS_ADJUSTED_ACTION, 7 );
			}
		);
	}

	/** @return int[] The site's pending jobs, then its held emails. */
	private function jobs_and_held( int $site ): array {
		return $this->on(
			$site,
			static function () {
				$jobs = as_get_scheduled_actions(
					[
						'group'    => ExpiryRunner::GROUP,
						'status'   => \ActionScheduler_Store::STATUS_PENDING,
						'per_page' => -1,
					],
					'ids'
				);

				return [ count( $jobs ), count( (array) get_option( EmailQueue::OPTION, [] ) ) ];
			}
		);
	}

	private function on( int $site, callable $step ) {
		if ( get_current_blog_id() === $site ) {
			return $step();
		}

		switch_to_blog( $site );

		try {
			return $step();
		} finally {
			restore_current_blog();
		}
	}

	/** Committed: dropping the tables ends the test's transaction, and its rollback would bring the site rows back. */
	private function delete_sites(): void {
		if ( [] !== $this->sites ) {
			array_map( 'wp_delete_site', $this->sites );
			self::commit_transaction();
		}
	}

	private function clear(): void {
		delete_option( EmailQueue::OPTION );
		ExpiryRunner::unschedule_group();
	}

	private function database_errors(): int {
		return count( (array) ( $GLOBALS['EZSQL_ERROR'] ?? [] ) );
	}
}
