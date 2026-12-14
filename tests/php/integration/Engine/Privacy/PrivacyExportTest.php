<?php
namespace YayTests\Integration\Engine\Privacy;

use WP_UnitTestCase;
use YayLoyalty\Engine\Privacy\PersonalDataEraser;
use YayLoyalty\Engine\Privacy\PersonalDataExporter;
use YayLoyalty\Enums\ActivityEvent;
use YayLoyalty\Enums\ActorKind;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Models\CustomerMeta;
use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Pro\Enums\ReferralStatus;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerMetaRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\AnonymousId;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

/**
 * Tools › Export Personal Data lists the loyalty record in pages; Pro adds its fields and its referrals follow an erase.
 *
 * @group P-14
 */
final class PrivacyExportTest extends WP_UnitTestCase {

    private const EMAIL = 'export-me@example.test';

    /** @var int */
    private $user_id;

    public function set_up() {
        parent::set_up();
        wp_set_current_user( 1 );
        $this->user_id = self::factory()->user->create(
            [
                'role'       => 'customer',
                'user_email' => self::EMAIL,
            ]
        );
        ( new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() ) )->adjust( $this->user_id, 120, 'grant', 1 );
    }

    public function test_the_export_has_points_history_and_pro_fields() {
        global $wpdb;

        ( new CustomerRepository() )->set_birthday( $this->user_id, 4, 12 );
        $wpdb->insert( // phpcs:ignore WordPress.DB
            Table::name( 'redemptions' ),
            [
                'user_id'     => $this->user_id,
                'reward_id'   => 1,
                'points'      => 100,
                'value'       => '5.0000',
                'currency'    => 'USD',
                'coupon_code' => 'yl-export',
                'status'      => 'applied',
                'created_at'  => Dates::now(),
                'updated_at'  => Dates::now(),
            ]
        );

        $result = PersonalDataExporter::export( self::EMAIL, 1 );
        $groups = array_unique( array_column( $result['data'], 'group_id' ) );

        $this->assertTrue( $result['done'] );
        $this->assertContains( 'yayloyalty-points', $groups );
        $this->assertContains( 'yayloyalty-history', $groups );
        $this->assertContains( 'yayloyalty-activity', $groups );
        $this->assertContains( 'yayloyalty-redemptions', $groups );
        $this->assertSame( '120', $this->summary_value( $result, 'Points balance' ) );
        $this->assertSame( '0', $this->summary_value( $result, 'Pending points' ) );
        $this->assertSame( '04-12', $this->summary_value( $result, 'Birthday' ) );
    }

    /**
     * @group B-19
     */
    public function test_activity_rows_read_as_words_not_event_codes_or_json() {
        $order = wc_create_order( [ 'customer_id' => $this->user_id ] );
        ( new CustomerMetaRepository() )->insert(
            CustomerMeta::event(
                $this->user_id,
                ActivityEvent::EARNING_LIMITED,
                [
                    'trigger'   => 'purchase',
                    'evaluated' => 200,
                    'awarded'   => 50,
                    'held_back' => 150,
                    'order_id'  => $order->get_id(),
                ],
                ActorKind::AUTOMATIC,
                null,
                false,
                Dates::now()
            )
        );

        $result = PersonalDataExporter::export( self::EMAIL, 1 );
        $rows   = [];
        foreach ( $result['data'] as $item ) {
            if ( 'yayloyalty-activity' === $item['group_id'] ) {
                $fields                   = array_column( $item['data'], 'value', 'name' );
                $rows[ $fields['Event'] ] = $fields['Details'];
            }
        }

        $this->assertSame( '120 points', $rows['Membership started'] ?? null );
        $this->assertSame( '150 of 200 points held back · order #' . $order->get_order_number(), $rows['Earning limited'] ?? null );
    }

    public function test_without_the_pro_filter_the_export_has_no_pro_fields() {
        remove_all_filters( 'yayloyalty_privacy_export_fields' );

        $result = PersonalDataExporter::export( self::EMAIL, 1 );

        $this->assertSame( '120', $this->summary_value( $result, 'Points balance' ) );
        $this->assertNull( $this->summary_value( $result, 'Birthday' ) );
        $this->assertNull( $this->summary_value( $result, 'Referral code' ) );
    }

    public function test_five_thousand_rows_export_in_pages_of_100_and_erase_in_one_call() {
        $this->insert_history_rows( 4999 );

        $pages = 0;
        $rows  = 0;

        do {
            $result = PersonalDataExporter::export( self::EMAIL, ++$pages );
            $rows  += count( wp_list_filter( $result['data'], [ 'group_id' => 'yayloyalty-history' ] ) );
        } while ( ! $result['done'] && $pages < 60 );

        $this->assertSame( 50, $pages );
        $this->assertSame( 5000, $rows );
        $this->assertTrue( PersonalDataEraser::erase( self::EMAIL )['items_removed'] );
        $this->assertNull( ( new CustomerRepository() )->find_by_user_id( $this->user_id ) );
    }

    public function test_an_open_referral_naming_the_erased_customer_is_rejected_and_moved() {
        $friend_id = self::factory()->user->create( [ 'role' => 'customer' ] );
        $id        = ( new ReferralRepository() )->insert_pending( $this->user_id, $friend_id, 'PRIVREF1', [], Dates::offset( DAY_IN_SECONDS ) );

        PersonalDataEraser::erase( self::EMAIL );

        $referral = ( new ReferralRepository() )->find( $id );
        $this->assertSame( ReferralStatus::REJECTED, $referral->get_status() );
        $this->assertSame( ReferralRejectReason::ERASED, $referral->to_array()['reject_reason'] );
        $this->assertTrue( AnonymousId::is_anonymous( $referral->get_advocate_user_id() ) );
    }

    public function test_the_referrals_list_hides_a_referral_only_once_both_sides_are_erased() {
        $friend_email = 'export-friend@example.test';
        $friend_id    = self::factory()->user->create(
            [
                'role'       => 'customer',
                'user_email' => $friend_email,
            ]
        );
        ( new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() ) )->adjust( $friend_id, 10, 'grant', 1 );
        ( new ReferralRepository() )->insert_pending( $this->user_id, $friend_id, 'PRIVREF2', [], Dates::offset( DAY_IN_SECONDS ) );

        $listed = static function (): array {
            $envelope = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/yayloyalty/v1/referrals' ) )->get_data();

            return [ count( $envelope['data'] ), $envelope['totalItems'] ];
        };

        PersonalDataEraser::erase( self::EMAIL );
        $this->assertSame( [ 1, 1 ], $listed() );

        PersonalDataEraser::erase( $friend_email );
        $this->assertSame( [ 0, 0 ], $listed() );
        $this->assertSame( [], ( new \YayLoyalty\Pro\Repositories\ReferralListRepository() )->count_by_status() );
    }

    /** @return string|null The summary field's value, or null when the export has no such field. */
    private function summary_value( array $result, string $name ): ?string {
        foreach ( wp_list_filter( $result['data'], [ 'group_id' => 'yayloyalty-points' ] ) as $item ) {
            foreach ( $item['data'] as $field ) {
                if ( $name === $field['name'] ) {
                    return $field['value'];
                }
            }
        }

        return null;
    }

    private function insert_history_rows( int $count ): void {
        global $wpdb;

        $values = [];
        $now    = Dates::now();

        for ( $i = 0; $i < $count; $i++ ) {
            $values[] = $wpdb->prepare( '(%d, 1, 121, %s, %s, %s)', $this->user_id, LedgerType::ADJUST, LedgerSource::MANUAL, $now );
        }

        foreach ( array_chunk( $values, 500 ) as $chunk ) {
            $wpdb->query( 'INSERT INTO `' . esc_sql( Table::name( 'ledger' ) ) . '` (user_id, points, balance_after, type, source, created_at) VALUES ' . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB
        }
    }
}
