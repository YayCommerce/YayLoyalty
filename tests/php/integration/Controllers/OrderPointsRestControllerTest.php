<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;

/**
 * The points an admin may grant for an order that earned none.
 *
 * @group P-46
 */
final class OrderPointsRestControllerTest extends WP_UnitTestCase {

    /** @var int */
    protected $order_id;

    public function set_up() {
        parent::set_up();

        $admin_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        get_userdata( $admin_id )->add_cap( Capabilities::MANAGE_POINTS );
        wp_set_current_user( $admin_id );

        // No line items, so completing it earns nothing and the order is missing its points.
        $order = wc_create_order( [ 'customer_id' => self::factory()->user->create( [ 'role' => 'customer' ] ) ] );
        $order->set_status( 'completed' );
        $order->save();

        $this->order_id = $order->get_id();
    }

    /** @dataProvider refused_points */
    public function test_points_outside_the_limits_are_refused_and_nothing_is_granted( string $points ) {
        $this->assertSame( 400, $this->grant( $points )->get_status() );
        // Still missing its points, so an allowed amount goes through.
        $this->assertSame( 200, $this->grant( '1' )->get_status() );
    }

    /** @return array<string, array{string}> Raw JSON numbers. */
    public function refused_points(): array {
        return [
            'zero'                => [ '0' ],
            'one over the limit'  => [ '1000000000' ],
            'wraps to a negative' => [ '15000000000000000000' ],
        ];
    }

    public function test_nine_digit_points_are_granted() {
        $response = $this->grant( '999999999' );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 999999999, $response->get_data()['points'] );
    }

    private function grant( string $points ): \WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/orders/' . $this->order_id . '/grant-points' );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( '{"points":' . $points . '}' );

        return rest_do_request( $request );
    }
}
