<?php
namespace YayTests\Integration\Pro\Tiers;

use Automattic\WooCommerce\Internal\Logging\RemoteLogger;
use WP_UnitTestCase;
use YayLoyalty\Engine\Privacy\PersonalDataEraser;
use YayLoyalty\Enums\ActivityEvent;
use YayLoyalty\Enums\TierMode;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\CustomerMeta;
use YayLoyalty\Models\Tier;
use YayLoyalty\Pro\Services\TierEvaluator;
use YayLoyalty\Pro\Services\TierRunner;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerMetaRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\AnonymousId;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

/**
 * The daily tier run clears customers whose account is gone, so they never hide the real ones behind them (R-41).
 * Silver from 100 points, Gold from 1 000; the real customer holds Gold with 150 points.
 *
 * @group P-34
 */
final class TierRunnerTest extends WP_UnitTestCase {

    private const GONE_ID = 500000;

    /** @var int */
    private $silver;

    /** @var int */
    private $gold;

    /** @var CustomerRepository */
    private $customers;

    /** @var string[] */
    private $log = [];

    public function set_up() {
        parent::set_up();
        wp_set_current_user( 1 );

        $this->customers = new CustomerRepository();
        $tiers           = new TierRepository();

        foreach ( $tiers->live() as $tier ) {
            $tiers->soft_delete( (int) $tier->get_id(), Dates::now() );
        }

        $this->silver = $this->tier( 'Silver', 100 );
        $this->gold   = $this->tier( 'Gold', 1000 );
        $tiers->rerank();

        add_filter(
            'woocommerce_logger_log_message',
            function ( $message, $level, $context, $handler ) {
                // WooCommerce asks once per handler, and its remote logger is a second one.
                if ( ! $handler instanceof RemoteLogger && 0 === strpos( (string) $message, 'TierEvaluator: cleared' ) ) {
                    $this->log[] = $message;
                }

                return $message;
            },
            10,
            4
        );
    }

    /** @dataProvider hold_modes */
    public function test_gone_customers_with_an_ended_hold_do_not_block_a_real_one( string $mode ) {
        $this->mode( $mode );
        $this->gone( TierRunner::BATCH_SIZE, $this->held( -3 * DAY_IN_SECONDS ) );
        $real = $this->real( $this->held( -2 * DAY_IN_SECONDS ) );
        $this->assertNotContains( $real, $this->customers->hold_ended_user_ids( Dates::now(), TierRunner::BATCH_SIZE ) );

        $this->assertSame( 1, $this->run_and_count_queued() );
        $this->assertSame( 0, $this->gone_with_a_tier() );
        $this->assertCount( TierRunner::BATCH_SIZE, $this->log );
        $this->assertSame( $this->gold, $this->customers->find_by_user_id( $real )->get_tier_id() );

        $this->assertSame( 0, $this->run_and_count_queued() );
        $this->assertSame( $this->silver, $this->customers->find_by_user_id( $real )->get_tier_id() );
        $this->assertSame( [ 'hold_end' ], $this->change_reasons( $real ) );
        $this->assertCount( TierRunner::BATCH_SIZE, $this->log );
    }

    public function hold_modes(): array {
        return [
            'rolling'  => [ TierMode::ROLLING ],
            'calendar' => [ TierMode::CALENDAR ],
        ];
    }

    /** @dataProvider floor_modes */
    public function test_gone_customers_with_an_ended_floor_do_not_block_a_real_one( string $mode ) {
        $this->mode( $mode );
        $this->gone( TierRunner::BATCH_SIZE, $this->floored( -DAY_IN_SECONDS ) );
        $real = $this->real( $this->floored( -DAY_IN_SECONDS ), self::GONE_ID + 1000 );
        $this->assertNotContains( $real, $this->customers->floor_ended_user_ids( Dates::now(), TierRunner::BATCH_SIZE ) );

        $this->assertSame( 1, $this->run_and_count_queued() );
        $this->assertSame( 0, $this->gone_with_a_tier() );

        $this->assertSame( 0, $this->run_and_count_queued() );
        $this->assertSame( $this->silver, $this->customers->find_by_user_id( $real )->get_tier_id() );
        $this->assertSame( [ 'manual_end' ], $this->change_reasons( $real ) );
    }

    public function floor_modes(): array {
        return [
            'rolling'  => [ TierMode::ROLLING ],
            'lifetime' => [ TierMode::LIFETIME ],
        ];
    }

    public function test_a_calendar_hold_ending_this_second_waits_for_the_next_run() {
        $this->mode( TierMode::CALENDAR );
        $this->gone( 1, [] );

        do {
            $now = Dates::now();
            $this->customers->set_tier_state( self::GONE_ID, $this->held( 0 ) );
            ( new TierRunner() )->run();
        } while ( Dates::now() !== $now );

        $this->assertSame( $this->gold, $this->customers->find_by_user_id( self::GONE_ID )->get_tier_id() );
    }

    public function test_an_erased_customer_keeps_points_and_loses_the_tier_silently() {
        $this->mode( TierMode::ROLLING );
        $user = $this->real( $this->held( -DAY_IN_SECONDS ) + $this->floored( DAY_IN_SECONDS ) );
        PersonalDataEraser::erase( get_userdata( $user )->user_email );
        $erased = $this->customers->user_ids_after( AnonymousId::BASE - 1, 1 )[0];
        $rows   = ( new CustomerMetaRepository() )->count_all();
        $fired  = did_action( 'yayloyalty_tier_changed' );

        ( new TierRunner() )->run();

        $this->assert_cleared( $erased );
        $this->assertSame( 150, $this->customers->find_by_user_id( $erased )->get_balance() );
        $this->assertSame( $rows, ( new CustomerMetaRepository() )->count_all() );
        $this->assertSame( $fired, did_action( 'yayloyalty_tier_changed' ) );
    }

    /** @dataProvider failed_lookups */
    public function test_a_failed_account_lookup_never_clears_a_real_customer( int $failures ) {
        global $wpdb;
        $this->mode( TierMode::ROLLING );
        $real = $this->real( $this->held( -DAY_IN_SECONDS ) );
        clean_user_cache( $real );
        $break = static function ( $sql ) use ( &$failures ) {
            global $wpdb;

            return 0 === strpos( $sql, "SELECT * FROM {$wpdb->users} WHERE ID" ) && $failures-- > 0 ? 'SELECT broken FROM nowhere' : $sql;
        };
        add_filter( 'query', $break );
        $suppress = $wpdb->suppress_errors( true );

        ( new TierRunner() )->run();

        $wpdb->suppress_errors( $suppress );
        remove_filter( 'query', $break );
        $this->assertLessThanOrEqual( 0, $failures );
        $this->assertSame( $this->gold, $this->customers->find_by_user_id( $real )->get_tier_id() );
        $this->assertSame( [], $this->log );

        ( new TierRunner() )->run();
        $this->assertSame( $this->silver, $this->customers->find_by_user_id( $real )->get_tier_id() );
    }

    public function failed_lookups(): array {
        return [
            'one query'    => [ 1 ],
            'both queries' => [ 2 ],
        ];
    }

    /** @dataProvider one_ended */
    public function test_either_end_clears_everything_and_logs_the_old_values( int $hold_offset, int $floor_offset ) {
        $this->mode( TierMode::ROLLING );
        $state = $this->held( $hold_offset ) + $this->floored( $floor_offset );
        $this->gone( 1, $state + [ 'tier_progress_value' => '42' ] );
        $before = Dates::now();

        ( new TierRunner() )->run();

        $this->assert_cleared( self::GONE_ID );
        $customer = $this->customers->find_by_user_id( self::GONE_ID );
        $this->assertNull( $customer->get_tier_achieved_at() );
        $this->assertGreaterThanOrEqual( $before, $customer->get_tier_evaluated_at() );
        $this->assertSame( 42, (int) $customer->get_tier_progress_value() );

        $this->assertCount( 1, $this->log );
        $this->assertStringContainsString( 'user #' . self::GONE_ID . ',', $this->log[0] );
        $logged = json_decode( substr( $this->log[0], (int) strpos( $this->log[0], '{' ) ), true );
        $this->assertEquals( $state, $logged );
    }

    public function one_ended(): array {
        return [
            'the hold'  => [ -DAY_IN_SECONDS, DAY_IN_SECONDS ],
            'the floor' => [ DAY_IN_SECONDS, -DAY_IN_SECONDS ],
        ];
    }

    public function test_the_daily_step_leaves_a_running_floor_and_staff_can_still_remove_it() {
        $this->mode( TierMode::LIFETIME );
        $this->gone( 1, $this->floored( DAY_IN_SECONDS ) );
        $real      = $this->real( $this->floored( DAY_IN_SECONDS ) );
        $evaluator = TierEvaluator::build();

        $evaluator->clear_floor( self::GONE_ID, null );
        $evaluator->clear_floor( $real, null );
        $this->assertSame( $this->gold, $this->customers->find_by_user_id( self::GONE_ID )->get_tier_manual_id() );
        $this->assertSame( $this->gold, $this->customers->find_by_user_id( $real )->get_tier_manual_id() );

        $evaluator->clear_floor( $real, 1 );
        $this->assertNull( $this->customers->find_by_user_id( $real )->get_tier_manual_id() );
        $this->assertSame( $this->silver, $this->customers->find_by_user_id( $real )->get_tier_id() );
    }

    public function test_gone_customers_with_nothing_ended_are_left_alone() {
        $this->mode( TierMode::ROLLING );
        $this->gone( 1, $this->held( DAY_IN_SECONDS ) );
        ( new TierRunner() )->run();
        $this->assertSame( $this->gold, $this->customers->find_by_user_id( self::GONE_ID )->get_tier_id() );

        $this->mode( TierMode::LIFETIME );
        $this->customers->set_tier_state( self::GONE_ID, $this->held( -DAY_IN_SECONDS ) );
        ( new TierRunner() )->run();
        $this->assertSame( $this->gold, $this->customers->find_by_user_id( self::GONE_ID )->get_tier_id() );

        $this->customers->set_tier_state( self::GONE_ID, $this->floored( -DAY_IN_SECONDS ) );
        TierEvaluator::build()->clear_floor( self::GONE_ID, 1 );
        $this->assertSame( $this->gold, $this->customers->find_by_user_id( self::GONE_ID )->get_tier_manual_id() );
        $this->assertSame( [], $this->log );
    }

    private function mode( string $mode ): void {
        SettingsHelper::update_settings(
            [
                'tiers_enabled' => true,
                'tiers_mode'    => $mode,
            ]
        );
    }

    private function tier( string $name, int $threshold ): int {
        return ( new TierRepository() )->insert(
            Tier::from_row(
                [
                    'name'        => $name,
                    'threshold'   => $threshold,
                    'multiplier'  => '1.00',
                    'entry_bonus' => 0,
                    'color'       => '#D97706',
                    'tier_rank'   => 0,
                    'created_at'  => Dates::now(),
                    'updated_at'  => Dates::now(),
                ]
            )
        );
    }

    /** Gold, with a hold ending $offset seconds from now. */
    private function held( int $offset ): array {
        return [
            'tier_id'          => $this->gold,
            'tier_achieved_at' => Dates::offset( -400 * DAY_IN_SECONDS ),
            'tier_held_from'   => Dates::offset( -400 * DAY_IN_SECONDS ),
            'tier_held_until'  => Dates::offset( $offset ),
        ];
    }

    /** Gold, with a Gold floor ending $offset seconds from now. */
    private function floored( int $offset ): array {
        return [
            'tier_id'           => $this->gold,
            'tier_manual_id'    => $this->gold,
            'tier_manual_until' => Dates::offset( $offset ),
        ];
    }

    /** Loyalty records whose user ids have no account, from GONE_ID up. */
    private function gone( int $count, array $state ): void {
        for ( $id = self::GONE_ID; $id < self::GONE_ID + $count; $id++ ) {
            $this->assertFalse( get_userdata( $id ) );
            $this->customers->ensure_row( $id );
            $this->customers->set_tier_state( $id, $state );
        }
    }

    /** An account with 150 points, enough for Silver. */
    private function real( array $state, int $import_id = 0 ): int {
        $user_id = self::factory()->user->create( [ 'role' => 'customer' ] );

        if ( $import_id > 0 ) {
            global $wpdb;
            $wpdb->update( $wpdb->users, [ 'ID' => $import_id ], [ 'ID' => $user_id ] );
            clean_user_cache( $user_id );
            $user_id = $import_id;
        }

        ( new LedgerService( new LedgerRepository(), $this->customers, new CampaignRepository() ) )->adjust( $user_id, 150, 'seed', 1 );
        $this->customers->set_tier_state( $user_id, $state );
        $this->delete_changes( $user_id );

        return $user_id;
    }

    private function run_and_count_queued(): int {
        $before = $this->queued();
        ( new TierRunner() )->run();

        return $this->queued() - $before;
    }

    private function queued(): int {
        return count(
            array_filter(
                as_get_scheduled_actions(
                    [
                        'hook'     => TierRunner::RUN_ACTION,
                        'status'   => \ActionScheduler_Store::STATUS_PENDING,
                        'per_page' => -1,
                    ]
                ),
                static fn( $action ): bool => ! $action->get_schedule()->is_recurring()
            )
        );
    }

    private function gone_with_a_tier(): int {
        global $wpdb;

        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . esc_sql( Table::name( 'customers' ) ) . '` WHERE user_id BETWEEN %d AND %d AND ( tier_id IS NOT NULL OR tier_manual_id IS NOT NULL )', self::GONE_ID, self::GONE_ID + TierRunner::BATCH_SIZE - 1 ) );
    }

    private function assert_cleared( int $user_id ): void {
        $customer = $this->customers->find_by_user_id( $user_id );

        $this->assertSame(
            [ null, null, null, null, null ],
            [ $customer->get_tier_id(), $customer->get_tier_held_from(), $customer->get_tier_held_until(), $customer->get_tier_manual_id(), $customer->get_tier_manual_until() ]
        );
    }

    /** @return string[] */
    private function change_reasons( int $user_id ): array {
        $items = ( new CustomerMetaRepository() )->paginate_activity( $user_id, [ 'event_types' => [ ActivityEvent::TIER_CHANGED ] ] )['items'];

        return array_map( static fn( CustomerMeta $row ): string => $row->get_data()['reason'], $items );
    }

    private function delete_changes( int $user_id ): void {
        global $wpdb;
        $wpdb->delete(
            Table::name( 'customer_meta' ),
            [
                'user_id'  => $user_id,
                'meta_key' => ActivityEvent::TIER_CHANGED,
            ]
        );
    }
}
