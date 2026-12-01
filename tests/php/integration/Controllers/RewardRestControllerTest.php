<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;

/**
 * Creating a reward with each status the editor offers, as Duplicate does with its source's status.
 *
 * @group B-6
 */
final class RewardRestControllerTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        $admin_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        get_userdata( $admin_id )->add_cap( Capabilities::MANAGE_REWARDS );
        wp_set_current_user( $admin_id );
    }

    public function test_a_new_reward_can_start_paused() {
        $response = $this->create( 'paused' );

        $this->assertLessThan( 300, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
        $this->assertSame( 'paused', $response->get_data()['status'] );
    }

    public function test_a_new_reward_still_cannot_start_archived() {
        $this->assertSame( 400, $this->create( 'archived' )->get_status() );
    }

    private function create( string $status ): \WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/rewards' );
        $request->set_body_params(
            [
                'type'        => 'fixed_coupon',
                'name'        => '£5 off (copy)',
                'cost_points' => 500,
                'config'      => [
                    'currency' => get_woocommerce_currency(),
                    'amount'   => 5,
                ],
                'status'      => $status,
            ]
        );

        return rest_do_request( $request );
    }
}
