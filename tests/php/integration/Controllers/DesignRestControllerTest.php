<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Whoever may open Settings › Design sees its preview; only a settings manager may save.
 *
 * @group B-11
 */
final class DesignRestControllerTest extends WP_UnitTestCase {

	public function test_a_viewer_can_preview_the_design_but_not_save_it() {
		$user = self::factory()->user->create_and_get( [ 'role' => 'subscriber' ] );
		$user->add_cap( 'yayloyalty_view' );
		wp_set_current_user( $user->ID );

		$this->assertSame( 200, $this->post( '/design/preview', [ 'design' => [ 'position' => 'bottom_left' ] ] ) );
		$this->assertSame( 403, $this->post( '/design', [ 'position' => 'bottom_left' ] ) );
	}

	/** @param array<string, mixed> $body */
	private function post( string $route, array $body ): int {
		$request = new WP_REST_Request( 'POST', '/yayloyalty/v1' . $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );

		return rest_do_request( $request )->get_status();
	}
}
