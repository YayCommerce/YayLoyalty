<?php
namespace YayLoyalty\Repositories;

use YayLoyalty\Database\QueryException;
use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Models\AbstractModel;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Log;
use YayLoyalty\Utils\Sql;

defined( 'ABSPATH' ) || exit;

/** yayloyalty_ledger. Append-only: nothing here calls update() or delete(). */
class LedgerRepository extends AbstractRepository {

    /** @var bool Whether this request already logged a missing order_claim column. */
    private static $is_claim_missing_logged = false;

    protected function table_slug(): string {
        return 'ledger';
    }

    protected function model_class(): string {
        return LedgerEntry::class;
    }

    protected function sortable_columns(): array {
        return [ 'id', 'created_at', 'points', 'type' ];
    }

    /**
     * The row an idempotency key already produced, or null.
     *
     * The award path reads it twice. Before the insert it only saves an
     * AUTO_INCREMENT value on a duplicate the caller can already see under
     * its row lock: the unique index is the guarantee. After a collision it
     * names the row that won, which Outcome::duplicate carries.
     */
    public function find_by_idempotency_key( string $key ): ?LedgerEntry {
        return $this->select_entries( '`idempotency_key` = %s', [ $key ], 1 )[0] ?? null;
    }

    /** The user's newest CSV-import row from an import other than $import_id, or null. */
    public function latest_other_import( int $user_id, int $import_id ): ?LedgerEntry {
        return $this->select_entries(
            '`user_id` = %d AND `source` = %s AND `reference_type` = %s AND `reference_id` <> %d',
            [ $user_id, LedgerSource::IMPORT, ReferenceType::IMPORT, $import_id ],
            1,
            true
        )[0] ?? null;
    }

    /**
     * The row of $order_id's earning that another customer than $user_id holds, or null. Referral rows reference the
     * referral, not the order, so they never match.
     */
    public function earn_row_of_another_customer( int $order_id, int $user_id ): ?LedgerEntry {
        return $this->select_entries(
            'type = %s AND order_id = %d AND reference_type = %s AND user_id <> %d',
            [ LedgerType::EARN, $order_id, ReferenceType::ORDER, $user_id ],
            1
        )[0] ?? null;
    }

    /**
     * Which of the orders earned for other customers only, never for $user_id.
     *
     * @param int[] $order_ids
     * @return int[]
     */
    public function orders_paid_to_another( array $order_ids, int $user_id ): array {
        global $wpdb;

        if ( [] === $order_ids ) {
            return [];
        }

        $marks = implode( ', ', array_fill( 0, count( $order_ids ), '%d' ) );

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- $marks is a list of %d.
        $ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT order_id FROM `' . esc_sql( $this->table() ) . "` WHERE order_id IN ( {$marks} ) AND type = %s AND reference_type = %s GROUP BY order_id HAVING SUM( user_id = %d ) = 0",
                array_merge( array_values( $order_ids ), [ LedgerType::EARN, ReferenceType::ORDER, $user_id ] )
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return array_map( 'intval', $ids );
    }

    /**
     * The orders whose earning the customer holds, whoever they belong to now.
     *
     * @return int[]
     */
    public function order_ids_earned_by( int $user_id ): array {
        global $wpdb;

        $ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT DISTINCT order_id FROM `' . esc_sql( $this->table() ) . '` WHERE user_id = %d AND type = %s AND reference_type = %s AND order_id IS NOT NULL', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table name.
                $user_id,
                LedgerType::EARN,
                ReferenceType::ORDER
            )
        );

        return array_map( 'intval', $ids );
    }

    /**
     * Adds the order an earn row claims to it. A database without the column (its upgrade failed) still gets the row.
     *
     * @throws QueryException When the write fails.
     */
    public function insert( AbstractModel $model ): int {
        global $wpdb;

        $row   = $model->to_row();
        $claim = IdempotencyKey::order_claim_of( $row['idempotency_key'] );

        if ( null === $claim ) {
            return parent::insert( $model );
        }

        $suppress = $wpdb->suppress_errors( true );

        try {
            return $this->insert_row( $row + [ 'order_claim' => $claim ], array_merge( $model->get_format(), [ '%s' ] ) );
        } catch ( QueryException $e ) {
            if ( ! $e->is_unknown_column() ) {
                throw $e;
            }
        } finally {
            $wpdb->suppress_errors( $suppress );
        }

        if ( ! self::$is_claim_missing_logged ) {
            self::$is_claim_missing_logged = true;
            Log::warning( 'LedgerRepository', $this->table() . ' has no order_claim column; points are written without it' );
        }

        return parent::insert( $model );
    }

    /**
     * The guarded insert. A UNIQUE `idempotency_key` collision is an answer
     * here, not a fault, so it comes back as null instead of an exception.
     * wpdb's error reporting is off for the attempt, so the guard firing
     * leaves no log line that reads like a broken write. Every other failure
     * still throws.
     *
     * @return int|null Insert id, or null when the key was already present.
     * @throws QueryException When the insert failed for any other reason.
     */
    public function insert_unless_duplicate( LedgerEntry $entry ): ?int {
        global $wpdb;

        $suppress = $wpdb->suppress_errors( true );

        try {
            return $this->insert( $entry );
        } catch ( QueryException $e ) {
            if ( ! $e->is_duplicate_key() ) {
                throw $e;
            }

            return null;
        } finally {
            $wpdb->suppress_errors( $suppress );
        }
    }

    /**
     * SUM(points) of one source's earn rows written on the site-timezone
     * calendar day holding $at; a null source sums every source, for the
     * per-customer daily limit. Gross automatic EARN only: adjustments,
     * admin grants for an order (EARN rows with an actor) and refunds
     * neither count nor free up room. Rows count by created_at, their
     * write time, so $at should be the moment being awarded. 0 for a guest.
     *
     * @param string      $at     UTC MySQL datetime.
     * @param string|null $source A LedgerSource constant, or null for all sources.
     */
    public function points_earned_on_site_day( ?int $user_id, string $at, ?string $source ): int {
        global $wpdb;

        $day_start = Dates::site_day_start( $at );

        if ( null === $user_id || $user_id < 1 || null === $day_start ) {
            return 0;
        }

        // An automatic award has no actor; an admin's grant for a missed order has one and is not the customer's earning today.
        $where  = 'user_id = %d AND type = %s AND actor_id IS NULL';
        $values = [ $user_id, LedgerType::EARN ];

        // A review's points given back (IdempotencyKey::next_review_qualifier()) were counted when first earned.
        $where   .= " AND SUBSTRING_INDEX( idempotency_key, ':', -1 ) NOT LIKE %s";
        $values[] = $wpdb->esc_like( CampaignTrigger::REVIEW . '_' ) . '%';

        if ( null !== $source ) {
            $where   .= ' AND source = %s';
            $values[] = $source;
        } else {
            // A referral payout or a workflow's award is the merchant's fixed reward, not the customer's own earning today.
            $where   .= ' AND source NOT IN ( %s, %s )';
            $values[] = LedgerSource::REFERRAL;
            $values[] = LedgerSource::AUTOMATION;
        }

        return $this->sum_points(
            $where . ' AND created_at >= %s AND created_at < %s',
            array_merge( $values, [ Dates::to_utc( $day_start ), Dates::to_utc( $day_start->modify( '+1 day' ) ) ] )
        );
    }

    /**
     * A user's automatic EARN rows for an order, referral payouts excluded, created at or after $from: the rows
     * points_earned_on_site_day() counts that the daily limit may move to their order's completion day.
     *
     * @param string $from UTC MySQL datetime.
     * @return LedgerEntry[]
     */
    public function order_earn_rows_since( int $user_id, string $from ): array {
        return $this->select_entries(
            'user_id = %d AND type = %s AND actor_id IS NULL AND source <> %s AND order_id IS NOT NULL AND created_at >= %s',
            [ $user_id, LedgerType::EARN, LedgerSource::REFERRAL, $from ]
        );
    }

    /**
     * An order's earn rows, one per trigger that paid, oldest first.
     *
     * @return LedgerEntry[]
     */
    public function earn_rows_for_order( int $order_id ): array {
        return $this->select_entries( 'type = %s AND order_id = %d', [ LedgerType::EARN, $order_id ] );
    }

    /** Whether reversals left any of an earn row's points. */
    public function has_points_left( LedgerEntry $earn ): bool {
        return $earn->get_points() > 0 && $this->sum_refunded_for( $earn, false ) < $earn->get_points();
    }

    /** The milestone points $order_id still holds for $user_id, refunds taken off: what one milestone email reports. */
    public function milestone_points_left( int $order_id, int $user_id ): int {
        $points = 0;

        foreach ( $this->earn_rows_for_order( $order_id ) as $row ) {
            if ( LedgerSource::MILESTONE === $row->get_source() && $row->get_user_id() === $user_id ) {
                $points += max( 0, $row->get_points() - $this->sum_refunded_for( $row, false ) );
            }
        }

        return $points;
    }

    /**
     * Earned and net points per order, for the orders that have earn rows; an order with none is absent.
     * Net is what is left after cancels and refunds (REFUND_EARN, and ADJUST rows a deleted refund restored).
     *
     * @param int[] $order_ids
     * @return array<int, array{earned: int, net: int}> Order id to points.
     */
    public function points_by_orders( array $order_ids ): array {
        $ids = array_values( array_filter( array_map( 'intval', $order_ids ) ) );

        if ( [] === $ids ) {
            return [];
        }

        global $wpdb;

        $in = Sql::in_placeholders( $ids, '%d' );

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in carries a placeholder list; every value is bound below.
        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT order_id, SUM(CASE WHEN type = %s THEN points ELSE 0 END) AS earned, SUM(points) AS net
                 FROM `' . esc_sql( $this->table() ) . "`
                 WHERE order_id IN ({$in}) AND source <> %s AND ( type IN (%s, %s) OR ( type = %s AND reference_type = %s ) )
                 GROUP BY order_id
                 HAVING earned > 0",
                array_merge( [ LedgerType::EARN ], $ids, [ LedgerSource::REFERRAL, LedgerType::EARN, LedgerType::REFUND_EARN, LedgerType::ADJUST, ReferenceType::REFUND ] )
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        $totals = [];

        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $totals[ (int) $row['order_id'] ] = [
                'earned' => (int) $row['earned'],
                'net'    => (int) $row['net'],
            ];
        }

        return $totals;
    }

    /** SQL that is true when the order whose id is in $order_id_column has no earn row; for the orders list's "Missing points" filter. */
    public function no_earn_row_sql( string $order_id_column ): string {
        global $wpdb;

        return $wpdb->prepare(
            'NOT EXISTS ( SELECT 1 FROM `' . esc_sql( $this->table() ) . '` yl_earn WHERE yl_earn.type = %s AND yl_earn.source <> %s AND yl_earn.order_id = ' . $order_id_column . ' )', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the column is a fixed name from the caller, never input.
            LedgerType::EARN,
            LedgerSource::REFERRAL
        );
    }

    /**
     * A user's earn rows from one source, oldest first.
     *
     * @param string $source A LedgerSource constant.
     * @return LedgerEntry[]
     */
    public function earn_rows_by_source( int $user_id, string $source ): array {
        return $this->select_entries( 'type = %s AND user_id = %d AND source = %s', [ LedgerType::EARN, $user_id, $source ] );
    }

    /** The latest earn row a non-order reference paid (a review's comment), or null. */
    public function find_earn_for_reference( string $reference_type, int $reference_id ): ?LedgerEntry {
        return $this->select_entries(
            'type = %s AND reference_type = %s AND reference_id = %d',
            [ LedgerType::EARN, $reference_type, $reference_id ],
            1,
            true
        )[0] ?? null;
    }

    /**
     * The clawback rows one refund wrote, one per earn row it reversed.
     *
     * @return LedgerEntry[]
     */
    public function refund_rows_for_refund( int $refund_id ): array {
        return $this->select_entries(
            'type = %s AND reference_type = %s AND reference_id = %d',
            [ LedgerType::REFUND_EARN, ReferenceType::REFUND, $refund_id ]
        );
    }

    /** The newest REDEEM row of an order, or null: the balance after everything it spent. */
    public function last_redeem_for_order( int $order_id ): ?LedgerEntry {
        return $this->select_entries( 'type = %s AND order_id = %d', [ LedgerType::REDEEM, $order_id ], 1, true )[0] ?? null;
    }

    /** How many rows of $type a redemption has written, in any order it was cancelled and restored. */
    public function count_for_redemption( int $redemption_id, string $type ): int {
        global $wpdb;

        // Locking, as sum_refunded_for(): a stale snapshot would hand out a number already used.
        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT COUNT(*) FROM `' . esc_sql( $this->table() ) . '` WHERE redemption_id = %d AND type = %s LOCK IN SHARE MODE',
                $redemption_id,
                $type
            )
        );
    }

    /**
     * Points already clawed back from one earn row. Never negative.
     *
     * An order earn is matched by order and campaign (one earn row per
     * trigger, each with its campaign), and nets out ADJUST rows referencing
     * a refund: without them a restored refund would under-claw the next one.
     * Any other earn is matched by its reference (a review also by approval). The match rule is
     * clawback_match_sql(), shared with window_total(). An unsaved earn has
     * nothing clawed back.
     *
     * @param bool $is_locking False for a read outside a transaction, such as an email check.
     */
    public function sum_refunded_for( LedgerEntry $earn, bool $is_locking = true ): int {
        global $wpdb;

        if ( null === $earn->get_id() ) {
            return 0;
        }

        $table = esc_sql( $this->table() );
        // Locking by default: inside an outer transaction a plain SELECT reads its older snapshot and would over-claw.
        $lock_sql = $is_locking ? ' LOCK IN SHARE MODE' : '';

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name and the match predicate's literals are escaped; the id is bound.
        $sum = (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                "SELECT COALESCE(SUM(c.points), 0) FROM `{$table}` c JOIN `{$table}` e ON " . $this->clawback_match_sql( 'c', 'e' ) . " WHERE e.id = %d{$lock_sql}",
                (int) $earn->get_id()
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return max( 0, -$sum );
    }

    /**
     * Net tier points a user earned in [$from, $to], both bounds inclusive: the signed SUM of
     * the rows that count toward tier points (tier_points_sql()) by their attributed date. A row's attributed date is its
     * created_at, except a clawback's, which is the created_at of the earliest earn row it
     * reverses (clawback_match_sql()), or its own when none matches. So a refund of an old
     * order lowers the old window, not the current one. 0 for a guest. Takes no lock: read
     * after the ledger commit, inside the caller's own transaction.
     *
     * @param string      $from       UTC MySQL datetime.
     * @param string      $to         UTC MySQL datetime.
     * @param string|null $created_by      UTC MySQL datetime: leave out rows created after it, for a closed
     *                                     period; a refund restore goes by its refund's date.
     * @param string      $except_ref_type With $except_ref_id, a refund whose REFUND_EARN rows to leave out, for
     *                                     the total before it; '' for none.
     */
    public function window_total( int $user_id, string $from, string $to, ?string $created_by = null, string $except_ref_type = '', int $except_ref_id = 0 ): int {
        global $wpdb;

        if ( $user_id < 1 ) {
            return 0;
        }

        $table      = esc_sql( $this->table() );
        $attributed = 'COALESCE( CASE WHEN ' . $this->clawback_row_sql( 'r' ) . " THEN ( SELECT MIN(e.created_at) FROM `{$table}` e WHERE " . $this->clawback_match_sql( 'r', 'e' ) . ' ) END, r.created_at )';
        $created    = null === $created_by ? '' : ' AND ' . $this->restore_follows_refund_sql( 'r' ) . ' <= %s';
        $except     = '' === $except_ref_type ? '' : ' AND NOT ( r.type = %s AND r.reference_type = %s AND r.reference_id = %d )';
        $values     = array_merge(
            [ $user_id, $from, $to ],
            null === $created_by ? [] : [ $created_by ],
            '' === $except_ref_type ? [] : [ LedgerType::REFUND_EARN, $except_ref_type, $except_ref_id ]
        );

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the table name and the predicate's literals are escaped; every value is bound.
        return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                "SELECT COALESCE(SUM(r.points), 0) FROM `{$table}` r
                 WHERE r.user_id = %d AND " . $this->tier_points_sql( 'r' ) . "
                 AND {$attributed} BETWEEN %s AND %s{$created}{$except}",
                $values
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    }

    /**
     * The signed SUM of a user's staff adjustments that count toward tier points, created strictly
     * after $after. An ADJUST restoring a refund is a clawback's undo, not a staff change, so it is left out.
     *
     * @param string $after UTC MySQL datetime. A row at this exact second is excluded.
     */
    public function staff_adjust_since( int $user_id, string $after ): int {
        if ( $user_id < 1 ) {
            return 0;
        }

        return $this->sum_points(
            'user_id = %d AND type IN ( %s, %s ) AND ' . $this->tier_points_sql( '' ) . ' AND ( reference_type IS NULL OR reference_type <> %s ) AND created_at > %s',
            [ $user_id, LedgerType::ADJUST, LedgerType::CORRECTION, ReferenceType::REFUND, $after ]
        );
    }

    /**
     * A row's created_at as SQL, except a refund restore's, which is the created_at of the REFUND_EARN rows it
     * undoes, so a closed period's cut-off keeps or drops a refund and its restore together.
     *
     * @param string $row A table alias from this class only, never input.
     */
    private function restore_follows_refund_sql( string $row ): string {
        $table = esc_sql( $this->table() );

        return sprintf(
            "COALESCE( CASE WHEN %1\$s.type = '%2\$s' AND %1\$s.reference_type = '%3\$s' THEN ( SELECT MIN(f.created_at) FROM `%5\$s` f
               WHERE f.type = '%4\$s' AND f.user_id = %1\$s.user_id AND f.reference_type = %1\$s.reference_type AND f.reference_id = %1\$s.reference_id
               AND f.order_id <=> %1\$s.order_id AND f.campaign_id <=> %1\$s.campaign_id ) END, %1\$s.created_at )",
            $row,
            esc_sql( LedgerType::ADJUST ),
            esc_sql( ReferenceType::REFUND ),
            esc_sql( LedgerType::REFUND_EARN ),
            $table
        );
    }

    /**
     * Whether a ledger row counts toward tier points, as SQL: its stored choice, else whether its type
     * feeds lifetime_earned. The SQL twin of LedgerType::counts_toward_tier().
     *
     * @param string $row A table alias from this class only, never input; '' for none.
     */
    private function tier_points_sql( string $row ): string {
        $col = '' === $row ? '' : $row . '.';

        return sprintf(
            "COALESCE( %1\$scounts_toward_tier, %1\$stype IN ( '%2\$s' ) )",
            $col,
            implode( "', '", array_map( 'esc_sql', LedgerType::lifetime_earned_types() ) )
        );
    }

    /**
     * Whether a ledger row is a clawback, as SQL over alias $row: a REFUND_EARN row, or the
     * ADJUST row referencing a refund that restores one.
     *
     * @param string $row A table alias from this class only, never input.
     */
    private function clawback_row_sql( string $row ): string {
        return sprintf(
            "( %1\$s.type = '%2\$s' OR ( %1\$s.type = '%3\$s' AND %1\$s.reference_type = '%4\$s' ) )",
            $row,
            esc_sql( LedgerType::REFUND_EARN ),
            esc_sql( LedgerType::ADJUST ),
            esc_sql( ReferenceType::REFUND )
        );
    }

    /**
     * The one clawback ↔ earn match rule, as SQL over two aliases of this table. A clawback
     * copies its earn's user, order and campaign, so an order earn is matched by order and
     * campaign (NULL-safe: one earn row per trigger), and a milestone earn also by its step's key qualifier
     * (one row per step). Any other earn is matched by its reference, and a review also by its key qualifier
     * (one row per approval that paid). Nothing stores the reversed earn's id.
     *
     * @param string $claw An alias from this class only, never input.
     * @param string $earn An alias from this class only, never input.
     */
    private function clawback_match_sql( string $claw, string $earn ): string {
        return $this->clawback_row_sql( $claw ) . sprintf(
            " AND %2\$s.type = '%3\$s' AND %1\$s.user_id = %2\$s.user_id
             AND (
               ( %2\$s.order_id IS NOT NULL AND %1\$s.order_id = %2\$s.order_id AND %1\$s.campaign_id <=> %2\$s.campaign_id
                 AND ( %2\$s.source <> '%4\$s' OR SUBSTRING_INDEX( %1\$s.idempotency_key, ':', -1 ) = SUBSTRING_INDEX( %2\$s.idempotency_key, ':', -1 ) ) )
               OR ( %2\$s.order_id IS NULL AND %1\$s.reference_type = %2\$s.reference_type AND %1\$s.reference_id = %2\$s.reference_id
                 AND ( %2\$s.source <> '%5\$s' OR SUBSTRING_INDEX( %1\$s.idempotency_key, ':', -1 ) = SUBSTRING_INDEX( %2\$s.idempotency_key, ':', -1 ) ) )
             )",
            $claw,
            $earn,
            esc_sql( LedgerType::EARN ),
            esc_sql( LedgerSource::MILESTONE ),
            esc_sql( LedgerSource::REVIEW )
        );
    }

    /**
     * One user's history, newest first, narrowed by the drawer's filters.
     *
     * @param array $args AbstractRepository::paginate() args plus history_where()'s
     *                    `types`/`search`/`after`/`before`.
     * @return array{items: LedgerEntry[], total: int, page: int, per_page: int}
     */
    public function paginate_for_user( int $user_id, array $args = [] ): array {
        global $wpdb;

        $args['where'] = array_merge(
            [ $wpdb->prepare( 'user_id = %d', $user_id ) ],
            $this->history_where( $args )
        );

        if ( ! isset( $args['orderby'] ) ) {
            $args['orderby'] = 'id';
        }

        return $this->paginate( $args );
    }

    /**
     * A user's newest rows, without paginate()'s COUNT(*): for a caller that never shows a total.
     *
     * @return LedgerEntry[]
     */
    public function latest_for_user( int $user_id, int $limit ): array {
        return $this->select_entries( 'user_id = %d', [ $user_id ], max( 1, $limit ), true );
    }

    /**
     * Moves a user's rows to $to: the user segment of each idempotency key, a reference to the user and both notes go with them.
     * Points and balance_after are untouched, so every total stays the same.
     *
     * @throws QueryException When the write fails.
     */
    public function reassign_user( int $from, int $to ): void {
        $this->reassign_user_rows(
            $from,
            $to,
            'user_id',
            // A row that references the user carries the id twice in its key: `<type>:<user>:user:<user>:<qualifier>`.
            ", idempotency_key = CASE WHEN reference_type = %s THEN CONCAT( SUBSTRING_INDEX( idempotency_key, ':', 1 ), ':', %d, ':', %s, ':', %d, ':', SUBSTRING_INDEX( idempotency_key, ':', -1 ) )"
                . " ELSE CONCAT( SUBSTRING_INDEX( idempotency_key, ':', 1 ), ':', %d, SUBSTRING( idempotency_key, CHAR_LENGTH( SUBSTRING_INDEX( idempotency_key, ':', 2 ) ) + 1 ) ) END"
                . ', reference_id = CASE WHEN reference_type = %s THEN %d ELSE reference_id END, note = NULL, customer_note = NULL',
            [ ReferenceType::USER, $to, ReferenceType::USER, $to, $to, ReferenceType::USER, $to ]
        );
    }

    /** COUNT(*) of a user's ledger rows, cheaper than paginate_for_user() when only the total is needed. */
    public function count_for_user( int $user_id ): int {
        return $this->count_where_user( $user_id );
    }

    /**
     * Row count per raw `LedgerType` over a user's whole history. Types with
     * no rows are absent. Grouping into filter groups is the caller's.
     *
     * @return array<string, int>
     */
    public function count_by_type_for_user( int $user_id ): array {
        global $wpdb;

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT type, COUNT(*) AS row_count FROM `' . esc_sql( $this->table() ) . '` WHERE user_id = %d GROUP BY type',
                $user_id
            ),
            ARRAY_A
        );

        $counts = [];

        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $counts[ (string) $row['type'] ] = (int) $row['row_count'];
        }

        return $counts;
    }

    /**
     * A user's positive rows, newest first, read in pages until their points cover $cover: what
     * Services\LotService needs to rebuild that balance's lots. Ordered by id, which orders history.
     *
     * @return array<int, array{id: int, points: int, created_at: string}>
     */
    public function positive_rows_newest_first( int $user_id, int $cover ): array {
        global $wpdb;

        $rows    = [];
        $sum     = 0;
        $before  = PHP_INT_MAX;
        $page_sz = 500;

        while ( $sum < $cover ) {
            $page = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
                $wpdb->prepare(
                    'SELECT id, points, created_at FROM `' . esc_sql( $this->table() ) . '`
                     WHERE user_id = %d AND points > 0 AND id < %d ORDER BY id DESC LIMIT %d',
                    $user_id,
                    $before,
                    $page_sz
                ),
                ARRAY_A
            );

            foreach ( is_array( $page ) ? $page : [] as $row ) {
                $rows[] = [
                    'id'         => (int) $row['id'],
                    'points'     => (int) $row['points'],
                    'created_at' => (string) $row['created_at'],
                ];
                $sum   += (int) $row['points'];
                $before = (int) $row['id'];

                if ( $sum >= $cover ) {
                    break;
                }
            }

            if ( ! is_array( $page ) || count( $page ) < $page_sz ) {
                break;
            }
        }

        return $rows;
    }

    /** SUM(points) for a user, the ledger-side half of the balance invariant. Reserved for a rebuild tool. */
    public function sum_points_for_user( int $user_id ): int {
        return $this->sum_points( 'user_id = %d', [ $user_id ] );
    }

    /**
     * A user's lifetime_earned as it stood before $before: the signed SUM of
     * lifetime_earned_types() rows created strictly earlier. The same rule as
     * customers.lifetime_earned, frozen at a moment, so an event is scored
     * without the points it (or anything after it) produced.
     *
     * @param string $before UTC MySQL datetime. A row at this exact second is excluded.
     */
    public function lifetime_earned_before( int $user_id, string $before ): int {
        return $this->sum_types( $user_id, LedgerType::lifetime_earned_types(), '<', $before );
    }

    /**
     * Net points a user earned in rows created at or after $from: the signed SUM of
     * lifetime_earned_types() rows, the same rule as customers.lifetime_earned. 0 for a guest.
     *
     * @param string $from UTC MySQL datetime. A row at this exact second is included.
     */
    public function earned_since( int $user_id, string $from ): int {
        return $user_id < 1 ? 0 : $this->sum_types( $user_id, LedgerType::lifetime_earned_types(), '>=', $from );
    }

    /**
     * Net points a user spent in rows created at or after $from: redeemed minus returned,
     * the same rule as customers.lifetime_redeemed. 0 for a guest.
     *
     * @param string $from UTC MySQL datetime. A row at this exact second is included.
     */
    public function redeemed_since( int $user_id, string $from ): int {
        return $user_id < 1 ? 0 : -$this->sum_types( $user_id, LedgerType::lifetime_redeemed_types(), '>=', $from );
    }

    /**
     * Signed SUM(points) of a user's rows of $types created on one side of $at.
     *
     * @param string[] $types
     * @param string   $op    '<' or '>=', a literal from this class only, never input.
     * @param string   $at    UTC MySQL datetime.
     */
    private function sum_types( int $user_id, array $types, string $op, string $at ): int {
        return $this->sum_points(
            "user_id = %d AND created_at {$op} %s AND type IN (" . Sql::in_placeholders( $types ) . ')',
            array_merge( [ $user_id, $at ], $types )
        );
    }

    /**
     * Points issued to a user (issued_row_sql()) in rows created strictly after $after: the launcher's
     * "You earned 40 new points." since the shopper last opened it (NewPointsNotice).
     *
     * @param string $after UTC MySQL datetime. A row at this exact second is excluded.
     */
    public function issued_since( int $user_id, string $after ): int {
        [ $issued, $types ] = self::issued_row_sql();

        return $this->sum_points( 'user_id = %d AND created_at > %s AND ' . $issued, array_merge( [ $user_id, $after ], $types ) );
    }

    /**
     * The one definition of an "issued" ledger row, a positive row of an earn
     * type, as a prepared-SQL fragment plus the values it binds. Every SUM or
     * COUNT of points issued interpolates this, so the campaign list, the
     * performance page and the dashboard cannot disagree about what counts as
     * issued. `$prefix` qualifies the columns inside a join (`'l.'`).
     *
     * @return array{0: string, 1: string[]} The fragment and the types it binds, in order.
     */
    public static function issued_row_sql( string $prefix = '' ): array {
        $types = LedgerType::lifetime_earned_types();

        return [ "{$prefix}points > 0 AND {$prefix}type IN (" . Sql::in_placeholders( $types ) . ')', $types ];
    }

    /**
     * Points issued and row count per campaign. `points` sums only issued rows
     * (issued_row_sql()). `count` is every row of any type: the delete guard
     * needs "has any row ever named this campaign", which `points` cannot
     * answer once a campaign's awards are refunded. An id with no rows is absent.
     *
     * @param int[] $campaign_ids
     * @return array<int, array{points: int, count: int}>
     */
    public function totals_by_campaign( array $campaign_ids ): array {
        if ( empty( $campaign_ids ) ) {
            return [];
        }

        global $wpdb;

        list( $issued, $types ) = self::issued_row_sql();

        $ids = array_map( 'intval', $campaign_ids );
        $in  = Sql::in_placeholders( $ids, '%d' );

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in and $issued carry placeholder lists; every value is bound below.
        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                "SELECT campaign_id, COALESCE(SUM(CASE WHEN {$issued} THEN points ELSE 0 END), 0) AS points, COUNT(*) AS row_count
                 FROM `" . esc_sql( $this->table() ) . "`
                 WHERE campaign_id IN ({$in})
                 GROUP BY campaign_id",
                array_merge( $types, $ids )
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        $totals = [];

        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $totals[ (int) $row['campaign_id'] ] = [
                'points' => (int) $row['points'],
                'count'  => (int) $row['row_count'],
            ];
        }

        return $totals;
    }

    /**
     * Rows of any type naming the campaign, as a locking read: inside delete_item()'s transaction a
     * plain read would see its snapshot and miss a row committed since.
     *
     * @throws QueryException When the read fails, e.g. a lock wait timeout.
     */
    public function count_for_campaign_locked( int $campaign_id ): int {
        global $wpdb;

        $count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a locking read must reach the database, never a cache.
            $wpdb->prepare(
                'SELECT COUNT(*) FROM `' . esc_sql( $this->table() ) . '` WHERE campaign_id = %d LOCK IN SHARE MODE',
                $campaign_id
            )
        );

        if ( '' !== $wpdb->last_error ) {
            throw new QueryException( 'select', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (count_for_campaign_locked)' ) );
        }

        return (int) $count;
    }

    /**
     * Prepared WHERE fragments for the ledger filters: the drawer's, and any store-wide list.
     * Columns are unqualified, so a caller that joins another table must not join one that shares them.
     *
     * Row descriptions ("Earned on order #6730") are composed client-side, so
     * search can only reach what is stored: a bare or `#`-prefixed number is
     * also an exact `order_id`, and any text matches the admin's `note`.
     *
     * @param array{types?: string[], search?: string, from?: string, to?: string} $args
     *        `from`/`to` are site-calendar `Y-m-d` days, both inclusive.
     * @return string[] Already-prepared fragments, for AbstractRepository::paginate()'s `where`.
     */
    public function history_where( array $args ): array {
        global $wpdb;

        $where = [];
        $types = $args['types'] ?? [];

        if ( ! empty( $types ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholder list only; values bound here.
            $where[] = $wpdb->prepare( 'type IN (' . Sql::in_placeholders( $types ) . ')', $types );
        }

        $where = array_merge( $where, $this->site_day_range_where( $args['from'] ?? '', $args['to'] ?? '' ) );

        $search = trim( $args['search'] ?? '' );

        if ( '' !== $search ) {
            $note_like_sql = $this->like_fragment( 'note', $search );
            $order_number  = ltrim( $search, '#' );

            $where[] = ctype_digit( $order_number )
                ? '(' . $wpdb->prepare( 'order_id = %d', (int) $order_number ) . ' OR ' . $note_like_sql . ')'
                : $note_like_sql;
        }

        return $where;
    }

    /**
     * SUM(points) over the rows a prepared WHERE fragment matches, or 0 when none.
     *
     * @param string $where      Placeholders only. Every value arrives in $values.
     * @param bool   $is_locking Read the latest committed rows and share-lock them, for callers inside a transaction.
     */
    private function sum_points( string $where, array $values, bool $is_locking = false ): int {
        global $wpdb;

        $lock_sql = $is_locking ? ' LOCK IN SHARE MODE' : '';

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where carries placeholders only; every value is bound here.
        return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare( 'SELECT COALESCE(SUM(points), 0) FROM `' . esc_sql( $this->table() ) . "` WHERE {$where}{$lock_sql}", $values )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    }

    /**
     * Rows a prepared WHERE fragment matches, oldest first.
     *
     * @param string $where Placeholders only. Every value arrives in $values.
     * @param int    $limit 0 for no limit.
     * @return LedgerEntry[]
     */
    private function select_entries( string $where, array $values, int $limit = 0, bool $is_newest_first = false ): array {
        global $wpdb;

        $limit_sql = $limit > 0 ? ' LIMIT ' . $limit : '';
        $order_sql = $is_newest_first ? 'DESC' : 'ASC';

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where carries placeholders only; every value is bound here.
        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare( 'SELECT * FROM `' . esc_sql( $this->table() ) . "` WHERE {$where} ORDER BY id {$order_sql}{$limit_sql}", $values ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        return array_map( [ $this, 'hydrate' ], is_array( $rows ) ? $rows : [] );
    }
}
