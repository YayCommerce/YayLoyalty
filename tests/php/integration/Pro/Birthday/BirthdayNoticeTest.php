<?php
namespace YayTests\Integration\Pro\Birthday;

use WP_UnitTestCase;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Pro\Birthday\BirthdayFields;
use YayLoyalty\Pro\Birthday\BirthdayRunner;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Table;

/**
 * Saving Account details says when the next birthday bonus arrives, only when the 12 months push it later or the
 * birthday is Feb 29. Dates are relative to the real today, and Award early is 7 days.
 *
 * @group P-45
 */
final class BirthdayNoticeTest extends WP_UnitTestCase {

    private const DAYS_BEFORE = 7;

    /** @var int */
    private $user_id;

    /** @var \DateTimeImmutable */
    private $today;

    public function set_up() {
        parent::set_up();
        wc_load_cart();
        wc_clear_notices();

        $this->today = Dates::site_day_start( Dates::now() );

        if ( '02-29' === $this->today->format( 'm-d' ) ) {
            $this->markTestSkipped( 'Today is Feb 29, which has rules of its own.' );
        }

        $this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
        wp_set_current_user( $this->user_id );

        ( new CampaignRepository() )->insert(
            new Campaign(
                null,
                'Birthday',
                'birthday-notice',
                CampaignTrigger::BIRTHDAY,
                Status::ACTIVE,
                0,
                [
                    'points'      => 150,
                    'days_before' => self::DAYS_BEFORE,
                ],
                []
            )
        );
    }

    public function tear_down() {
        unset( $_POST[ BirthdayFields::FIELD_MONTH ], $_POST[ BirthdayFields::FIELD_DAY ] );
        wc_clear_notices();
        // Settings are cached per request, past the rollback.
        SettingsHelper::update_settings( [ 'enabled' => true ] );
        parent::tear_down();
    }

    public function test_a_change_inside_the_12_months_names_the_day_the_run_then_pays() {
        $this->save_day( $this->today );
        $this->run_on( $this->today );
        $this->assertSame( 1, $this->bonuses() );

        $moved = $this->day_from_today( 20 );
        $this->save_day( $moved );

        $next    = $this->occurrence_from( $moved, $this->today->modify( '+1 year' ) );
        $arrives = $next->modify( '-' . self::DAYS_BEFORE . ' days' );
        $this->assertSame( [ 'Birthday points come once every 12 months. Your next ones arrive on ' . $this->site_date( $arrives ) . '.' ], $this->notices() );

        $this->run_on( $moved );
        $this->run_on( $arrives->modify( '-1 day' ) );
        $this->assertSame( 1, $this->bonuses() );
        $this->run_on( $arrives );
        $this->assertSame( 2, $this->bonuses() );
    }

    public function test_feb_29_names_the_next_leap_year() {
        $this->save( 2, 29 );

        $arrives = max( $this->today, $this->next_feb_29()->modify( '-' . self::DAYS_BEFORE . ' days' ) );
        $this->assertSame( [ 'February 29 birthdays earn points in leap years only. Your next ones arrive on ' . $this->site_date( $arrives ) . '.' ], $this->notices() );
    }

    public function test_other_saves_say_nothing() {
        $first = $this->day_from_today( 40 );
        $this->save_day( $first );
        $this->assertSame( [], $this->notices(), 'a first birthday' );

        $this->save_day( $this->today );
        $this->run_on( $this->today );
        $this->assertSame( [], $this->notices(), 'a change before any bonus' );

        $this->save_day( $this->today );
        $this->assertSame( [], $this->notices(), 'the same birthday again' );

        $this->date_bonus( $this->today->modify( '-13 months' ) );
        $this->save_day( $first );
        $this->assertSame( [], $this->notices(), 'a change long after the last bonus' );

        $this->save( 0, 0 );
        $this->assertSame( [], $this->notices(), 'a cleared birthday' );
    }

    public function test_the_date_ignores_a_campaign_that_does_not_pay_this_shopper() {
        ( new CampaignRepository() )->insert(
            new Campaign(
                null,
                'VIP birthday',
                'birthday-vip',
                CampaignTrigger::BIRTHDAY,
                Status::ACTIVE,
                5,
                [
                    'points'      => 500,
                    'days_before' => 30,
                ],
                []
            )
        );
        add_filter( 'yayloyalty_campaign_matches', static fn( $matches, $campaign ) => $matches && 'birthday-vip' !== $campaign->get_slug(), 10, 2 );

        $this->test_feb_29_names_the_next_leap_year();
    }

    public function test_a_shopper_who_cannot_earn_is_promised_nothing() {
        add_filter( 'yayloyalty_campaign_matches', '__return_false' );
        $this->save( 2, 29 );
        $this->assertSame( [], $this->notices(), 'no campaign pays them' );

        remove_filter( 'yayloyalty_campaign_matches', '__return_false' );
        SettingsHelper::update_settings( [ 'enabled' => false ] );
        $this->save_day( $this->day_from_today( 40 ) );
        $this->save( 2, 29 );
        $this->assertSame( [], $this->notices(), 'the program is off' );
    }

    public function test_a_campaign_that_ends_during_the_save_breaks_nothing() {
        add_filter(
            'query',
            function ( $query ) {
                if ( 0 === strpos( ltrim( $query ), 'UPDATE' ) && false !== strpos( $query, 'birthday_month' ) ) {
                    $campaigns = new CampaignRepository();
                    $campaigns->delete( (int) $campaigns->find_by_slug( 'birthday-notice' )->get_id() );
                }

                return $query;
            }
        );

        $this->save( 2, 29 );

        $this->assertSame( [], ( new CampaignRepository() )->live_for_trigger( CampaignTrigger::BIRTHDAY, Dates::now() ) );
        $this->assertSame( [], $this->notices() );
    }

    public function test_feb_29_saved_on_the_day_counts_on_a_run_only_when_one_is_still_to_come() {
        $feb_29                               = new \DateTimeImmutable( '2028-02-29', wp_timezone() );
        $_POST[ BirthdayFields::FIELD_MONTH ] = '2';
        $_POST[ BirthdayFields::FIELD_DAY ]   = '29';

        $this->next_run_at( '2028-02-29 20:00:00' );
        ( new BirthdayFields( $feb_29 ) )->save_account_details( $this->user_id );
        $this->assertStringContainsString( $this->site_date( $feb_29 ), $this->notices()[0] );

        wc_clear_notices();
        ( new CustomerRepository() )->set_birthday( $this->user_id, 5, 5 );
        $this->next_run_at( '2028-03-01 03:00:00' );
        ( new BirthdayFields( $feb_29 ) )->save_account_details( $this->user_id );
        $this->assertStringContainsString( $this->site_date( new \DateTimeImmutable( '2032-02-22', wp_timezone() ) ), $this->notices()[0] );
    }

    public function test_a_campaign_that_ends_before_the_date_promises_nothing() {
        $campaigns = new CampaignRepository();
        $campaigns->update( (int) $campaigns->find_by_slug( 'birthday-notice' )->get_id(), [ 'ends_at' => Dates::offset( 10 * DAY_IN_SECONDS ) ] );
        $this->assertCount( 1, $campaigns->live_for_trigger( CampaignTrigger::BIRTHDAY, Dates::now() ) );

        if ( $this->next_feb_29() < $this->today->modify( '+20 days' ) ) {
            $this->markTestSkipped( 'Feb 29 comes before the campaign ends.' );
        }

        $this->save( 2, 29 );
        $this->assertSame( [], $this->notices() );
    }

    public function test_registration_says_nothing() {
        $_POST[ BirthdayFields::FIELD_MONTH ] = '2';
        $_POST[ BirthdayFields::FIELD_DAY ]   = '29';
        do_action( 'woocommerce_created_customer', $this->user_id, [], '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.

        $this->assertSame( [], $this->notices() );
    }

    private function save( int $month, int $day ): void {
        $_POST[ BirthdayFields::FIELD_MONTH ] = $month > 0 ? (string) $month : '';
        $_POST[ BirthdayFields::FIELD_DAY ]   = $day > 0 ? (string) $day : '';
        do_action( 'woocommerce_save_account_details', $this->user_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
        $this->assertSame( 0, wc_notice_count( 'error' ) );
    }

    private function next_run_at( string $utc ): void {
        as_unschedule_all_actions( BirthdayRunner::RUN_ACTION );
        as_schedule_single_action( Dates::to_timestamp( $utc ), BirthdayRunner::RUN_ACTION );
    }

    private function save_day( \DateTimeImmutable $day ): void {
        $this->save( (int) $day->format( 'n' ), (int) $day->format( 'j' ) );
    }

    /** @return string[] */
    private function notices(): array {
        return array_column( wc_get_notices( 'notice' ), 'notice' );
    }

    /** A day some days from now, a day later when that is Feb 29, which has rules of its own. */
    private function day_from_today( int $days ): \DateTimeImmutable {
        $day = $this->today->modify( '+' . $days . ' days' );

        return '02-29' === $day->format( 'm-d' ) ? $day->modify( '+1 day' ) : $day;
    }

    private function occurrence_from( \DateTimeImmutable $day, \DateTimeImmutable $from ): \DateTimeImmutable {
        while ( $day < $from ) {
            $day = $day->modify( '+1 year' );
        }

        return $day;
    }

    private function next_feb_29(): \DateTimeImmutable {
        $year = (int) $this->today->format( 'Y' );

        while ( ! checkdate( 2, 29, $year ) || $this->today->setDate( $year, 2, 29 ) < $this->today ) {
            ++$year;
        }

        return $this->today->setDate( $year, 2, 29 );
    }

    private function site_date( \DateTimeImmutable $day ): string {
        return wp_date( get_option( 'date_format' ), $day->getTimestamp() );
    }

    private function run_on( \DateTimeImmutable $day ): void {
        ( new BirthdayRunner( $day ) )->run();
    }

    private function bonuses(): int {
        return count( ( new LedgerRepository() )->earn_rows_by_source( $this->user_id, LedgerSource::BIRTHDAY ) );
    }

    private function date_bonus( \DateTimeImmutable $day ): void {
        global $wpdb;

        $this->assertSame(
            1,
            $wpdb->update(
                Table::name( 'ledger' ),
                [ 'created_at' => Dates::to_utc( $day ) ],
                [
                    'user_id' => $this->user_id,
                    'source'  => LedgerSource::BIRTHDAY,
                ]
            )
        );
    }
}
