<?php
namespace YayLoyalty\Pro\Repositories;

use YayLoyalty\Database\QueryException;
use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Pro\Enums\ReferralStatus;
use YayLoyalty\Pro\Models\Referral;
use YayLoyalty\Repositories\AbstractRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/** yayloyalty_referrals, Pro's own table (Pro\Database\ReferralsTable). SQL for this one table only. */
final class ReferralRepository extends AbstractRepository {

    protected function table_slug(): string {
        return 'referrals';
    }

    protected function model_class(): string {
        return Referral::class;
    }

    protected function sortable_columns(): array {
        return [ 'id', 'created_at', 'status', 'hold_until' ];
    }

    /** The referral that brought in $friend_user_id, or null. A friend is referred at most once. */
    public function find_by_friend( int $friend_user_id ): ?Referral {
        $found = $this->find_one_by( 'friend_user_id', (string) $friend_user_id );

        return $found instanceof Referral ? $found : null;
    }

    /** $friend_user_id's referral while it is still pending, or null. */
    public function find_pending_for_friend( int $friend_user_id ): ?Referral {
        $referral = $this->find_by_friend( $friend_user_id );

        return null !== $referral && ReferralStatus::PENDING === $referral->get_status() ? $referral : null;
    }

    /** The referral, locked until the transaction ends, so a writer racing it waits and the read is current. */
    public function find_for_update( int $id ): ?Referral {
        global $wpdb;

        $row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . esc_sql( $this->table() ) . '` WHERE id = %d FOR UPDATE', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; the identifier is escaped.
        $found = is_array( $row ) ? $this->hydrate( $row ) : null;

        return $found instanceof Referral ? $found : null;
    }

    /** The referral whose first order is $order_id, or null. */
    public function find_by_first_order( int $order_id ): ?Referral {
        $found = $this->find_one_by( 'first_order_id', (string) $order_id );

        return $found instanceof Referral ? $found : null;
    }

    /**
     * Referrals $advocate_user_id made, oldest first.
     *
     * @return Referral[]
     */
    public function for_advocate( int $advocate_user_id ): array {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . esc_sql( $this->table() ) . '` WHERE advocate_user_id = %d ORDER BY id', $advocate_user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; the identifier is escaped.

        return array_values( array_filter( array_map( [ $this, 'hydrate' ], (array) $rows ), fn( $referral ) => $referral instanceof Referral ) );
    }

    /**
     * How many of the advocate's referrals are paid and still stand; one clawed back in full is `reversed`, so it doesn't count.
     *
     * @throws QueryException When the read fails.
     */
    public function count_rewarded( int $advocate_user_id ): int {
        global $wpdb;

        // A locking read sees what another payout just committed, which a transaction's snapshot would miss.
        $count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . esc_sql( $this->table() ) . '` WHERE advocate_user_id = %d AND status = %s LOCK IN SHARE MODE', $advocate_user_id, ReferralStatus::REWARDED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; the identifier is escaped.

        if ( null === $count ) {
            throw new QueryException( 'select', esc_html( $wpdb->last_error ), esc_html( $this->table() ) );
        }

        return (int) $count;
    }

    /**
     * For a privacy erase: rejects the user's open referrals as advocate and their pending one as friend, then moves both sides to $to.
     * A held referral whose friend is erased stays held, so the advocate is still paid for the completed first order.
     *
     * @throws QueryException When a write fails.
     */
    public function detach_user( int $from, int $to ): void {
        global $wpdb;

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'UPDATE `' . esc_sql( $this->table() ) . '` SET status = %s, reject_reason = %s, updated_at = %s WHERE ( advocate_user_id = %d AND status IN ( %s, %s ) ) OR ( friend_user_id = %d AND status = %s )', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table is an escaped identifier.
                ReferralStatus::REJECTED,
                ReferralRejectReason::ERASED,
                Dates::now(),
                $from,
                ReferralStatus::PENDING,
                ReferralStatus::ON_HOLD,
                $from,
                ReferralStatus::PENDING
            )
        );

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() ) );
        }

        $this->reassign_user_rows( $from, $to, 'advocate_user_id' );
        $this->reassign_user_rows( $from, $to, 'friend_user_id' );
    }

    /**
     * Up to $limit referrals in $status after $after_id, by id; with $date_column, only those whose date has passed.
     *
     * @param string|null $date_column `hold_until`, `coupon_expires_at`, or null for no date condition.
     * @return Referral[]
     */
    public function due( string $status, ?string $date_column, int $after_id, int $limit ): array {
        global $wpdb;

        $column = 'hold_until' === $date_column ? 'hold_until' : 'coupon_expires_at';
        $passed = null === $date_column ? '' : $wpdb->prepare( " AND `{$column}` <= %s", Dates::now() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the column is one of two fixed names.
        $rows   = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT * FROM `' . esc_sql( $this->table() ) . '` WHERE status = %s' . $passed . ' AND id > %d ORDER BY id LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $passed is prepared above.
                $status,
                $after_id,
                $limit
            ),
            ARRAY_A
        );

        return array_values( array_filter( array_map( [ $this, 'hydrate' ], is_array( $rows ) ? $rows : [] ), static fn( $model ): bool => $model instanceof Referral ) );
    }

    /**
     * Expires a pending referral.
     *
     * @throws QueryException When the write fails.
     */
    public function expire( int $id ): bool {
        return $this->transition( $id, ReferralStatus::PENDING, [ 'status' => ReferralStatus::EXPIRED ] );
    }

    /**
     * Marks a paid referral reversed once its points are clawed back in full.
     *
     * @throws QueryException When the write fails.
     */
    public function mark_reversed( int $id ): bool {
        return $this->transition( $id, ReferralStatus::REWARDED, [ 'status' => ReferralStatus::REVERSED ] );
    }

    /**
     * Starts the hold on a pending referral.
     *
     * @return bool False when the referral was no longer pending.
     * @throws QueryException When the write fails.
     */
    public function hold( int $id, int $first_order_id, string $hold_until ): bool {
        return $this->transition(
            $id,
            ReferralStatus::PENDING,
            [
                'status'         => ReferralStatus::ON_HOLD,
                'first_order_id' => $first_order_id,
                'hold_until'     => $hold_until,
            ]
        );
    }

    /**
     * Marks a held referral paid.
     *
     * @return bool False when it was no longer on hold.
     * @throws QueryException When the write fails.
     */
    public function mark_rewarded( int $id ): bool {
        return $this->transition( $id, ReferralStatus::ON_HOLD, [ 'status' => ReferralStatus::REWARDED ] );
    }

    /**
     * Rejects a referral that is still in $from.
     *
     * @return bool False when the referral had already moved on.
     * @throws QueryException When the write fails.
     */
    public function reject( int $id, string $reason, string $from = ReferralStatus::PENDING ): bool {
        ReferralRejectReason::assert( $reason );

        return $this->transition(
            $id,
            $from,
            [
                'status'        => ReferralStatus::REJECTED,
                'reject_reason' => $reason,
            ]
        );
    }

    /**
     * Writes $data only while the referral is in $from, so two writers can't both move it.
     *
     * @param array<string, mixed> $data
     * @return bool Whether this call moved it.
     * @throws QueryException When the write fails.
     */
    private function transition( int $id, string $from, array $data ): bool {
        global $wpdb;

        $result = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $this->table(),
            $data + [ 'updated_at' => Dates::now() ],
            [
                'id'     => $id,
                'status' => $from,
            ]
        );

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() ) );
        }

        return 1 === $result;
    }

    /**
     * Records a new friend as a pending referral.
     *
     * @param array<string, mixed> $terms The settings snapshot the referral keeps.
     * @return int The new referral's id.
     * @throws \YayLoyalty\Database\QueryException When the write fails, including a friend already referred.
     */
    public function insert_pending( int $advocate_user_id, int $friend_user_id, string $code, array $terms, string $coupon_expires_at ): int {
        $now = Dates::now();

        return $this->insert(
            new Referral( null, $advocate_user_id, $friend_user_id, $code, ReferralStatus::PENDING, null, $terms, $coupon_expires_at, null, null, $now, $now )
        );
    }
}
