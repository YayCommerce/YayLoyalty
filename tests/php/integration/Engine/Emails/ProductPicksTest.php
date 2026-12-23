<?php
namespace YayTests\Integration\Engine\Emails;

use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Emails\ProductPicks;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CampaignRepository;

/**
 * The products the emails suggest, and the points for buying them together.
 *
 * @group P-29
 */
final class ProductPicksTest extends WP_UnitTestCase {

    /** @var int */
    private $customer;

    public function set_up() {
        parent::set_up();
        SettingsHelper::update_settings( [ 'enabled' => true ] );
        $this->customer = self::factory()->user->create( [ 'role' => 'customer' ] );
    }

    public function test_two_products_score_as_one_order() {
        // At one point per 1.00 each earns 1 alone (rounded down); together 3.20 earns 3.
        $products = [ $this->simple( '1.60' ), $this->simple( '1.60' ) ];

        $this->assertSame( 1, ProductPicks::bundle_points( [ $products[0] ], $this->customer ) );
        $this->assertSame( 3, ProductPicks::bundle_points( $products, $this->customer ) );
    }

    public function test_a_campaigns_minimum_order_counts_both_products() {
        $campaigns = new CampaignRepository();
        $campaign  = $campaigns->find_by_slug( CampaignRepository::DEFAULT_PURCHASE_SLUG );
        $campaigns->update( (int) $campaign->get_id(), [ 'config' => wp_json_encode( array_merge( $campaign->get_config(), [ 'min_subtotal' => 15 ] ) ) ] );
        $products = [ $this->simple( '10' ), $this->simple( '10' ) ];

        $this->assertSame( 0, ProductPicks::bundle_points( [ $products[0] ], $this->customer ) );
        $this->assertSame( 20, ProductPicks::bundle_points( $products, $this->customer ) );
    }

    public function test_a_variable_product_counts_at_its_cheapest_variation() {
        $this->assertSame( 30, ProductPicks::bundle_points( [ $this->variable( [ '50', '20', '35' ] ), $this->simple( '10' ) ], $this->customer ) );
    }

    public function test_an_unscorable_product_gives_nothing() {
        $external = new \WC_Product_External();
        $external->set_name( 'External' );
        $external->set_regular_price( '10' );
        $external->save();

        foreach ( [ $external, new \WC_Product_Grouped(), $this->simple( '' ) ] as $product ) {
            $this->assertSame( 0, ProductPicks::bundle_points( [ $this->simple( '10' ), $product ], $this->customer ), get_class( $product ) );
        }

        $this->assertSame( 0, ProductPicks::bundle_points( [], $this->customer ) );
    }

    public function test_a_customer_who_cannot_earn_gets_nothing() {
        $products = [ $this->simple( '10' ) ];
        $this->assertSame( 10, ProductPicks::bundle_points( $products, $this->customer ) );

        SettingsHelper::update_settings( [ 'enabled' => false ] );
        $this->assertSame( 0, ProductPicks::bundle_points( $products, $this->customer ) );
        SettingsHelper::update_settings( [ 'enabled' => true ] );

        update_user_meta( $this->customer, ProgramGate::META_OPTED_OUT, 1 );
        $this->assertSame( 0, ProductPicks::bundle_points( $products, $this->customer ) );
    }

    public function test_the_daily_limit_caps_the_points() {
        $products = [ $this->simple( '10' ), $this->simple( '10' ) ];

        foreach ( [ 5, 0 ] as $left ) {
            $limit = static function () use ( $left ): int {
                return $left;
            };
            add_filter( EarningService::POINTS_LEFT_TODAY_FILTER, $limit, 99 );
            $this->assertSame( $left, ProductPicks::bundle_points( $products, $this->customer ) );
            remove_filter( EarningService::POINTS_LEFT_TODAY_FILTER, $limit, 99 );
        }
    }

    public function test_the_newest_buyable_products_come_first() {
        $old = $this->simple( '10', '2026-01-01' );
        $new = $this->simple( '10', '2026-03-01' );
        $this->simple( '', '2026-04-01' );
        $hidden = $this->simple( '10', '2026-05-01' );
        $hidden->set_catalog_visibility( 'hidden' );
        $hidden->save();
        $sold_out = $this->simple( '10', '2026-06-01' );
        $sold_out->set_stock_status( 'outofstock' );
        $sold_out->save();

        $ids = static function ( array $products ): array {
            return array_map(
                static function ( \WC_Product $product ): int {
                    return $product->get_id();
                },
                $products
            );
        };

        $this->assertSame( [ $new->get_id(), $old->get_id() ], $ids( ProductPicks::newest( 4 ) ) );
        $this->assertSame( [ $new->get_id() ], $ids( ProductPicks::newest( 1 ) ) );

        $this->assertSame( [], ProductPicks::on_sale( 4 ), 'Nothing is on sale yet.' );
        $old->set_sale_price( '8' );
        $old->save();
        $this->assertSame( [ $old->get_id() ], $ids( ProductPicks::on_sale( 4 ) ) );
    }

    private function simple( string $price, string $date = '2026-01-01' ): \WC_Product {
        $product = new \WC_Product_Simple();
        $product->set_name( 'Product ' . $price );
        $product->set_regular_price( $price );
        $product->set_date_created( $date );
        $product->save();

        return $product;
    }

    /** @param string[] $prices One variation each. */
    private function variable( array $prices ): \WC_Product {
        $attribute = new \WC_Product_Attribute();
        $attribute->set_name( 'size' );
        $attribute->set_options( $prices );
        $attribute->set_variation( true );
        $parent = new \WC_Product_Variable();
        $parent->set_name( 'Variable' );
        $parent->set_attributes( [ $attribute ] );
        $parent->save();

        foreach ( $prices as $price ) {
            $variation = new \WC_Product_Variation();
            $variation->set_parent_id( $parent->get_id() );
            $variation->set_attributes( [ 'size' => $price ] );
            $variation->set_regular_price( $price );
            $variation->save();
        }

        return wc_get_product( $parent->get_id() );
    }
}
