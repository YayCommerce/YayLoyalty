<?php
namespace YayTests\Integration\Pro\Birthday;

use WP_UnitTestCase;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Pro\Birthday\BirthdayRunner;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Table;

/**
 * The birthday run pays two bonuses at least 12 months apart, however the birthday is edited in between.
 * A run is pinned to a site day, but the ledger stamps the real time, so each bonus is dated by hand.
 *
 * @group P-45
 */
final class BirthdayGapTest extends WP_UnitTestCase {

    /** @var int */
    private $user_id;

    public function set_up() {
        parent::set_up();
        $this->user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
    }

    public function test_paid_on_dec_31_and_moved_to_jan_1_waits_a_year() {
        $this->campaign( 0 );
        $this->birthday( 12, 31 );
        $this->run_on( '2026-12-31', '2026-12-31 09:00:00' );
        $this->assertSame( [ 20261231 ], $this->paid() );

        $this->birthday( 1, 1 );
        $this->run_on( '2027-01-01' );
        $this->assertSame( [ 20261231 ], $this->paid() );

        $this->run_on( '2028-01-01' );
        $this->assertSame( [ 20261231, 20280101 ], $this->paid() );
    }

    public function test_award_early_raised_between_two_years_still_pays_once() {
        $campaign_id = $this->campaign( 0 );
        $this->birthday( 6, 15 );
        $this->run_on( '2026-06-15', '2026-06-15 09:00:00' );

        ( new CampaignRepository() )->delete( $campaign_id );
        $this->campaign( 7 );
        $this->run_on( '2027-06-07' );
        $this->assertSame( [ 20260615 ], $this->paid() );

        $this->run_on( '2027-06-08', '2027-06-08 09:00:00' );
        $this->run_on( '2027-06-15' );
        $this->assertSame( [ 20260615, 20270615 ], $this->paid() );
    }

    public function test_a_bonus_under_the_old_year_key_is_not_paid_again_and_blocks_no_later_birthday() {
        $this->campaign( 7 );
        $this->birthday( 1, 2 );
        $this->run_on( '2025-12-26', '2025-12-26 09:00:00' );
        $this->rewrite_as_before_the_update( 2026 );

        $this->run_on( '2025-12-27' );
        $this->assertSame( [ 2026 ], $this->paid() );

        $this->birthday( 12, 30 );
        $this->run_on( '2025-12-30' );
        $this->assertSame( [ 2026 ], $this->paid() );

        $this->run_on( '2026-12-30' );
        $this->assertSame( [ 2026, 20261230 ], $this->paid() );
    }

    public function test_the_last_bonus_counts_on_its_site_day_not_its_utc_day() {
        update_option( 'timezone_string', 'Asia/Ho_Chi_Minh' );
        $this->campaign( 0 );
        $this->birthday( 6, 15 );
        // 01:00 on June 15 in the site's timezone.
        $this->run_on( '2026-06-15', '2026-06-14 18:00:00' );

        $this->birthday( 6, 14 );
        $this->run_on( '2027-06-14' );
        $this->assertSame( [ 20260615 ], $this->paid() );

        $this->birthday( 6, 15 );
        $this->run_on( '2027-06-15' );
        $this->assertSame( [ 20260615, 20270615 ], $this->paid() );
    }

    public function test_a_run_that_crosses_midnight_does_not_cost_the_next_birthday() {
        $this->campaign( 0 );
        $this->birthday( 6, 15 );
        $this->run_on( '2026-06-15', '2026-06-16 00:00:05' );

        $this->run_on( '2027-06-15' );
        $this->assertSame( [ 20260615, 20270615 ], $this->paid() );
    }

    public function test_an_old_row_written_after_midnight_does_not_cost_the_next_birthday() {
        $this->campaign( 0 );
        $this->birthday( 6, 15 );
        $this->run_on( '2026-06-15', '2026-06-16 00:00:05' );
        $this->rewrite_as_before_the_update( 2026 );

        $this->run_on( '2027-06-15' );
        $this->assertSame( [ 2026, 20270615 ], $this->paid() );
    }

    /** Runs on a site day, then dates the newest bonus when $paid_at_utc is given. */
    private function run_on( string $ymd, ?string $paid_at_utc = null ): void {
        ( new BirthdayRunner( new \DateTimeImmutable( $ymd, wp_timezone() ) ) )->run();

        if ( null !== $paid_at_utc ) {
            $rows = $this->rows();
            $this->update_row( (int) end( $rows )->get_id(), [ 'created_at' => $paid_at_utc ] );
        }
    }

    private function rewrite_as_before_the_update( int $year ): void {
        $this->update_row(
            (int) $this->rows()[0]->get_id(),
            [
                'reference_id'    => $year,
                'idempotency_key' => 'earn:' . $this->user_id . ':birthday:' . $year . ':birthday',
            ]
        );
    }

    private function update_row( int $id, array $values ): void {
        global $wpdb;

        $this->assertSame( 1, $wpdb->update( Table::name( 'ledger' ), $values, [ 'id' => $id ] ) );
    }

    /** @return int[] The reference of every birthday bonus, oldest first. */
    private function paid(): array {
        return array_map( static fn( $row ) => $row->get_reference_id(), $this->rows() );
    }

    private function rows(): array {
        return ( new LedgerRepository() )->earn_rows_by_source( $this->user_id, LedgerSource::BIRTHDAY );
    }

    private function birthday( int $month, int $day ): void {
        ( new CustomerRepository() )->set_birthday( $this->user_id, $month, $day );
    }

    private function campaign( int $days_before ): int {
        return ( new CampaignRepository() )->insert(
            new Campaign(
                null,
                'Birthday ' . $days_before,
                'birthday-' . $days_before,
                CampaignTrigger::BIRTHDAY,
                Status::ACTIVE,
                0,
                [
                    'points'      => 150,
                    'days_before' => $days_before,
                ],
                []
            )
        );
    }
}
