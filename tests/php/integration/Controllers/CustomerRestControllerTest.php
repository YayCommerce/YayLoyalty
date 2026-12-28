<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Enums\ActivityEvent;
use YayLoyalty\Repositories\LedgerRepository;

/**
 * Admin email sends after a committed write: queued, so a mailer fatal can't fail a request whose row is written.
 *
 * @group B-5
 */
final class CustomerRestControllerTest extends WP_UnitTestCase {

    /** @var int */
    protected $customer_id;

    public function set_up() {
        parent::set_up();

        $this->customer_id = self::factory()->user->create( [ 'role' => 'customer' ] );
        $admin_id          = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        get_userdata( $admin_id )->add_cap( Capabilities::MANAGE_POINTS );
        wp_set_current_user( $admin_id );
    }

    public function test_adjust_with_notify_queues_the_points_adjusted_email_instead_of_sending_it() {
        $fired_before = did_action( Emails::POINTS_ADJUSTED_ACTION );

        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/' . $this->customer_id . '/adjust' );
        $request->set_body_params(
            [
                'points' => 500,
                'note'   => 'Goodwill',
                'notify' => true,
            ]
        );
        $response = rest_do_request( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $fired_before, did_action( Emails::POINTS_ADJUSTED_ACTION ) );
        $this->assertSame( 1, $this->pending( Emails::POINTS_ADJUSTED_ACTION, (int) $response->get_data()['id'] ) );
    }

    /** @group P-40 */
    public function test_repeating_a_run_id_answers_with_the_saved_row_and_queues_one_email() {
        $first  = $this->adjust_with_notify( [ 'run_id' => 777 ] );
        $second = $this->adjust_with_notify( [ 'run_id' => 777 ] );

        $this->assertSame( 200, $second->get_status() );
        $this->assertSame( $first->get_data()['id'], $second->get_data()['id'] );
        $this->assertSame( 1, $this->pending( Emails::POINTS_ADJUSTED_ACTION, (int) $first->get_data()['id'] ) );
    }

    /** @group P-40 */
    public function test_adjusting_twice_without_a_run_id_writes_two_rows() {
        $first  = $this->adjust_with_notify( [] );
        $second = $this->adjust_with_notify( [] );

        $this->assertNotSame( $first->get_data()['id'], $second->get_data()['id'] );
        $this->assertSame( 500, $second->get_data()['balance_after'] - $first->get_data()['balance_after'] );
    }

    public function test_a_grant_queues_the_points_earned_email_instead_of_sending_it() {
        $entry        = ( new LedgerRepository() )->find( (int) $this->adjust_without_notify() );
        $fired_before = did_action( Emails::POINTS_EARNED_ACTION );

        Emails::relay_grant( $entry );

        $this->assertSame( $fired_before, did_action( Emails::POINTS_EARNED_ACTION ) );
        $this->assertSame( 1, $this->pending( Emails::POINTS_EARNED_ACTION, (int) $entry->get_id() ) );
    }

    /**
     * @group P-46
     * @dataProvider points_over_the_limit
     */
    public function test_points_over_nine_digits_are_refused_and_nothing_is_written( string $points ) {
        $before   = $this->ledger_points();
        $response = $this->adjust_raw( $points );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( $before, $this->ledger_points() );
    }

    /** @return array<string, array{string}> Raw JSON numbers; the last one casts to 4096. */
    public function points_over_the_limit(): array {
        return [
            'one over the limit'         => [ '1000000000' ],
            'one under the lowest'       => [ '-1000000000' ],
            'wraps to a negative'        => [ '15000000000000000000' ],
            'wraps to a positive'        => [ '-15000000000000000000' ],
            'wraps to an ordinary value' => [ '18446744073709555712' ],
        ];
    }

    /** @group P-46 */
    public function test_nine_digit_points_are_saved_in_both_directions() {
        $before  = $this->ledger_points();
        $balance = array_sum( $before );
        $added   = $this->adjust_raw( '999999999' );
        $removed = $this->adjust_raw( '-999999999' );

        $this->assertSame( 200, $added->get_status() );
        $this->assertSame( $balance + 999999999, $added->get_data()['balance_after'] );
        $this->assertSame( 200, $removed->get_status() );
        $this->assertSame( $balance, $removed->get_data()['balance_after'] );
        $this->assertSame( array_merge( $before, [ 999999999, -999999999 ] ), $this->ledger_points() );
    }

    /** @group P-49 */
    public function test_a_reason_over_the_limit_is_refused_with_its_limit_and_writes_nothing() {
        $before   = $this->ledger_points();
        $response = $this->adjust( [ 'note' => str_repeat( 'a', 501 ) ] );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'The reason can have up to 500 characters.', $response->get_data()['message'] );
        $this->assertSame( $before, $this->ledger_points() );
    }

    /**
     * @group P-49
     * @dataProvider reasons_at_the_limit
     */
    public function test_a_reason_of_500_characters_is_saved_whole( string $typed, string $stored ) {
        $response = $this->adjust( [ 'note' => $typed ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( $stored, ( new LedgerRepository() )->find( (int) $response->get_data()['id'] )->get_note() );

        wp_get_current_user()->add_cap( Capabilities::VIEW );
        $activity = rest_do_request( new WP_REST_Request( 'GET', '/yayloyalty/v1/customers/' . $this->customer_id . '/activity' ) )->get_data()['data'];
        $adjusted = array_values( array_filter( $activity, static fn( array $row ): bool => ActivityEvent::POINTS_ADJUSTED === $row['event_type'] ) );

        $this->assertSame( $stored, $adjusted[0]['data']['note'] );
    }

    /** @return array<string, array{string, string}> The typed reason and the stored one. */
    public function reasons_at_the_limit(): array {
        return [
            'plain'         => [ str_repeat( 'a', 500 ), str_repeat( 'a', 500 ) ],
            'Vietnamese'    => [ str_repeat( 'ế', 500 ), str_repeat( 'ế', 500 ) ],
            'emoji'         => [ str_repeat( '😀', 500 ), str_repeat( '😀', 500 ) ],
            'blank lines'   => [ str_repeat( 'a', 240 ) . "\n\n\n\n" . str_repeat( 'a', 259 ), str_repeat( 'a', 240 ) . ' ' . str_repeat( 'a', 259 ) ],
            'spaces around' => [ '  ' . str_repeat( 'a', 500 ) . '  ', str_repeat( 'a', 500 ) ],
        ];
    }

    private function adjust( array $params ): \WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/' . $this->customer_id . '/adjust' );
        $request->set_body_params( $params + [ 'points' => 25 ] );

        return rest_do_request( $request );
    }

    /** Sends $points as the raw JSON number a client would, since PHP can't hold one this large. */
    private function adjust_raw( string $points ): \WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/' . $this->customer_id . '/adjust' );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( '{"points":' . $points . ',"note":"Correction"}' );

        return rest_do_request( $request );
    }

    /** @return int[] */
    private function ledger_points(): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT points FROM {$wpdb->prefix}yayloyalty_ledger WHERE user_id = %d ORDER BY id", $this->customer_id ) ) );
    }

    private function adjust_with_notify( array $extra ): \WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/' . $this->customer_id . '/adjust' );
        $request->set_body_params(
            [
                'points' => 500,
                'note'   => 'Goodwill',
                'notify' => true,
            ] + $extra
        );

        return rest_do_request( $request );
    }

    /** @return mixed The new ledger row's id. */
    private function adjust_without_notify() {
        $request = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/' . $this->customer_id . '/adjust' );
        $request->set_body_params(
            [
                'points' => 100,
                'note'   => 'Correction',
            ]
        );

        return rest_do_request( $request )->get_data()['id'];
    }

    private function pending( string $hook, int $entry_id ): int {
        return count(
            as_get_scheduled_actions(
                [
                    'hook'   => EmailQueue::SEND_ACTION,
                    'args'   => [ $hook, $entry_id ],
                    'status' => \ActionScheduler_Store::STATUS_PENDING,
                ],
                'ids'
            )
        );
    }
}
