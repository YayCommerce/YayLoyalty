<?php
namespace YayTests\Integration\Engine\Storefront;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Storefront\AccountMyPoints;
use YayLoyalty\Engine\Storefront\LauncherPayload;
use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Engine\Storefront\Placements;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\Table;

/**
 * The points card, "Ways to earn" and "Ways to redeem" follow their options, as shortcode and block.
 *
 * @group P-19
 */
final class PlacementsTest extends WP_UnitTestCase {

	private const PARTS = [
		'yayloyalty_balance'        => [
			'show_title'   => 'yayloyalty-account__heading',
			'show_pending' => 'yayloyalty-account__pending',
			'show_worth'   => 'yayloyalty-account__caption',
			'show_button'  => 'yayloyalty-account__button',
			'show_expiry'  => 'yayloyalty-account__notice',
			'show_image'   => 'yayloyalty-account__art',
		],
		'yayloyalty_ways_to_earn'   => [
			'show_title' => 'yayloyalty-account__title',
			'show_limit' => 'yayloyalty-account__hint',
		],
		'yayloyalty_ways_to_redeem' => [
			'show_title'    => 'yayloyalty-account__title',
			'show_discount' => 'P19 discount',
			'show_rewards'  => 'P19 offer',
		],
	];

	private const BLOCKS = [
		'yayloyalty_balance'        => PlacementOptions::POINTS_BALANCE,
		'yayloyalty_ways_to_earn'   => PlacementOptions::WAYS_TO_EARN,
		'yayloyalty_ways_to_redeem' => PlacementOptions::WAYS_TO_REDEEM,
	];

	/** @var int */
	private $user_id;

	/** @var int|null */
	private $left_today = 50;

	public function set_up() {
		global $wpdb;
		parent::set_up();
		// Created by an admin, so the built-in signup campaign (self-registration only) awards nothing.
		wp_set_current_user( 1 );
		$this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		( new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() ) )->adjust( $this->user_id, 1000, 'test', 1 );
		wp_set_current_user( $this->user_id );

		$soon = gmdate( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS );
		$wpdb->update( Table::name( 'customers' ), [ 'pending_points' => 180, 'expires_at' => $soon ], [ 'user_id' => $this->user_id ] );
		$wpdb->update( Table::name( 'rewards' ), [ 'name' => 'P19 discount' ], [ 'type' => RewardType::FLEXIBLE_DISCOUNT ] );

		add_filter( EarningService::POINTS_LEFT_TODAY_FILTER, [ $this, 'left_today' ], 999 );
		add_filter( LauncherPayload::REDEEM_OFFERS_FILTER, [ $this, 'offers' ], 999 );
	}

	public function left_today(): ?int {
		return $this->left_today;
	}

	public function offers(): array {
		return [
			[
				'name' => 'P19 offer',
				'cost' => 100,
				'text' => 'A reward',
			],
		];
	}

	/**
	 * @dataProvider parts
	 */
	public function test_a_part_switched_off_goes_alone( string $tag, string $option ) {
		$html = do_shortcode( "[{$tag} {$option}=\"no\"]" );

		foreach ( self::PARTS[ $tag ] as $name => $marker ) {
			$this->assertSame( $name !== $option, false !== strpos( $html, $marker ), "{$tag} {$name}" );
		}

		$block = render_block(
			[
				'blockName'    => 'yayloyalty/' . self::BLOCKS[ $tag ],
				'attrs'        => [ $option => false ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);
		$this->assertStringContainsString( $html, $block );
	}

	public function parts(): array {
		$cases = [];

		foreach ( self::PARTS as $tag => $parts ) {
			foreach ( array_keys( $parts ) as $option ) {
				$cases[ "{$tag} {$option}" ] = [ $tag, $option ];
			}
		}

		return $cases;
	}

	public function test_a_title_replaces_the_heading_and_prints_as_text() {
		foreach ( [ 'balance', 'ways_to_earn', 'ways_to_redeem' ] as $method ) {
			$html = Placements::$method( [ 'title' => 'Say "hi" [now] <b>x</b>' ] );

			$this->assertSame( 1, preg_match( '#<h[23][^>]*>Say &quot;hi&quot; \[now\] x</h[23]>#', $html ), $method . ': ' . $html );
		}

		$this->assertStringNotContainsString( 'Your ', Placements::balance( [ 'title' => 'Wallet' ] ) );
		$this->assertStringNotContainsString( 'Ways to earn', Placements::ways_to_earn( [ 'title' => 'Wallet' ] ) );
		$this->assertStringNotContainsString( 'Ways to redeem', Placements::ways_to_redeem( [ 'title' => 'Wallet' ] ) );
	}

	public function test_default_options_print_what_no_options_print() {
		foreach ( self::PARTS as $tag => $parts ) {
			$plain = do_shortcode( "[{$tag}]" );
			$atts  = implode(
				' ',
				array_map(
					static function ( string $name ): string {
						return $name . '="yes"';
					},
					array_keys( $parts )
				)
			);

			$this->assertNotSame( '', $plain );
			$this->assertSame( $plain, do_shortcode( "[{$tag} title=\"\" {$atts}]" ), $tag );
			$this->assertSame( $plain, do_shortcode( "[{$tag} titel=\"zzz\"]" ), $tag );
		}
	}

	public function test_my_points_shows_every_part() {
		ob_start();
		AccountMyPoints::render();
		$html = (string) ob_get_clean();

		foreach ( self::PARTS['yayloyalty_balance'] + self::PARTS['yayloyalty_ways_to_earn'] as $marker ) {
			$this->assertStringContainsString( $marker, $html );
		}
	}

	public function test_the_limit_line_stays_when_it_is_the_whole_list() {
		$this->left_today = 0;

		$this->assertStringContainsString( 'yayloyalty-account__hint', Placements::ways_to_earn( [ 'show_limit' => 'no' ] ) );
	}

	public function test_ways_to_redeem_with_both_parts_off_prints_nothing() {
		$this->assertSame( '', Placements::ways_to_redeem( [ 'show_discount' => 'no', 'show_rewards' => 'no' ] ) );
	}

	public function test_with_no_reward_live_the_no_ways_card_shows_whatever_the_options() {
		global $wpdb;
		$wpdb->query( 'UPDATE ' . Table::name( 'rewards' ) . " SET status = '" . Status::PAUSED . "'" );
		remove_filter( LauncherPayload::REDEEM_OFFERS_FILTER, [ $this, 'offers' ], 999 );

		foreach ( [ [], [ 'show_title' => 'no', 'title' => 'x', 'show_discount' => 'no', 'show_rewards' => 'no' ] ] as $options ) {
			$this->assertStringContainsString( 'No ways to redeem yet', Placements::ways_to_redeem( $options ) );
		}
	}

	public function test_without_pro_a_stored_pro_option_is_ignored() {
		remove_all_filters( PlacementOptions::OPTIONS_FILTER );

		$html = Placements::ways_to_redeem( [ 'show_discount' => 'no', 'show_rewards' => 'no' ] );

		$this->assertStringContainsString( 'P19 discount', $html );
		$this->assertStringContainsString( 'P19 offer', $html );
	}

	public function test_a_guest_sees_the_sign_in_link_with_the_title_options_applied() {
		wp_set_current_user( 0 );

		$html = Placements::balance( [ 'title' => 'Wallet', 'show_button' => 'no' ] );
		$this->assertStringContainsString( 'yayloyalty-account__signin', $html );
		$this->assertStringContainsString( '>Wallet</h2>', $html );
		$this->assertStringNotContainsString( 'yayloyalty-account__heading', Placements::balance( [ 'show_title' => 'no' ] ) );
	}

	public function test_a_paused_program_or_no_key_prints_nothing() {
		delete_option( 'yayloyalty_license_key' );
		$this->assert_nothing();

		update_option( 'yayloyalty_license_key', 'tests-placeholder' );
		$this->assertNotSame( '', Placements::balance() );

		SettingsHelper::update_settings( [ 'enabled' => false ] );
		$this->assert_nothing();
	}

	private function assert_nothing(): void {
		foreach ( array_keys( self::PARTS ) as $tag ) {
			$this->assertSame( '', do_shortcode( "[{$tag} title=\"Wallet\"]" ), $tag );
		}
	}
}
