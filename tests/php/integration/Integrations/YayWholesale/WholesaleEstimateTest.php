<?php
namespace YayTests\Integration\Integrations\YayWholesale;

use WP_UnitTestCase;
use YayLoyalty\Engine\Points\ContextFactory;
use YayWholesaleB2B\Helpers\CustomerHelper;

/**
 * BL-57: the product page's points estimate follows the wholesale price, and only for a wholesale customer.
 *
 * @group P-21
 */
final class WholesaleEstimateTest extends WP_UnitTestCase {

	public function test_only_a_wholesale_customer_gets_the_wholesale_price() {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->save();
		$wholesaler = self::factory()->user->create( [ 'role' => 'customer' ] );
		wp_set_current_user( $wholesaler );

		// Without YayWholesale's classes nothing changes.
		$this->assertSame( 100.0, $this->subtotal( $product ) );

		require_once __DIR__ . '/yaywholesale-stub.php';
		CustomerHelper::$wholesale_user = $wholesaler;
		$this->assertSame( 60.0, $this->subtotal( $product ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'customer' ] ) );
		$this->assertSame( 100.0, $this->subtotal( $product ) );

		// An email is sent with someone else, or nobody, logged in.
		$this->assertSame( 60.0, ContextFactory::from_products( [ $product ], $wholesaler )->get_line_items()[0]->get_subtotal() );
	}

	private function subtotal( \WC_Product $product ): float {
		return ContextFactory::from_product( $product )->get_line_items()[0]->get_subtotal();
	}
}
