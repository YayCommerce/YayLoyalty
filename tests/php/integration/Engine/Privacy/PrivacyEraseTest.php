<?php
namespace YayTests\Integration\Engine\Privacy;

use WP_REST_Request;
use WP_UnitTestCase;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Privacy\PersonalDataEraser;
use YayLoyalty\Enums\ActivityEvent;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerMetaRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\DashboardRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\AnonymousId;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

/**
 * Tools › Erase Personal Data moves the record to an anonymous id: totals stay, the account starts over,
 * and pre-erase orders stay with the erased record.
 *
 * @group P-14
 */
final class PrivacyEraseTest extends WP_UnitTestCase {

    private const EMAIL = 'erase-me@example.test';

    /** @var int */
    private $user_id;

    /** @var LedgerService */
    private $ledger;

    public function set_up() {
        parent::set_up();
        wp_set_current_user( 1 );
        $this->user_id = self::factory()->user->create(
            [
                'role'       => 'customer',
                'user_email' => self::EMAIL,
            ]
        );
        $this->ledger  = new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() );
    }

    public function test_erasing_keeps_store_totals_and_leaves_no_row_or_key_on_the_old_id() {
        $this->ledger->adjust( $this->user_id, 300, 'Called about Jane Doe', 1, true, 'Thanks Jane' );
        $this->ledger->adjust( $this->user_id, -20, 'Jane asked to undo one', 1 );
        ( new CustomerRepository() )->set_birthday( $this->user_id, 4, 12 );
        $this->insert_redemption( $this->user_id );
        $totals = $this->totals();

        $result = PersonalDataEraser::erase( self::EMAIL );

        $this->assertTrue( $result['items_removed'] );
        $this->assertSame( [], $result['messages'] );
        $this->assertSame( $totals, $this->totals() );

        foreach ( [ 'customers', 'ledger', 'lots', 'redemptions', 'customer_meta' ] as $slug ) {
            $this->assertSame( 0, $this->count_rows( $slug, 'user_id = %d', $this->user_id ), $slug );
        }

        $this->assertSame( 0, $this->count_rows( 'ledger', 'idempotency_key LIKE %s', '%:' . $this->user_id . ':%' ) );

        $anonymous = $this->anonymous_customer();
        $this->assertSame( 280, $anonymous->get_balance() );
        $this->assertSame( 0, $this->count_rows( 'customer_meta', 'meta_value LIKE %s', '%Jane%' ) );
        $this->assertNull( $anonymous->get_birthday_month() );
        $this->assertSame( 0, $this->count_rows( 'ledger', 'user_id = %d AND ( note IS NOT NULL OR customer_note IS NOT NULL )', $anonymous->get_user_id() ) );
    }

    public function test_the_erased_record_reads_as_erased_customer_and_the_account_starts_over() {
        $customers = new CustomerRepository();
        $this->ledger->adjust( $this->user_id, 50, 'grant', 1 );
        $old_code = $customers->assign_referral_code( $this->user_id );
        $customers->update( $this->user_id, [ 'joined_at' => '2020-01-01 00:00:00' ], [ '%s' ] );

        PersonalDataEraser::erase( self::EMAIL );
        $anonymous_id = $this->anonymous_customer()->get_user_id();

        $response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/yayloyalty/v1/customers/' . $anonymous_id ) );
        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( AnonymousId::label(), $response->get_data()['name'] );
        $this->assertSame( '', $response->get_data()['email'] );
        $this->assertTrue( $response->get_data()['erased'] );

        $this->assertNull( $customers->find_by_user_id( $this->user_id ) );
        $this->assertNull( $customers->find_user_by_referral_code( $old_code ) );

        $this->ledger->adjust( $this->user_id, 10, 'after', 1 );
        $this->assertSame( 10, $customers->find_by_user_id( $this->user_id )->get_balance() );
        $this->assertNotSame( '2020-01-01 00:00:00', $customers->find_by_user_id( $this->user_id )->get_joined_at() );
        $this->assertNotSame( $old_code, $customers->assign_referral_code( $this->user_id ) );
    }

    public function test_the_customers_list_hides_erased_records_and_their_points_cannot_be_adjusted() {
        $this->ledger->adjust( $this->user_id, 50, 'grant', 1 );
        $members_before = ( new DashboardRepository() )->count_members( Dates::offset( DAY_IN_SECONDS ) );
        PersonalDataEraser::erase( self::EMAIL );
        $anonymous_id = $this->anonymous_customer()->get_user_id();

        $listed = function ( array $params ) {
            $request = new WP_REST_Request( 'GET', '/yayloyalty/v1/customers' );
            $request->set_query_params( $params + [ 'per_page' => 100 ] );

            return array_column( rest_get_server()->dispatch( $request )->get_data()['data'], 'erased', 'user_id' );
        };

        $this->assertArrayNotHasKey( $anonymous_id, $listed( [] ) );
        $this->assertTrue( $listed( [ 'erased' => 'show' ] )[ $anonymous_id ] );
        $this->assertSame( $members_before - 1, ( new DashboardRepository() )->count_members( Dates::offset( DAY_IN_SECONDS ) ) );

        $adjust = new WP_REST_Request( 'POST', '/yayloyalty/v1/customers/' . $anonymous_id . '/adjust' );
        $adjust->set_body_params(
            [
                'points' => 10,
                'note'   => 'try',
            ]
        );
        $this->assertSame( 400, rest_get_server()->dispatch( $adjust )->get_status() );
        $this->assertSame( 50, $this->balance( $anonymous_id ) );
    }

    public function test_a_pre_erase_order_stays_with_the_erased_record() {
        $refunded = $this->order( 'completed' );
        $later    = $this->order( 'on-hold' );
        $this->assertGreaterThan( 0, $this->balance( $this->user_id ) );

        PersonalDataEraser::erase( self::EMAIL );
        $anonymous_id = $this->anonymous_customer()->get_user_id();
        $this->ledger->adjust( $this->user_id, 25, 'new record', 1 );
        $anonymous_before = $this->balance( $anonymous_id );

        wc_create_refund(
            [
                'order_id'   => $refunded,
                'amount'     => wc_get_order( $refunded )->get_total(),
                'line_items' => [],
            ]
        );
        wc_get_order( $later )->update_status( 'completed' );

        $this->assertLessThan( $anonymous_before, $this->balance( $anonymous_id ) );
        $this->assertSame( 25, $this->balance( $this->user_id ) );
        $this->assertSame( 0, ( new CustomerRepository() )->find_by_user_id( $this->user_id )->get_pending_points() );
        $this->assertSame( [], ( new LedgerRepository() )->earn_rows_for_order( $later ) );
        $this->assertFalse( EarningService::is_missing_points( wc_get_order( $later ), new LedgerRepository() ) );
    }

    public function test_a_review_written_before_the_erase_never_earns_into_the_new_record() {
        ( new CampaignRepository() )->insert( new Campaign( null, 'Review', 'privacy-review', CampaignTrigger::REVIEW, Status::ACTIVE, 0, Campaign::default_config( CampaignTrigger::REVIEW ), [], null, null ) );
        $review = function ( int $ago ): int {
            $product = new \WC_Product_Simple();
            $product->set_regular_price( '10' );
            $product->save();
            $id = (int) wp_insert_comment(
                [
                    'comment_post_ID'  => $product->get_id(),
                    'user_id'          => $this->user_id,
                    'comment_type'     => 'review',
                    'comment_content'  => 'Good',
                    'comment_approved' => 0,
                    'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - $ago ),
                ]
            );
            update_comment_meta( $id, 'verified', 1 );
            wp_set_comment_status( $id, 'approve' );

            return $id;
        };

        $old = $review( HOUR_IN_SECONDS );
        $this->assertGreaterThan( 0, $this->balance( $this->user_id ) );
        PersonalDataEraser::erase( self::EMAIL );

        wp_set_comment_status( $old, 'hold' );
        wp_set_comment_status( $old, 'approve' );
        $this->assertSame( 0, $this->balance( $this->user_id ) );

        $review( -MINUTE_IN_SECONDS );
        $this->assertGreaterThan( 0, $this->balance( $this->user_id ) );
    }

    public function test_a_deleted_accounts_email_matches_in_any_case() {
        $this->ledger->adjust( $this->user_id, 40, 'grant', 1 );
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $this->user_id );

        $this->assertSame( [ $this->user_id ], ( new CustomerMetaRepository() )->user_ids_by_deleted_email( strtoupper( self::EMAIL ) ) );
    }

    public function test_erasing_a_deleted_accounts_email_blanks_its_snapshot() {
        $this->ledger->adjust( $this->user_id, 40, 'grant', 1 );
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $this->user_id );

        $this->assertTrue( PersonalDataEraser::erase( self::EMAIL )['items_removed'] );

        $snapshot = ( new CustomerMetaRepository() )->latest( $this->anonymous_customer()->get_user_id(), ActivityEvent::ACCOUNT_DELETED );
        $this->assertNotNull( $snapshot );
        $this->assertSame( '', $snapshot->get_data()['email'] );
        $this->assertSame( '', $snapshot->get_data()['display_name'] );
        $this->assertSame( [], ( new CustomerMetaRepository() )->user_ids_by_deleted_email( self::EMAIL ) );
    }

    public function test_a_second_erase_or_an_unknown_email_changes_nothing() {
        $this->ledger->adjust( $this->user_id, 40, 'grant', 1 );
        PersonalDataEraser::erase( self::EMAIL );

        foreach ( [ self::EMAIL, 'nobody@example.test' ] as $email ) {
            $result = PersonalDataEraser::erase( $email );

            $this->assertFalse( $result['items_removed'], $email );
            $this->assertSame( [], $result['messages'], $email );
            $this->assertTrue( $result['done'], $email );
        }
    }

    /** @return array<string, int> */
    private function totals(): array {
        $dashboard = new DashboardRepository();
        $from      = '2000-01-01 00:00:00';
        $to        = Dates::offset( DAY_IN_SECONDS );

        return [
            'net'       => $dashboard->net_balance(),
            'liability' => $dashboard->liability_points(),
            'issued'    => $dashboard->sum_issued( $from, $to ),
            'redeemed'  => $dashboard->sum_redeemed( $from, $to ),
        ];
    }

    private function anonymous_customer(): \YayLoyalty\Models\Customer {
        global $wpdb;

        $id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(user_id) FROM `' . esc_sql( Table::name( 'customers' ) ) . '` WHERE user_id >= %d', AnonymousId::BASE ) ); // phpcs:ignore WordPress.DB
        $this->assertTrue( AnonymousId::is_anonymous( $id ) );

        return ( new CustomerRepository() )->find_by_user_id( $id );
    }

    private function balance( int $user_id ): int {
        $customer = ( new CustomerRepository() )->find_by_user_id( $user_id );

        return null === $customer ? 0 : $customer->get_balance();
    }

    /** @param int|string $value */
    private function count_rows( string $slug, string $where, $value ): int {
        global $wpdb;

        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . esc_sql( Table::name( $slug ) ) . '` WHERE ' . $where, $value ) ); // phpcs:ignore WordPress.DB
    }

    private function insert_redemption( int $user_id ): void {
        global $wpdb;

        $wpdb->insert( // phpcs:ignore WordPress.DB
            Table::name( 'redemptions' ),
            [
                'user_id'     => $user_id,
                'reward_id'   => 1,
                'points'      => 100,
                'value'       => '5.0000',
                'currency'    => 'USD',
                'coupon_code' => 'yl-test',
                'status'      => 'applied',
                'created_at'  => Dates::now(),
                'updated_at'  => Dates::now(),
            ]
        );
    }

    /** An order placed an hour before the erase, then set to $status. */
    private function order( string $status ): int {
        $product = new \WC_Product_Simple();
        $product->set_regular_price( '100' );
        $product->save();

        $order = wc_create_order( [ 'customer_id' => $this->user_id ] );
        $order->add_product( $product, 1 );
        $order->set_billing_email( self::EMAIL );
        $order->calculate_totals();
        $order->set_date_created( time() - HOUR_IN_SECONDS );
        $order->save();
        $order->update_status( $status );

        return (int) $order->get_id();
    }
}
