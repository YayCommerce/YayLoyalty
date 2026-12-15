<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayLoyalty\Utils\Table;

/**
 * The customers export reads every matching id once, then their rows in that order.
 *
 * @group P-23
 */
final class CustomerExportRestControllerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		$user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		get_userdata( $user_id )->add_cap( Capabilities::VIEW );
		wp_set_current_user( $user_id );
	}

	public function test_the_ids_follow_the_filters_and_the_order() {
		$low  = $this->customer( 'P23 low', 1500 );
		$high = $this->customer( 'P23 high', 9000 );
		$this->customer( 'P23 out of range', 5 );
		$this->customer( 'Someone else', 2000 );

		$params = [
			'search'        => 'P23',
			'balance_range' => '1000-10000',
		];

		$this->assertSame( [ $high, $low ], $this->ids( $params ) );
		$this->assertSame( [ $low, $high ], $this->ids( $params + [ 'order' => 'asc' ] ) );
	}

	public function test_the_rows_match_the_list_and_keep_the_order_asked() {
		$first  = $this->customer( 'P23 first', 10 );
		$second = $this->customer( 'P23 second', 20 );
		$gone   = $this->customer( 'P23 gone', 30 );
		$GLOBALS['wpdb']->delete( Table::name( 'customers' ), [ 'user_id' => $gone ] );

		$rows = $this->rows( [ $first, $gone, $second ] )->get_data()['rows'];

		$list = new WP_REST_Request( 'GET', '/yayloyalty/v1/customers' );
		$list->set_query_params(
			[
				'search' => 'P23',
				'order'  => 'asc',
			]
		);
		$this->assertSame( [ $first, $second ], wp_list_pluck( $rows, 'user_id' ) );
		$this->assertSame( rest_do_request( $list )->get_data()['data'], $rows );
	}

	public function test_more_than_a_thousand_rows_at_once_is_refused() {
		$this->assertSame( 200, $this->rows( range( 1, 1000 ) )->get_status() );
		$this->assertSame( 400, $this->rows( range( 1, 1001 ) )->get_status() );
	}

	public function test_a_user_who_cannot_view_customers_gets_neither() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/yayloyalty/v1/customers/export' ) )->get_status() );
		$this->assertSame( 403, $this->rows( [ 1 ] )->get_status() );
	}

	/** @return int[] */
	private function ids( array $params ): array {
		$request = new WP_REST_Request( 'GET', '/yayloyalty/v1/customers/export' );
		$request->set_query_params( $params );

		return rest_do_request( $request )->get_data()['user_ids'];
	}

	private function rows( array $user_ids ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/export' );
		$request->set_body_params( [ 'user_ids' => $user_ids ] );

		return rest_do_request( $request );
	}

	private function customer( string $name, int $balance ): int {
		$user_id = self::factory()->user->create( [ 'display_name' => $name ] );
		$GLOBALS['wpdb']->replace(
			Table::name( 'customers' ),
			[
				'user_id' => $user_id,
				'balance' => $balance,
			]
		);

		return $user_id;
	}
}
