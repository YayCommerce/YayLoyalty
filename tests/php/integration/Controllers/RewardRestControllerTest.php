<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\RewardRepository;

/**
 * Creating a reward with each status the editor offers, as Duplicate does with its source's status, and the plain-text
 * name every write stores.
 *
 * @group B-6
 * @group P-31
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

    /** @return array<string, array{string, string}> The typed name and the stored one. */
    public function names(): array {
        return [
            'tags and a script' => [ '<b>Big</b> <img src=x onerror=alert(1)> deal', 'Big deal' ],
            'ampersand, quotes' => [ 'Tom & Jerry\'s "deal"', 'Tom & Jerry\'s "deal"' ],
            'a lone <'          => [ 'Spend < 50', 'Spend < 50' ],
            'a heart'           => [ 'a <3 you', 'a <3 you' ],
            'a percent code'    => [ '10%de descuento', '10%de descuento' ],
            'accents'           => [ 'Giảm 10% điểm', 'Giảm 10% điểm' ],
            '< before a letter' => [ 'a <b you', 'a b you' ],
            'entities after <'  => [ "I <3 Tom & Jerry's \"deal\"", "I <3 Tom & Jerry's \"deal\"" ],
            '< and > signs'     => [ 'Spend <50 or >100', 'Spend <50 or >100' ],
            'a typed entity'    => [ '&lt;b>x', '&lt;b>x' ],
            'a split tag'       => [ '<<i></i>b>x', 'b>x' ],
            'a nested tag'      => [ '<<b>script>x', 'script>x' ],
            'a control char'    => [ "\x02img src=x>y", 'img src=x>y' ],
            'an unclosed tag'   => [ 'x <img src=x onerror=alert(1) ', 'x img src=x onerror=alert(1)' ],
            'a line break'      => [ "Two\nlines", 'Two lines' ],
        ];
    }

    /** @dataProvider names */
    public function test_a_created_reward_stores_its_name_as_plain_text( string $typed, string $stored ) {
        $response = $this->create( 'active', $typed );

        $this->assertLessThan( 300, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
        $this->assertSame( $stored, $response->get_data()['name'] );
        $this->assertSame( $stored, ( new RewardRepository() )->find_reward( (int) $response->get_data()['id'] )->get_name() );
    }

    /** @dataProvider names */
    public function test_renaming_the_points_discount_stores_plain_text( string $typed, string $stored ) {
        $this->assertSame( 200, $this->rename_points_discount( $typed )->get_status() );
        $this->assertSame( $stored, $this->points_discount()->get_name() );
    }

    public function test_an_administrators_name_is_cleaned_too() {
        $admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
        get_userdata( $admin_id )->add_cap( Capabilities::MANAGE_REWARDS );
        wp_set_current_user( $admin_id );

        $this->assertTrue( current_user_can( 'unfiltered_html' ) );
        $this->assertSame( 'Big', $this->create( 'active', '<b>Big</b><script>alert(1)</script>' )->get_data()['name'] );
    }

    public function test_a_name_of_only_tags_is_refused_and_changes_nothing() {
        $before = $this->points_discount()->get_name();

        $this->assertSame( 400, $this->create( 'active', '<b></b><script>alert(1)</script>' )->get_status() );
        $this->assertSame( 400, $this->rename_points_discount( '<b></b>' )->get_status() );
        $this->assertSame( $before, $this->points_discount()->get_name() );
    }

    /** @group P-49 */
    public function test_a_name_over_the_limit_is_refused_with_its_limit_and_changes_nothing() {
        $before = $this->points_discount()->get_name();

        foreach ( [ $this->create( 'active', str_repeat( 'a', 192 ) ), $this->rename_points_discount( str_repeat( 'a', 192 ) ) ] as $response ) {
            $this->assertSame( 400, $response->get_status() );
            $this->assertSame( 'The reward name can have up to 191 characters.', $response->get_data()['message'] );
        }

        $this->assertSame( $before, $this->points_discount()->get_name() );
    }

    /** @group P-49 */
    public function test_a_name_of_191_characters_is_saved_whole_and_a_pause_sends_none() {
        $emoji = str_repeat( '😀', 191 );

        $this->assertSame( $emoji, $this->create( 'active', $emoji )->get_data()['name'] );
        $this->assertSame( 200, $this->rename_points_discount( ' ' . str_repeat( 'ế', 191 ) . ' ' )->get_status() );

        $pause = new WP_REST_Request( 'PUT', '/yayloyalty/v1/rewards/' . $this->points_discount()->get_id() );
        $pause->set_body_params( [ 'status' => 'paused' ] );

        $this->assertSame( 200, rest_do_request( $pause )->get_status() );
        $this->assertSame( str_repeat( 'ế', 191 ), $this->points_discount()->get_name() );
    }

    private function points_discount(): Reward {
        return ( new RewardRepository() )->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
    }

    private function rename_points_discount( string $name ): \WP_REST_Response {
        $request = new WP_REST_Request( 'PUT', '/yayloyalty/v1/rewards/' . $this->points_discount()->get_id() );
        $request->set_body_params( [ 'name' => $name ] );

        return rest_do_request( $request );
    }

    private function create( string $status, string $name = '£5 off (copy)' ): \WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/rewards' );
        $request->set_body_params(
            [
                'type'        => 'fixed_coupon',
                'name'        => $name,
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
