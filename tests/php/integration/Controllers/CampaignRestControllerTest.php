<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayLoyalty\Repositories\CampaignRepository;

/**
 * The campaign routes store a name as plain text; RewardRestControllerTest covers the cleaner's cases.
 *
 * @group P-31
 */
final class CampaignRestControllerTest extends WP_UnitTestCase {

    private const TYPED = '<b>Tom & Jerry\'s</b> <img src=x onerror=alert(1)> "deal" < 50';

    private const STORED = 'Tom & Jerry\'s "deal" < 50';

    public function set_up() {
        parent::set_up();

        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        get_userdata( $user_id )->add_cap( Capabilities::MANAGE_CAMPAIGNS );
        wp_set_current_user( $user_id );
    }

    public function test_a_created_campaign_stores_its_name_as_plain_text() {
        $response = $this->create( self::TYPED );

        $this->assertLessThan( 300, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
        $this->assertSame( self::STORED, $response->get_data()['name'] );
        $this->assertSame( self::STORED, $this->stored_name( (int) $response->get_data()['id'] ) );
    }

    public function test_a_renamed_campaign_stores_its_name_as_plain_text() {
        $id = (int) $this->create( 'Signup' )->get_data()['id'];

        $this->assertSame( 200, $this->rename( $id, self::TYPED )->get_status() );
        $this->assertSame( self::STORED, $this->stored_name( $id ) );
    }

    public function test_a_name_of_only_tags_is_refused_and_changes_nothing() {
        $id = (int) $this->create( 'Signup' )->get_data()['id'];

        $this->assertSame( 400, $this->create( '<b></b>' )->get_status() );
        $this->assertSame( 400, $this->rename( $id, '<b></b>' )->get_status() );
        $this->assertSame( 'Signup', $this->stored_name( $id ) );
    }

    /** @group P-49 */
    public function test_a_name_over_the_limit_is_refused_with_its_limit_and_changes_nothing() {
        $id = (int) $this->create( 'Signup' )->get_data()['id'];

        foreach ( [ $this->create( str_repeat( 'a', 192 ) ), $this->rename( $id, str_repeat( 'a', 192 ) ) ] as $response ) {
            $this->assertSame( 400, $response->get_status() );
            $this->assertSame( 'The campaign name can have up to 191 characters.', $response->get_data()['message'] );
        }

        $this->assertSame( 'Signup', $this->stored_name( $id ) );
    }

    /** @group P-49 */
    public function test_a_name_of_191_characters_is_saved_whole_and_a_pause_sends_none() {
        $emoji = str_repeat( '😀', 191 );
        $id    = (int) $this->create( $emoji )->get_data()['id'];

        $this->assertSame( $emoji, $this->stored_name( $id ) );
        $this->assertSame( 200, $this->rename( $id, ' ' . str_repeat( 'ế', 191 ) . ' ' )->get_status() );
        $this->assertSame( str_repeat( 'ế', 191 ), $this->stored_name( $id ) );

        $pause = new WP_REST_Request( 'PUT', '/yayloyalty/v1/campaigns/' . $id );
        $pause->set_body_params( [ 'status' => 'paused' ] );

        $this->assertSame( 200, rest_do_request( $pause )->get_status() );
        $this->assertSame( str_repeat( 'ế', 191 ), $this->stored_name( $id ) );
    }

    private function stored_name( int $id ): string {
        return ( new CampaignRepository() )->find_campaign( $id )->get_name();
    }

    private function create( string $name ): \WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/campaigns' );
        $request->set_body_params(
            [
                'trigger' => 'signup',
                'name'    => $name,
                'config'  => [ 'points' => 100 ],
            ]
        );

        return rest_do_request( $request );
    }

    private function rename( int $id, string $name ): \WP_REST_Response {
        $request = new WP_REST_Request( 'PUT', '/yayloyalty/v1/campaigns/' . $id );
        $request->set_body_params( [ 'name' => $name ] );

        return rest_do_request( $request );
    }
}
