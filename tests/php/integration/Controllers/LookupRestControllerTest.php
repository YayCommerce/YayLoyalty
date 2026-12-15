<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayTests\Integration\Support\SubscriptionProductStub;

require_once dirname( __DIR__ ) . '/Support/SubscriptionProductStub.php';

/**
 * The free product reward's picker offers only products Save accepts; the other pickers list every product.
 *
 * @group P-22
 */
final class LookupRestControllerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		$user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		get_userdata( $user_id )->add_cap( Capabilities::VIEW );
		wp_set_current_user( $user_id );
	}

	/**
	 * @dataProvider searches
	 */
	public function test_giveable_leaves_out_products_a_reward_cannot_give( string $search ) {
		$simple = $this->product( new \WC_Product_Simple(), 'P22 gift z' );
		$this->product( new \WC_Product_Variable(), 'P22 gift a' );
		$this->product( new \WC_Product_Grouped(), 'P22 gift b' );
		$this->product( new \WC_Product_External(), 'P22 gift c' );
		SubscriptionProductStub::turn( $this->product( new \WC_Product_Simple(), 'P22 gift d' ), 'subscription' );
		SubscriptionProductStub::turn( $this->product( new \WC_Product_Simple(), 'P22 gift e' ), 'variable-subscription' );

		$this->assertSame( [ $simple ], $this->lookup( $search, true ) );
		$this->assertCount( 6, $this->lookup( $search, false ) );
	}

	/**
	 * @dataProvider searches
	 */
	public function test_a_giveable_product_after_a_full_page_of_others_is_still_offered( string $search ) {
		for ( $i = 0; $i < 21; $i++ ) {
			$this->product( new \WC_Product_Grouped(), 'P22 gift a' . $i );
		}
		$simple = $this->product( new \WC_Product_Simple(), 'P22 gift z' );

		$this->assertSame( [ $simple ], $this->lookup( $search, true ) );
	}

	public function searches(): array {
		return [
			'no term' => [ '' ],
			'a term'  => [ 'P22 gift' ],
		];
	}

	public function test_giveable_matches_past_the_first_chunk_are_found() {
		for ( $i = 0; $i < 201; $i++ ) {
			$id = self::factory()->post->create( [ 'post_type' => 'product', 'post_title' => sprintf( 'P22 gift a%03d', $i ) ] );
			wp_set_object_terms( $id, 'grouped', 'product_type' );
		}
		$simple = $this->product( new \WC_Product_Simple(), 'P22 gift z' );

		$this->assertSame( [ $simple ], $this->lookup( 'P22 gift', true ) );
	}

	/**
	 * @dataProvider searches
	 */
	public function test_a_product_with_no_type_term_is_offered( string $search ) {
		$simple = $this->product( new \WC_Product_Simple(), 'P22 gift' );
		wp_set_object_terms( $simple, [], 'product_type' );

		$this->assertSame( [ $simple ], $this->lookup( $search, true ) );
	}

	public function test_a_draft_is_not_offered_by_its_id() {
		$draft = $this->product( new \WC_Product_Simple(), 'P22 gift' );
		wp_update_post( [ 'ID' => $draft, 'post_status' => 'draft' ] );

		$this->assertSame( [], $this->lookup( (string) $draft, true ) );
	}

	public function test_a_product_is_offered_by_its_id_before_products_that_mention_it() {
		$wanted = $this->product( new \WC_Product_Simple(), 'P22 gift' );
		for ( $i = 0; $i < 21; $i++ ) {
			$this->product( new \WC_Product_Simple(), $wanted . ' mug ' . $i );
		}

		$found = $this->lookup( (string) $wanted, true );
		$this->assertSame( $wanted, $found[0] );
		$this->assertCount( 20, $found );
	}

	public function test_a_term_matching_nothing_offers_nothing() {
		$this->product( new \WC_Product_Simple(), 'P22 gift' );

		$this->assertSame( [], $this->lookup( 'nosuchproduct', true ) );
	}

	/** @return int[] */
	private function lookup( string $search, bool $giveable ): array {
		$request = new WP_REST_Request( 'GET', '/yayloyalty/v1/lookups/products' );
		$request->set_query_params( [ 'search' => $search ] + ( $giveable ? [ 'giveable' => 'true' ] : [] ) );

		return wp_list_pluck( rest_do_request( $request )->get_data()['items'], 'id' );
	}

	private function product( \WC_Product $product, string $name ): int {
		$product->set_name( $name );
		$product->set_status( 'publish' );

		return $product->save();
	}
}
