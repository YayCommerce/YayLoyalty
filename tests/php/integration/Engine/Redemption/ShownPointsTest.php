<?php
namespace YayTests\Integration\Engine\Redemption;

require_once __DIR__ . '/DeclinedPaymentTestCase.php';

/**
 * The points a checkout page showed are the points its order spends.
 *
 * @group P-56
 */
final class ShownPointsTest extends DeclinedPaymentTestCase {

    public function tear_down() {
        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );
        parent::tear_down();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> Prices include tax, the line's discount and its tax. */
    public function tax_settings(): array {
        return [
            'prices without tax' => [ 'no', '6', '1.2' ],
            'prices with tax'    => [ 'yes', '5', '1' ],
        ];
    }

    /** @dataProvider tax_settings */
    public function test_an_old_coupon_line_takes_the_carts_amounts( string $includes_tax, string $discount, string $tax ) {
        update_option( 'woocommerce_calc_taxes', 'yes' );
        update_option( 'woocommerce_prices_include_tax', $includes_tax );
        \WC_Tax::_insert_tax_rate(
            [
                'tax_rate_country' => '',
                'tax_rate'         => '20.0000',
                'tax_rate_name'    => 'VAT',
                'tax_rate_class'   => '',
            ]
        );
        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );
        $code = $this->flexible()->get_coupon_code();
        WC()->cart->add_to_cart( $this->product( 50, [ 'virtual' => true ] )->get_id() );
        $this->intent->set( 600 );
        WC()->cart->calculate_totals();
        $order = $this->discounted_order( [ $code => 1.0, 'merchant' => 2.0 ] );

        do_action( 'woocommerce_store_api_checkout_update_order_meta', $order );

        $lines = [];
        foreach ( wc_get_order( $order->get_id() )->get_items( 'coupon' ) as $line ) {
            $lines[ $line->get_code() ] = [ (float) $line->get_discount(), (float) $line->get_discount_tax() ];
        }
        $this->assertSame(
            [
                $code      => [ (float) $discount, (float) $tax ],
                'merchant' => [ 2.0, 0.0 ],
            ],
            $lines
        );
    }
}
