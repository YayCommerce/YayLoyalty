<?php
namespace YayTests\Integration\Engine\Storefront;

use YayLoyalty\Engine\Storefront\RedeemCard;
use YayTests\Integration\Engine\Redemption\FreeRewardTestCase;

require_once dirname( __DIR__ ) . '/Redemption/FreeRewardTestCase.php';

/**
 * Placed redeem cards refresh without touching what the shopper applied, and an apply answers in the acting card's shape.
 *
 * @group P-19
 */
final class RedeemCardRefreshTest extends FreeRewardTestCase {

	private const REFRESH = 'yayloyalty_redeem_cards';
	private const APPLY   = 'yayloyalty_redeem';

	/** @var int */
	private $reward_id;

	public function set_up() {
		parent::set_up();
		WC()->cart->add_to_cart( $this->product( 20 )->get_id(), 1 );
		$this->reward_id = (int) $this->reward( 'free_product', [ 'product_id' => $this->product( 5 )->get_id(), 'qty' => 1 ] )->get_id();
	}

	/** The `wc-ajax` endpoint's decoded answer; -1 for a refused nonce. */
	private function call( string $endpoint, array $post, ?string $nonce = null ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function ( $message ) {
					throw new \WPAjaxDieStopException( (string) $message );
				};
			}
		);

		$_POST                = wp_slash( $post );
		$_REQUEST['security'] = $nonce ?? wp_create_nonce( 'yayloyalty-redeem' );
		$message              = '';
		ob_start();

		try {
			do_action( 'wc_ajax_' . $endpoint );
		} catch ( \WPAjaxDieStopException $e ) {
			$message = $e->getMessage();
		} finally {
			$body  = (string) ob_get_clean();
			$_POST = [];
			unset( $_REQUEST['security'] );
		}

		return json_decode( '' === $body ? $message : $body, true );
	}

	/** @return array{options: string, version: string} What a page prints on a placed card's wrapper. */
	private function placed( string $atts = '' ): array {
		preg_match( '/data-options="([^"]*)" data-version="([^"]*)"/', do_shortcode( '[yayloyalty_redeem ' . $atts . ']' ), $match );

		return [
			'options' => html_entity_decode( $match[1] ),
			'version' => $match[2],
		];
	}

	private function refresh( array $cards ): array {
		return $this->call( self::REFRESH, [ 'cards' => $cards ] )['data']['cards'];
	}

	public function test_a_refresh_answers_each_card_and_leaves_what_is_applied() {
		$this->intent->set( 100 );
		$this->pick( [ $this->reward_id ] );
		$this->intent->add_dropped( 'Old reward' );

		// The card keeps this per request, and every test shares one.
		$dropped = new \ReflectionProperty( RedeemCard::class, 'dropped' );
		$dropped->setAccessible( true );
		$dropped->setValue( $GLOBALS['shortcode_tags'][ RedeemCard::SHORTCODE ][0], null );
		$coupons = WC()->cart->get_applied_coupons();

		$wallet = wp_json_encode( [ 'title' => 'Say "hi"', 'show_title' => true, 'show_balance' => false ] );
		$cards  = $this->refresh( [ $wallet, '{"title":"","show_title":false,"show_balance":true}' ] );

		$this->assertSame( 100, $this->intent->get() );
		$this->assertSame( [ $this->reward_id ], $this->intent->rewards() );
		$this->assertSame( [ 'Old reward' ], $this->intent->dropped() );
		$this->assertCount( 2, $coupons );
		$this->assertSame( $coupons, WC()->cart->get_applied_coupons() );

		$this->assertCount( 2, $cards );
		$this->assertStringContainsString( '>Say &quot;hi&quot;</span>', $cards[0]['html'] );
		$this->assertStringNotContainsString( 'yayloyalty-redeem__pill', $cards[0]['html'] );
		$this->assertStringNotContainsString( 'yayloyalty-redeem__title', $cards[1]['html'] );
		$this->assertStringContainsString( 'yayloyalty-redeem__pill', $cards[1]['html'] );
		foreach ( $cards as $card ) {
			$this->assertStringContainsString( '2 selected', $card['html'] );
			$this->assertStringNotContainsString( 'data-yl-redeem-placed', $card['html'] );
			$this->assertStringNotContainsString( 'data-yl-alert', $card['html'] );
		}
	}

	public function test_a_refresh_reads_the_same_card_the_page_printed() {
		$this->intent->set( 100 );
		$this->pick( [ $this->reward_id ] );
		$placed = $this->placed( 'title="A & \'b\' &quot;c&quot;" show_balance="no"' );

		// A request that only loaded the cart, as the refresh does.
		WC()->cart->set_cart_contents( [] );
		WC()->cart->get_cart_from_session();

		$this->assertSame( $placed['version'], $this->refresh( [ $placed['options'] ] )[0]['version'] );

		$this->intent->set( 200 );
		WC()->cart->calculate_totals();
		$this->assertNotSame( $placed['version'], $this->refresh( [ $placed['options'] ] )[0]['version'] );
	}

	/** WooCommerce saves the whole session at once, so a refresh that saved could undo an apply running beside it. */
	public function test_a_refresh_never_saves_the_session() {
		add_action( 'shutdown', [ WC()->session, 'save_data' ], 20 );

		$this->refresh( [ '{}' ] );

		$this->assertFalse( has_action( 'shutdown', [ WC()->session, 'save_data' ] ) );
	}

	public function test_a_refresh_quotes_the_price_a_pricing_plugin_sets_during_the_totals() {
		add_action(
			'woocommerce_before_calculate_totals',
			static function ( \WC_Cart $cart ): void {
				foreach ( $cart->get_cart() as $item ) {
					$item['data']->set_price( 5 );
				}
			}
		);
		WC()->cart->calculate_totals();
		$placed = $this->placed();

		// Products are rebuilt from the session on every request, at their own price.
		WC()->cart->set_cart_contents( [] );
		WC()->cart->get_cart_from_session();

		$this->assertSame( $placed['version'], $this->refresh( [ $placed['options'] ] )[0]['version'] );
	}

	public function test_an_empty_cart_answers_empty_cards_in_their_places() {
		WC()->cart->empty_cart();

		$this->assertSame( [ '', '' ], array_column( $this->refresh( [ '{}', '{}' ] ), 'html' ) );
	}

	public function test_a_bad_nonce_is_refused() {
		$this->intent->set( 100 );

		$this->assertSame( -1, $this->call( self::REFRESH, [ 'cards' => [ '{}' ] ], 'bad' ) );
		$this->assertSame( 100, $this->intent->get() );
	}

	public function test_twenty_cards_are_answered_at_most() {
		$this->assertCount( 20, $this->refresh( array_fill( 0, 21, '{}' ) ) );
	}

	public function test_malformed_input_shows_the_default_card() {
		foreach ( [ [], [ 'cards' => 'x' ], [ 'cards' => '' ] ] as $post ) {
			$this->assertSame( [], $this->call( self::REFRESH, $post )['data']['cards'] );
		}

		$default = $this->placed()['version'];
		$cards   = $this->refresh( [ 'not json', [ 'a' => 'b' ], '"text"', '', '{"title":["x"],"nope":1}', '{"title":"<script>x</script>Wallet"}' ] );

		$this->assertSame( array_fill( 0, 5, $default ), array_column( array_slice( $cards, 0, 5 ), 'version' ) );
		$this->assertStringContainsString( '>Wallet</span>', $cards[5]['html'] );
		$this->assertStringNotContainsString( '<script', $cards[5]['html'] );
	}

	public function test_an_apply_answers_with_the_acting_cards_options() {
		$options = '{"title":"Wallet","show_title":true,"show_balance":false}';
		$answer  = $this->call( self::APPLY, [ 'points' => '100', 'options' => $options ] )['data'];

		$this->assertSame( 100, $this->intent->get() );
		$this->assertStringContainsString( '>Wallet</span>', $answer['html'] );
		$this->assertStringNotContainsString( 'yayloyalty-redeem__pill', $answer['html'] );
		$this->assertSame( $this->placed( 'title="Wallet" show_balance="no"' )['version'], $answer['version'] );

		$built_in = $this->call( self::APPLY, [ 'points' => '200' ] )['data'];

		$this->assertSame( 200, $this->intent->get() );
		$this->assertStringNotContainsString( 'Wallet', $built_in['html'] );
		$this->assertStringContainsString( 'yayloyalty-redeem__pill', $built_in['html'] );
		$this->assertSame( $this->placed()['version'], $built_in['version'] );
	}
}
