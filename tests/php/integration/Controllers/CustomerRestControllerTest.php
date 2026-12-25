<?php
namespace YayTests\Integration\Controllers;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Access\Capabilities;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Emails\Emails;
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
