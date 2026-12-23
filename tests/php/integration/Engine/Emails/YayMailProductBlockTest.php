<?php
namespace YayTests\Integration\Engine\Emails;

use WP_UnitTestCase;
use YayLoyalty\Integrations\YayMail\YayMailIntegration;
use YayMail\Models\ProductModel;

require_once __DIR__ . '/yaymail-stubs.php';

/**
 * YayMail Pro's Featured Products in a loyalty email.
 *
 * @group P-29
 */
final class YayMailProductBlockTest extends WP_UnitTestCase {

    public function test_an_on_sale_block_hides_when_yaymail_fills_it_with_full_price_products() {
        $sale = $this->product( '8' );
        $full = $this->product( '' );

        ProductModel::$ids = [ $sale ];
        $this->assertTrue( $this->is_shown( 'on_sale' ) );

        ProductModel::$ids = [ $sale, $full ];
        $this->assertFalse( $this->is_shown( 'on_sale' ) );

        ProductModel::$ids = [];
        $this->assertFalse( $this->is_shown( 'on_sale' ) );
    }

    public function test_other_blocks_and_other_emails_are_left_alone() {
        ProductModel::$ids = [ $this->product( '' ) ];

        $this->assertTrue( $this->is_shown( 'newest' ) );
        $this->assertTrue( $this->is_shown( 'on_sale', 'new_order' ) );
        $this->assertFalse( $this->is_shown( 'newest', 'yayloyalty_birthday_points', false ) );
    }

    private function is_shown( string $type, string $email = 'yayloyalty_birthday_points', bool $is_shown = true ): bool {
        $integration = ( new \ReflectionClass( YayMailIntegration::class ) )->newInstanceWithoutConstructor();
        $template    = new class( $email ) {

            /** @var string */
            private $name;

            public function __construct( string $name ) {
                $this->name = $name;
            }

            public function get_name(): string {
                return $this->name;
            }
        };

        return $integration->hide_empty_sale(
            $is_shown,
            [
                'type' => 'featured_products',
                'data' => [ 'product_type' => $type ],
            ],
            [ 'template' => $template ]
        );
    }

    private function product( string $sale_price ): int {
        $product = new \WC_Product_Simple();
        $product->set_regular_price( '10' );
        $product->set_sale_price( $sale_price );

        return $product->save();
    }
}
