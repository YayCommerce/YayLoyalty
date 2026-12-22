<?php
namespace YayTests\Integration\Engine\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Engine\Storefront\AccountMyPoints;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Utils\Table;

/**
 * Design › Visibility's My Points switches: the tab's menu item and address, and each of its sections.
 *
 * @group P-18
 */
final class AccountMyPointsSwitchesTest extends WP_UnitTestCase {

	private const MARKERS = [
		'tier'    => 'id="' . AccountMyPoints::TIER_ANCHOR . '"',
		'earn'    => 'yayloyalty-account__earn',
		'redeem'  => 'yayloyalty-account__redeem',
		'claim'   => 'yayloyalty-account__claim',
		'history' => 'id="' . AccountMyPoints::HISTORY_ANCHOR . '"',
	];

	public function set_up() {
		parent::set_up();
		delete_option( DesignHelper::OPTION_DESIGN );
		wp_set_current_user( 1 );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'customer' ] ) );
		add_filter( AccountMyPoints::MEMBER_TIER_FILTER, [ $this, 'tier' ], 999 );

		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'woocommerce_myaccount_page_id', self::factory()->post->create( [ 'post_type' => 'page', 'post_name' => 'my-account', 'post_content' => '[woocommerce_my_account]' ] ) );
		WC()->query->init_query_vars();
		WC()->query->add_endpoints();
		flush_rewrite_rules( false );
	}

	public function test_every_section_shows_by_default() {
		$html = $this->render();

		foreach ( self::MARKERS as $section => $marker ) {
			$this->assertStringContainsString( $marker, $html, $section );
		}
	}

	/**
	 * @dataProvider sections
	 */
	public function test_a_section_switched_off_is_absent_and_the_rest_stay( string $section ) {
		DesignHelper::update_design( [ 'visibility' => [ 'show_section_' . $section => false ] ] );
		$html = $this->render();

		foreach ( self::MARKERS as $name => $marker ) {
			$this->assertSame( $name !== $section, false !== strpos( $html, $marker ), $name );
		}
	}

	public function sections(): array {
		return [
			'tier'    => [ 'tier' ],
			'earn'    => [ 'earn' ],
			'redeem'  => [ 'redeem' ],
			'claim'   => [ 'claim' ],
			'history' => [ 'history' ],
		];
	}

	public function test_all_five_off_leaves_the_points_card_alone() {
		DesignHelper::update_design(
			[
				'visibility' => array_fill_keys( array_map( static fn ( $section ) => 'show_section_' . $section, array_keys( self::MARKERS ) ), false ),
			]
		);
		$html = $this->render();

		$this->assertStringContainsString( 'yayloyalty-account', $html );
		$this->assertStringNotContainsString( 'yayloyalty-account__section', $html );
		$this->assertStringNotContainsString( 'yayloyalty-account__state', $html );
	}

	/**
	 * @dataProvider no_ways
	 */
	public function test_the_no_ways_card_stands_in_only_for_shown_lists( array $visibility, bool $earn_empty, bool $redeem_empty, ?string $title ) {
		DesignHelper::update_design( [ 'visibility' => $visibility ] );
		if ( $earn_empty ) {
			add_filter( 'yayloyalty_launcher_earn_rows', '__return_empty_array', 999 );
		}
		if ( $redeem_empty ) {
			global $wpdb;
			$wpdb->query( 'DELETE FROM `' . esc_sql( Table::name( 'rewards' ) ) . '`' ); // phpcs:ignore WordPress.DB
		}
		$html = $this->render();

		if ( null === $title ) {
			$this->assertStringNotContainsString( 'yayloyalty-account__state', $html );
		} else {
			$this->assertStringContainsString( $title, $html );
		}
	}

	public function no_ways(): array {
		return [
			'earn off, redeem empty'          => [ [ 'show_section_earn' => false ], false, true, 'No ways to redeem yet' ],
			'earn off, redeem listed'         => [ [ 'show_section_earn' => false ], false, false, null ],
			'earn empty, redeem off'          => [ [ 'show_section_redeem' => false ], true, false, 'No ways to earn yet' ],
			'both on and empty'               => [ [], true, true, 'No ways to earn or redeem yet' ],
			'both on, earn empty'             => [ [], true, false, null ],
			'both off, both empty'            => [ [ 'show_section_earn' => false, 'show_section_redeem' => false ], true, true, null ],
		];
	}

	public function test_the_tab_off_drops_the_menu_item() {
		$items = [
			'dashboard'       => 'Dashboard',
			'customer-logout' => 'Log out',
		];

		$this->assertArrayHasKey( AccountMyPoints::ENDPOINT, AccountMyPoints::add_menu_item( $items ) );

		DesignHelper::update_design( [ 'visibility' => [ 'show_my_points' => false ] ] );

		$this->assertSame( $items, AccountMyPoints::add_menu_item( $items ) );
	}

	/**
	 * @dataProvider addresses
	 */
	public function test_the_tab_off_redirects_its_addresses_to_the_dashboard( string $path, bool $is_guest ) {
		if ( $is_guest ) {
			wp_set_current_user( 0 );
		}
		DesignHelper::update_design( [ 'visibility' => [ 'show_my_points' => false ] ] );

		$this->assertSame( wc_get_page_permalink( 'myaccount' ), $this->redirect_for( $path ) );
	}

	public function addresses(): array {
		return [
			'the tab'          => [ '', false ],
			'a history page'   => [ '2/', false ],
			'a history filter' => [ '?points_type=earn', false ],
			'the history CSV'  => [ '?yayloyalty_export=csv', false ],
			'a guest'          => [ '', true ],
		];
	}

	public function test_the_tab_off_redirects_a_claim_before_it_is_processed() {
		DesignHelper::update_design( [ 'visibility' => [ 'show_my_points' => false ] ] );
		wc_load_cart();
		wc_clear_notices();
		$_POST[ AccountClaimOrder::FIELD ] = '123';

		// The claim answers with a notice and the tab's own URL, so the dashboard and no notice mean it never ran.
		$this->assertSame( wc_get_page_permalink( 'myaccount' ), $this->redirect_for( '' ) );
		$this->assertSame( 0, wc_notice_count() );

		unset( $_POST[ AccountClaimOrder::FIELD ] );
	}

	public function test_the_tab_on_does_not_redirect() {
		$this->assertNull( $this->redirect_for( '' ) );
	}

	/** A member's tier, as Pro answers it with tiers on. */
	public function tier(): array {
		return [
			'name'          => 'Silver',
			'color'         => '#c0c0c0',
			'multiplier'    => '1.50',
			'achieved_at'   => '2026-01-01 00:00:00',
			'next'          => null,
			'progress'      => 100,
			'needed'        => 0,
			'window_months' => null,
			'period'        => null,
			'held_until'    => null,
			'tiers'         => [
				[
					'name'        => 'Silver',
					'color'       => '#c0c0c0',
					'threshold'   => 0,
					'multiplier'  => '1.50',
					'entry_bonus' => 0,
					'is_current'  => true,
				],
			],
		];
	}

	private function render(): string {
		ob_start();
		AccountMyPoints::render();

		return (string) ob_get_clean();
	}

	/** Where the request for the tab's $path is redirected on `template_redirect`, or null when it is not. */
	private function redirect_for( string $path ): ?string {
		$this->go_to( wc_get_endpoint_url( AccountMyPoints::ENDPOINT, '', wc_get_page_permalink( 'myaccount' ) ) . $path );
		$location = null;
		$level    = ob_get_level();
		$stop     = static function ( $to ) use ( &$location ) {
			$location = $to;
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			do_action( 'template_redirect' );
		} catch ( \RuntimeException $e ) {
			unset( $e );
		} finally {
			remove_filter( 'wp_redirect', $stop );

			// WooCommerce buffers the checkout page, which every page is once a Store API payment test has run.
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}

		return $location;
	}
}
