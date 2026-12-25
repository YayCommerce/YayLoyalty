<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Redemption\CouponProvider;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Rewards\ContextFactory;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\RewardRepository;

require_once __DIR__ . '/FreeRewardTestCase.php';

/**
 * A store in GB that enters prices with tax: what the card offers is what the order takes, whatever tax the shopper
 * pays, through WooCommerce's own classic and block checkouts.
 *
 * @group P-39
 */
final class TaxInclusiveCheckoutTest extends FreeRewardTestCase {

    /** Country => a postcode it accepts. US has no rate. */
    private const POSTCODES = [
        'GB' => 'SW1A 1AA',
        'US' => '73301',
        'FR' => '75001',
        'DE' => '10115',
    ];

    public function set_up() {
        parent::set_up();
        $this->ledger()->adjust( $this->user_id, 1000000, 'test', 1 );
        update_option( 'woocommerce_calc_taxes', 'yes' );
        update_option( 'woocommerce_prices_include_tax', 'yes' );
        update_option( 'woocommerce_default_country', 'GB' );
        update_option( 'woocommerce_tax_based_on', 'billing' );
        update_option( 'woocommerce_cod_settings', [ 'enabled' => 'yes' ] );
        WC()->payment_gateways()->init();
        add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
        $this->points_discount();
    }

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];
        WC()->customer->set_is_vat_exempt( false );
        $this->forget_the_points_discount();
        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );
        parent::tear_down();
    }

    /** @return array<string, array{0: string, 1: string, 2: bool, 3: float}> checkout, country, exempt, the most 50.00 at 22% takes off. */
    public function shoppers(): array {
        $cases = [];

        foreach ( [ 'classic', 'block' ] as $checkout ) {
            $cases[ "$checkout, home" ]          = [ $checkout, 'GB', false, 50.0 ];
            $cases[ "$checkout, VAT exempt" ]    = [ $checkout, 'GB', true, 40.0 ];
            $cases[ "$checkout, abroad no tax" ] = [ $checkout, 'US', false, 40.0 ];
            $cases[ "$checkout, abroad 10%" ]    = [ $checkout, 'FR', false, 45.0 ];
            $cases[ "$checkout, abroad 30%" ]    = [ $checkout, 'DE', false, 53.0 ];
        }

        return $cases;
    }

    /** @dataProvider shoppers */
    public function test_the_auto_max_discount_on_the_card_is_the_one_on_the_order( string $checkout, string $country, bool $exempt, float $most ) {
        $this->rates(
            [
                'GB' => 22,
                'FR' => 10,
                'DE' => 30,
            ]
        );
        $this->shopper( $country, $exempt );
        WC()->cart->add_to_cart( $this->virtual( 50 )->get_id() );
        $this->ask_for( 100 );

        $this->assert_the_order_takes( $most, $checkout, $country );
    }

    /** @dataProvider shoppers */
    public function test_the_order_takes_a_typed_amount_up_to_the_one_the_card_names( string $checkout, string $country, bool $exempt, float $most ) {
        $this->points_discount( [ 'redemption_mode' => Reward::REDEMPTION_MODE_FREE_INPUT ] );
        $this->rates(
            [
                'GB' => 22,
                'FR' => 10,
                'DE' => 30,
            ]
        );
        $this->shopper( $country, $exempt );
        $product = $this->virtual( 50 );

        // What the card names, more than it, and less.
        foreach ( [ [ (int) ( $most * 100 ), $most ], [ 9000, $most ], [ 2000, 20.0 ] ] as list( $typed, $taken ) ) {
            WC()->cart->empty_cart();
            WC()->cart->add_to_cart( $product->get_id() );
            $this->ask_for( $typed );
            $this->assertSame( (int) ( $most * 100 ), $this->named_on_the_card() );
            $this->assert_the_order_takes( $taken, $checkout, $country );
        }
    }

    /** @return array<string, array{0: string}> */
    public function checkouts(): array {
        return [
            'classic' => [ 'classic' ],
            'block'   => [ 'block' ],
        ];
    }

    /** @dataProvider checkouts */
    public function test_a_home_order_goes_through_when_its_tax_rounds_down( string $checkout ) {
        // 86.00 holds 14.333333 of tax, which the order line keeps as 14.33.
        $this->rates( [ 'GB' => 20 ] );
        $this->shopper( 'GB', false );
        WC()->cart->add_to_cart( $this->virtual( 86 )->get_id() );
        $this->ask_for( 100 );

        $this->assert_the_order_takes( 86.0, $checkout, 'GB' );
    }

    /**
     * 9.57 off is 7.975 and 1.595 of tax, which the coupon line keeps as 7.97 and 1.59.
     *
     * @dataProvider checkouts
     */
    public function test_the_points_are_the_ones_quoted_when_the_coupon_line_rounds_a_cent_away( string $checkout ) {
        $this->rates( [ 'GB' => 20 ] );
        $this->shopper( 'GB', false );

        // Price, step, points typed, amount taken.
        foreach ( [ [ 9.57, 1, 957, 9.57 ], [ 9.57, 1, 956, 9.56 ], [ 20, 1, 957, 9.57 ], [ 9.45, 5, 945, 9.45 ], [ 9.45, 15, 945, 9.45 ] ] as list( $price, $step, $typed, $amount ) ) {
            $this->points_discount(
                [
                    'redemption_mode' => Reward::REDEMPTION_MODE_FREE_INPUT,
                    'increment'       => $step,
                    'min_points'      => 0,
                ]
            );
            WC()->cart->empty_cart();
            WC()->cart->add_to_cart( $this->virtual( $price )->get_id() );
            $this->ask_for( $typed );

            $this->assert_the_order_takes( $amount, $checkout, 'GB' );
        }
    }

    /** @testdox Three lines of 8.3333 give a coupon 24.99, not 25.00 */
    public function test_each_line_of_a_foreign_cart_is_quoted_in_whole_cents() {
        $this->rates(
            [
                'GB' => 20,
                'FR' => 25,
            ]
        );
        $this->shopper( 'FR', false );

        foreach ( range( 1, 3 ) as $line ) {
            WC()->cart->add_to_cart( $this->virtual( 8 )->get_id() );
        }

        $this->ask_for( 100 );

        $this->assert_the_order_takes( 24.0, 'block', 'FR' );
    }

    /** @return array<string, array{0: string, 1: bool, 2: string}> */
    public function tax_settings(): array {
        $cases = [];

        foreach ( [
            'no'  => 'tax rounded per line',
            'yes' => 'tax rounded at subtotal',
        ] as $round => $name ) {
            $cases[ "home, $name" ]          = [ 'GB', false, $round ];
            $cases[ "VAT exempt, $name" ]    = [ 'GB', true, $round ];
            $cases[ "abroad no tax, $name" ] = [ 'US', false, $round ];
            $cases[ "abroad taxed, $name" ]  = [ 'FR', false, $round ];
        }

        return $cases;
    }

    /**
     * WooCommerce's own totals are the reference, so a change in its maths fails here.
     *
     * @dataProvider tax_settings
     */
    public function test_the_quote_reads_the_amount_woocommerce_discounts( string $country, bool $exempt, string $round ) {
        update_option( 'woocommerce_tax_round_at_subtotal', $round );
        $products = [ $this->virtual( 1 ), $this->virtual( 1 ), $this->virtual( 1, [ 'tax_status' => 'none' ] ), $this->virtual( 1 ), $this->virtual( 1 ) ];
        $this->shopper( $country, $exempt );
        $contexts = new ContextFactory( new CustomerRepository() );

        foreach ( [
            [
                [
                    'GB' => 20,
                    'FR' => 5.5,
                ],
                1,
            ],
            [
                [
                    'GB' => 7.7,
                    'FR' => 21,
                ],
                1,
            ],
            [
                [
                    'GB' => 2.35,
                    'FR' => 3.3,
                ],
                2,
            ],
        ] as list( $rates, $priority ) ) {
            $this->rates( $rates, $priority );

            // 86.00 and 102.37 (a whole 90.00 at 5.5%) are prices whose tax rounds down.
            foreach ( [ [ 86 ], [ 102.37 ], [ 74.31, 5.39 ], [ 19.99, 33.35, 7.5 ], [ 8, 8, 8, 8, 8 ], [ 10.01, 10.03, 10, 9.98, 9.97 ] ] as $prices ) {
                WC()->cart->empty_cart();
                $this->intent->clear();

                foreach ( $prices as $index => $price ) {
                    $products[ $index ]->set_regular_price( (string) $price );
                    $products[ $index ]->save();
                    WC()->cart->add_to_cart( $products[ $index ]->get_id(), 1 + 2 * $index );
                }

                WC()->cart->calculate_totals();
                $discounted = 0.0;

                foreach ( WC()->cart->get_cart() as $line ) {
                    // A coupon takes a line down by whole cents.
                    $discounted += round( $line['line_subtotal'] + array_sum( $line['line_tax_data']['subtotal'] ), 2 );
                }

                $label = wp_json_encode( [ $rates, $prices ] );
                $quote = $contexts->from_cart( WC()->cart, $this->user_id, 0 )->get_discountable_amount();
                $this->assertEqualsWithDelta( $discounted, $quote, 0.000001, $label );

                $this->ask_for( 100 );
                $card  = $this->service()->quote( WC()->cart, $this->user_id );
                $order = wc_get_order(
                    WC()->checkout()->create_order(
                        [
                            'billing_country' => $country,
                            'payment_method'  => 'cod',
                        ]
                    )
                );
                $this->assertGreaterThan( 0, $card->get_points(), $label );
                $this->assertSame( Outcome::REDEEMED, $this->service()->commit( $order )->get_status(), $label );
                $this->assertSame( $card->get_points(), (int) $order->get_meta( '_yayloyalty_points_redeemed' ), $label );
            }
        }
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public function shoppers_with_another_price(): array {
        return [
            'VAT exempt'    => [ 'GB', true ],
            'abroad no tax' => [ 'US', false ],
            'abroad 10%'    => [ 'FR', false ],
        ];
    }

    /** @dataProvider shoppers_with_another_price */
    public function test_rewards_and_a_merchant_coupon_beside_the_points_discount( string $country, bool $exempt ) {
        $this->rates(
            [
                'GB' => 22,
                'FR' => 10,
            ]
        );
        $this->shopper( $country, $exempt );
        $merchant = new \WC_Coupon();
        $merchant->set_code( 'p39-shop' );
        $merchant->set_discount_type( 'percent' );
        $merchant->set_amount( 15 );
        $merchant->save();
        $rewards = [
            $this->reward( RewardType::FIXED_COUPON, [ 'amount' => 3 ] ),
            $this->reward(
                RewardType::PERCENT_COUPON,
                [
                    'percent'      => 22,
                    'max_discount' => 7,
                ]
            ),
        ];
        WC()->cart->add_to_cart( $this->virtual( 50 )->get_id() );
        WC()->cart->apply_coupon( 'p39-shop' );
        $this->intent->set_rewards( array_map( static fn( Reward $reward ): int => (int) $reward->get_id(), $rewards ) );
        $this->ask_for( 100 );

        $values = array_map( static fn( array $row ): float => $row['quote']->get_value(), $this->service()->quote_rewards( WC()->cart, $this->user_id ) );
        $points = $this->service()->quote( WC()->cart, $this->user_id );
        $before = $this->balance();
        $this->assertSame( 'placed', $this->place( 'block', $country ) );

        $order = $this->last_order();
        foreach ( $rewards as $reward ) {
            $this->assertEqualsWithDelta( $values[ $reward->get_id() ], $this->taken_by( $order, $reward->get_coupon_code() ), 0.01 );
        }
        $this->assertGreaterThan( 0, $points->get_points() );
        $this->assertEqualsWithDelta( $points->get_value(), $this->taken_by( $order, $this->points_code() ), 0.01 );
        $this->assertSame( $before - $points->get_points() - 200, $this->balance() );
    }

    /** @return array<string, array{0: string[], 1: string, 2: bool, 3: float, 4: float}> Percent coupons as entered, prices include tax, exempt, price, what is left for the points. */
    public function sequential_coupons(): array {
        return [
            'larger first, prices without tax'  => [ [ '15', '7.5' ], 'no', false, 21.11, 16.59 ],
            'smaller first, prices without tax' => [ [ '7.5', '15' ], 'no', false, 21.11, 16.6 ],
            'larger first, home'                => [ [ '15', '7.5' ], 'yes', false, 21.11, 16.59 ],
            'larger first, VAT exempt'          => [ [ '15', '7.5' ], 'yes', true, 22.96, 15.04 ],
        ];
    }

    /**
     * WooCommerce 11.2 and later takes sequential coupons in the order they were entered, so 15% then 7.5% can leave a
     * cent less than 7.5% then 15%.
     *
     * @dataProvider sequential_coupons
     */
    public function test_sequential_coupons_are_quoted_in_the_order_they_were_entered( array $percents, string $includes_tax, bool $exempt, float $price, float $left ) {
        update_option( 'woocommerce_calc_discounts_sequentially', 'yes' );
        update_option( 'woocommerce_prices_include_tax', $includes_tax );
        $this->points_discount(
            [
                'increment'  => 1,
                'min_points' => 0,
            ]
        );
        $this->rates( [ 'GB' => 20 ] );
        $this->shopper( 'GB', $exempt );
        $product = $this->virtual( $price );

        foreach ( [ 'classic', 'block' ] as $checkout ) {
            WC()->cart->empty_cart();
            WC()->cart->add_to_cart( $product->get_id() );

            foreach ( $percents as $percent ) {
                $code   = "p39-$checkout-" . str_replace( '.', '-', $percent );
                $coupon = new \WC_Coupon();
                $coupon->set_code( $code );
                $coupon->set_discount_type( 'percent' );
                $coupon->set_amount( $percent );
                $coupon->save();
                WC()->cart->apply_coupon( $code );
            }

            $this->ask_for( 100 );
            $this->assert_the_order_takes( $left, $checkout, 'GB' );
        }
    }

    public function test_a_store_that_charges_everyone_the_entered_price_is_quoted_on_it() {
        add_filter( 'woocommerce_adjust_non_base_location_prices', '__return_false' );
        $this->rates(
            [
                'GB' => 22,
                'FR' => 10,
            ]
        );
        $this->shopper( 'FR', false );
        WC()->cart->add_to_cart( $this->virtual( 50 )->get_id() );
        $this->ask_for( 100 );

        $this->assert_the_order_takes( 50.0, 'block', 'FR' );
    }

    public function test_prices_entered_without_tax_are_quoted_as_entered() {
        update_option( 'woocommerce_prices_include_tax', 'no' );
        $this->rates( [ 'GB' => 22 ] );
        WC()->cart->add_to_cart( $this->virtual( 50 )->get_id() );

        foreach ( [ false, true ] as $exempt ) {
            $this->shopper( 'GB', $exempt );
            $this->ask_for( 100 );
            $this->assertSame( 50.0, $this->service()->quote( WC()->cart, $this->user_id )->get_value() );
        }
    }

    public function test_a_picked_reward_is_quoted_again_when_the_shoppers_tax_changes() {
        $this->rates(
            [
                'GB' => 22,
                'FR' => 10,
            ]
        );
        $reward = $this->reward( RewardType::PERCENT_COUPON, [ 'percent' => 50 ] );
        WC()->cart->add_to_cart( $this->virtual( 50 )->get_id() );
        $this->intent->set_rewards( [ (int) $reward->get_id() ] );
        $service = $this->service();
        $values  = [];

        foreach ( [ [ 'GB', false ], [ 'GB', true ], [ 'FR', false ] ] as list( $country, $exempt ) ) {
            $this->shopper( $country, $exempt );
            $values[] = $service->quote_rewards( WC()->cart, $this->user_id )[ $reward->get_id() ]['quote']->get_value();
        }

        $this->assertEqualsWithDelta( [ 25.0, 20.49, 22.54 ], $values, 0.001 );
    }

    private function service(): RedemptionService {
        return RedemptionService::build( $this->intent );
    }

    /** The built-in points discount at 100 points per 1.00 in steps of 100, auto max unless $config says otherwise. */
    private function points_discount( array $config = [] ): void {
        $rewards = new RewardRepository();
        $reward  = $rewards->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
        $config += [
            'redemption_mode'          => Reward::REDEMPTION_MODE_AUTO_MAX,
            'points_per_currency_unit' => 100,
            'min_points'               => 100,
            'increment'                => 100,
        ];
        $rewards->update(
            (int) $reward->get_id(),
            [
                'config' => wp_json_encode( array_merge( $reward->get_config(), $config ) ),
                'status' => Status::ACTIVE,
            ],
            [ '%s', '%s' ]
        );
        $this->forget_the_points_discount();
    }

    /** The plugin's own service reads the row once a request, and the whole run is one. */
    private function forget_the_points_discount(): void {
        foreach ( $GLOBALS['wp_filter']['woocommerce_get_shop_coupon_data']->callbacks as $callbacks ) {
            foreach ( $callbacks as $callback ) {
                if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof CouponProvider ) {
                    $service = new \ReflectionProperty( CouponProvider::class, 'service' );
                    $is_read = new \ReflectionProperty( RedemptionService::class, 'is_reward_read' );
                    $service->setAccessible( true );
                    $is_read->setAccessible( true );
                    $is_read->setValue( $service->getValue( $callback['function'][0] ), false );
                }
            }
        }
    }

    private function points_code(): string {
        return ( new RewardRepository() )->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG )->get_coupon_code();
    }

    /** @param array<string, float|int> $rates Country => percent, added to the rates of another priority. */
    private function rates( array $rates, int $priority = 1 ): void {
        global $wpdb;

        $wpdb->delete( $wpdb->prefix . 'woocommerce_tax_rates', [ 'tax_rate_priority' => $priority ] ); // phpcs:ignore WordPress.DB -- rolled back with the test.

        foreach ( $rates as $country => $rate ) {
            \WC_Tax::_insert_tax_rate(
                [
                    'tax_rate_country'  => $country,
                    'tax_rate'          => (string) $rate,
                    'tax_rate_name'     => 'VAT',
                    'tax_rate_priority' => $priority,
                    'tax_rate_class'    => '',
                ]
            );
        }

        \WC_Cache_Helper::invalidate_cache_group( 'taxes' );
    }

    private function virtual( float $price, array $props = [] ): \WC_Product_Simple {
        return $this->product( $price, [ 'virtual' => true ] + $props );
    }

    private function shopper( string $country, bool $exempt ): void {
        foreach ( [ 'billing', 'shipping' ] as $type ) {
            WC()->customer->{"set_{$type}_country"}( $country );
            WC()->customer->{"set_{$type}_state"}( 'US' === $country ? 'TX' : '' );
            WC()->customer->{"set_{$type}_postcode"}( self::POSTCODES[ $country ] );
        }

        WC()->customer->set_is_vat_exempt( $exempt );
        WC()->customer->save();
    }

    private function ask_for( int $points ): void {
        $this->intent->set( $points );
        WC()->cart->calculate_totals();
    }

    /** The points in the card's "You can use up to … on this order." */
    private function named_on_the_card(): int {
        $card = new RedeemCard( $this->service(), $this->intent, new CustomerRepository() );
        $this->assertSame( 1, preg_match( '/You can use up to ([\d,]+)/', $card->markup(), $match ) );

        return (int) str_replace( ',', '', $match[1] );
    }

    private function assert_the_order_takes( float $amount, string $checkout, string $country ): void {
        $quote  = $this->service()->quote( WC()->cart, $this->user_id );
        $before = $this->balance();
        $this->assertSame( $amount, $quote->get_value() );

        $this->assertSame( 'placed', $this->place( $checkout, $country ) );

        $order = $this->last_order();
        $this->assertEqualsWithDelta( $amount, $this->taken_by( $order, $this->points_code() ), 0.011 );
        $this->assertSame( (int) round( $amount * 100 ), $quote->get_points() );
        $this->assertSame( $before - $quote->get_points(), $this->balance() );
    }

    private function taken_by( \WC_Order $order, string $code ): float {
        foreach ( $order->get_items( 'coupon' ) as $line ) {
            if ( $line->get_code() === $code ) {
                return (float) $line->get_discount() + ( $order->get_prices_include_tax() ? (float) $line->get_discount_tax() : 0.0 );
            }
        }

        return 0.0;
    }

    private function last_order(): \WC_Order {
        return wc_get_orders(
            [
                'customer_id' => $this->user_id,
                'limit'       => 1,
                'orderby'     => 'ID',
                'order'       => 'DESC',
                'status'      => 'any',
            ]
        )[0];
    }

    /** Places the cart's order: 'placed', or what the shopper is told. */
    private function place( string $checkout, string $country ): string {
        $address = [
            'first_name' => 'A',
            'last_name'  => 'B',
            'address_1'  => '1 Main',
            'city'       => 'X',
            'state'      => 'US' === $country ? 'TX' : '',
            'postcode'   => self::POSTCODES[ $country ],
            'country'    => $country,
            'email'      => 'p39@example.test',
            'phone'      => '5551234',
        ];
        wc_clear_notices();

        return 'block' === $checkout ? $this->place_in_the_block( $address ) : $this->place_in_classic( $address );
    }

    private function place_in_the_block( array $address ): string {
        $request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body(
            (string) wp_json_encode(
                [
                    'billing_address'  => $address,
                    'shipping_address' => $address,
                    'payment_method'   => 'cod',
                ]
            )
        );
        // Each request is its own process on a site; here the checkout route would keep the last request's order.
        $GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh server registers fresh routes.
        $response                  = rest_get_server()->dispatch( $request );

        return 200 === $response->get_status() ? 'placed' : (string) $response->get_data()['message'];
    }

    private function place_in_classic( array $address ): string {
        $_POST = [
            'payment_method'                     => 'cod',
            'woocommerce-process-checkout-nonce' => wp_create_nonce( 'woocommerce-process_checkout' ),
        ];

        foreach ( $address as $field => $value ) {
            $_POST[ "billing_$field" ] = $value;
        }

        $_REQUEST = $_POST;
        // Only a paid order redirects. An Error, because process_checkout() catches every Exception.
        $redirect = static function () {
            throw new \Error( 'redirected' );
        };
        add_filter( 'wp_redirect', $redirect );

        try {
            WC()->checkout()->process_checkout();
        } catch ( \Error $e ) {
            if ( 'redirected' !== $e->getMessage() ) {
                throw $e;
            }

            return 'placed';
        } finally {
            remove_filter( 'wp_redirect', $redirect );
        }

        return implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) );
    }
}
