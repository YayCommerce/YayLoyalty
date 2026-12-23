<?php
namespace YayTests\Integration\Engine\Emails;

use WP_UnitTestCase;
use YayLoyalty\Integrations\YayMail\YayMailIntegration;

require_once __DIR__ . '/yaymail-stubs.php';

/**
 * YayMail Pro's Featured Products in a loyalty email.
 *
 * @group P-29
 */
final class YayMailProductBlockTest extends WP_UnitTestCase {

    public function test_on_sale_shows_only_what_is_on_sale_now() {
        $sale = $this->product( [ 'sale_price' => '8' ] );
        $this->product( [] );
        $this->product(
            [
                'sale_price'        => '8',
                'date_on_sale_from' => time() + WEEK_IN_SECONDS,
            ]
        );
        $variable = $this->variable_on_sale();

        $this->assertSame( [ $variable, $sale ], $this->shown( 'on_sale' ) );
    }

    public function test_on_sale_prints_nothing_without_a_sale() {
        $this->product( [] );

        $this->assertSame( '', $this->render( 'on_sale' ) );
    }

    public function test_newest_leaves_out_what_a_customer_cannot_buy() {
        $product = $this->product( [] );
        $this->product( [ 'catalog_visibility' => 'hidden' ] );
        $this->product( [ 'stock_status' => 'outofstock' ] );

        $this->assertSame( [ $product ], $this->shown( 'newest' ) );
    }

    public function test_other_types_and_other_emails_are_left_alone() {
        $this->assertSame( 'YayMail', $this->render( 'featured' ) );
        $this->assertSame( 'YayMail', $this->render( 'on_sale', 'new_order' ) );
    }

    /** @return int[] */
    private function shown( string $type ): array {
        return array_map( 'intval', explode( ',', $this->render( $type ) ) );
    }

    private function render( string $type, string $email = 'yayloyalty_birthday_points' ): string {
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

        return $integration->show_own_products(
            'YayMail',
            [
                'type' => 'featured_products',
                'data' => [
                    'product_type'       => $type,
                    'number_of_products' => '3',
                ],
            ],
            [ 'template' => $template ]
        );
    }

    /** @param array<string, mixed> $props */
    private function product( array $props ): int {
        $product = new \WC_Product_Simple();
        $product->set_props( $props + [ 'regular_price' => '10' ] );

        return $product->save();
    }

    private function variable_on_sale(): int {
        $attribute = new \WC_Product_Attribute();
        $attribute->set_name( 'size' );
        $attribute->set_options( [ 'S' ] );
        $attribute->set_variation( true );

        $product = new \WC_Product_Variable();
        $product->set_attributes( [ $attribute ] );
        $id = $product->save();

        $variation = new \WC_Product_Variation();
        $variation->set_parent_id( $id );
        $variation->set_attributes( [ 'size' => 'S' ] );
        $variation->set_regular_price( '10' );
        $variation->set_sale_price( '8' );
        $variation->save();
        \WC_Product_Variable::sync( $id );

        return $id;
    }
}
