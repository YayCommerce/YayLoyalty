<?php
namespace YayLoyalty\Repositories;

use YayLoyalty\Database\QueryException;
use YayLoyalty\Database\Transaction;
use YayLoyalty\Enums\LotStatus;
use YayLoyalty\Models\Customer;
use YayLoyalty\Utils\AnonymousId;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Sql;
use YayLoyalty\Utils\Table;

defined( 'ABSPATH' ) || exit;

/** yayloyalty_customers. Readers that must not write depend on CustomerReader instead. */
class CustomerRepository extends AbstractRepository implements CustomerReader {

    /** @var array<int, true> Users assign_referral_code() is running for. */
    private static array $assigning = [];

    /**
     * Sort key → join-qualified ORDER BY expression for the admin list.
     * Separate from sortable_columns(): these need the table aliases. Keep in
     * sync with CustomerRowSort::KEYS.
     */
    private const LIST_ORDER_COLUMNS = [
        'name'          => 'u.display_name',
        'balance'       => 'c.balance',
        'pending'       => 'c.pending_points',
        'lifetime'      => 'c.lifetime_earned',
        'last_activity' => 'c.last_activity_at',
        'expires'       => 'c.expires_at',
        'tier'          => 'c.tier_id',
    ];

    /** A list row's columns, read from the customers table as `c` and wp_users as `u`. */
    private const LIST_ROW_COLUMNS = 'c.user_id, u.display_name AS name, u.user_email AS email,
                        c.balance, c.pending_points, c.lifetime_earned,
                        c.last_activity_at, c.expires_at, c.tier_id';

    protected function table_slug(): string {
        return 'customers';
    }

    protected function model_class(): string {
        return Customer::class;
    }

    protected function primary_key(): string {
        return 'user_id';
    }

    protected function sortable_columns(): array {
        return [ 'user_id', 'balance', 'lifetime_earned', 'lifetime_redeemed', 'last_activity_at', 'joined_at' ];
    }

    /**
     * The sites of the network that hold a row for this user. Reads each site's table without switching to it,
     * since a network can have thousands; a site without the table is skipped.
     *
     * @return int[]
     */
    public function site_ids_with( int $user_id ): array {
        global $wpdb;

        $site_ids = [];
        $suppress = $wpdb->suppress_errors( true );
        $all_ids  = get_sites(
            [
                'fields' => 'ids',
                'number' => 0,
            ]
        );

        foreach ( $all_ids as $site_id ) {
            $table = $wpdb->get_blog_prefix( (int) $site_id ) . Table::PREFIX . $this->table_slug();
            $found = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
                $wpdb->prepare( 'SELECT user_id FROM `' . esc_sql( $table ) . '` WHERE user_id = %d', $user_id )
            );

            if ( null !== $found ) {
                $site_ids[] = (int) $site_id;
            }
        }

        $wpdb->suppress_errors( $suppress );

        return $site_ids;
    }

    public function find_by_user_id( int $user_id ): ?Customer {
        $model = $this->find( $user_id );

        return $model instanceof Customer ? $model : null;
    }

    /** The existing user whose member row holds $code, or null. A deleted account's row outlives it, so users is joined. */
    public function find_user_by_referral_code( string $code ): ?int {
        global $wpdb;

        $user_id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT c.user_id FROM `' . esc_sql( $this->table() ) . '` c INNER JOIN `' . esc_sql( $wpdb->users ) . '` u ON u.ID = c.user_id WHERE c.referral_code = %s LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the tables are escaped identifiers.
                $code
            )
        );

        return null === $user_id ? null : (int) $user_id;
    }

    /** The member's referral code, or null when none was created yet. */
    public function find_referral_code( int $user_id ): ?string {
        global $wpdb;

        $code = $wpdb->get_var( $wpdb->prepare( 'SELECT referral_code FROM `' . esc_sql( $this->table() ) . '` WHERE user_id = %d', $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; the identifier is escaped.

        return is_string( $code ) && '' !== $code ? $code : null;
    }

    /**
     * The member's referral code, created on first use: 8 characters with no look-alikes, never their name.
     *
     * @throws QueryException When no code could be stored.
     */
    public function assign_referral_code( int $user_id ): string {
        self::$assigning[ $user_id ] = true;

        try {
            return $this->store_referral_code( $user_id );
        } finally {
            unset( self::$assigning[ $user_id ] );
        }
    }

    /** Whether assign_referral_code() is running for this user, so a listener on the row it creates can skip. */
    public static function is_assigning_referral_code( int $user_id ): bool {
        return isset( self::$assigning[ $user_id ] );
    }

    /** @throws QueryException When no code could be stored. */
    private function store_referral_code( int $user_id ): string {
        global $wpdb;

        $table = esc_sql( $this->table() );

        for ( $attempt = 0; $attempt < 6; $attempt++ ) {
            $code = $this->find_referral_code( $user_id );

            if ( null !== $code ) {
                return $code;
            }

            if ( 5 === $attempt ) {
                break;
            }

            // Read first: most customers already have a row and a code, so the upsert is skipped.
            if ( 0 === $attempt ) {
                $this->ensure_row( $user_id );
            }

            $suppressed = $wpdb->suppress_errors( true );
            $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET referral_code = %s WHERE user_id = %d AND referral_code IS NULL", self::random_referral_code(), $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; the identifier is escaped.
            $wpdb->suppress_errors( $suppressed );
        }

        throw new QueryException( 'assign referral code', '', esc_html( $this->table() ) );
    }

    private static function random_referral_code(): string {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code     = '';

        for ( $i = 0; $i < 8; $i++ ) {
            $code .= $alphabet[ wp_rand( 0, strlen( $alphabet ) - 1 ) ];
        }

        return $code;
    }

    /**
     * Ensures a row exists without racing. Create-then-lock, never
     * check-then-create: FOR UPDATE on a missing row takes a gap lock, so two
     * first-touch requests would both insert. The `user_id = user_id`
     * assignment is a no-op that leaves an existing row untouched.
     *
     * @throws QueryException When the write fails.
     */
    public function ensure_row( int $user_id ): void {
        global $wpdb;

        $now = Dates::now();

        $sql = $wpdb->prepare(
            'INSERT INTO `' . esc_sql( $this->table() ) . '`
                (user_id, balance, pending_points, lifetime_earned, lifetime_redeemed, joined_at, updated_at)
             VALUES (%d, 0, 0, 0, 0, %s, %s)
             ON DUPLICATE KEY UPDATE user_id = user_id',
            $user_id,
            $now,
            $now
        );

        $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- a direct query on the plugin's own table; $sql is prepared above.

        if ( false === $result ) {
            throw new QueryException( 'insert', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (ensure_row)' ) );
        }

        // 1 row affected is a new row; 0 is the no-op update of an existing one.
        if ( 1 === $result ) {
            /**
             * Fires once, when the customer's row is first created.
             *
             * @param int $user_id The customer.
             */
            Transaction::after_commit(
                static function () use ( $user_id ): void {
                    do_action( 'yayloyalty_customer_created', $user_id );
                }
            );
        }
    }

    /**
     * ensure_row() then lock_and_get(), in the only safe order: materialise before locking, because a missing
     * row gap-locks and two first-touch writers both insert. Call inside a transaction.
     *
     * @throws QueryException When a write or the locking read fails.
     */
    public function ensure_and_lock( int $user_id ): Customer {
        $this->ensure_row( $user_id );

        return $this->lock_and_get( $user_id );
    }

    /**
     * Reads the row under a row lock. Inside a transaction, after ensure_row(): a missing row would gap-lock instead.
     *
     * @throws QueryException When the row is missing after ensure_row().
     */
    public function lock_and_get( int $user_id ): Customer {
        global $wpdb;

        $customer = $this->find_for_update( $user_id );

        if ( null === $customer ) {
            throw new QueryException(
                'select',
                esc_html( $wpdb->last_error ),
                esc_html( sprintf( '%s: no row to lock for user %d — was ensure_row() called?', $this->table(), $user_id ) )
            );
        }

        return $customer;
    }

    /**
     * The row under a row lock, or null when it is gone. Call inside a transaction.
     *
     * @throws QueryException When the read fails, such as a lock wait timeout.
     */
    public function find_for_update( int $user_id ): ?Customer {
        global $wpdb;

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a locking read must reach the database, never a cache.
            $wpdb->prepare(
                'SELECT * FROM `' . esc_sql( $this->table() ) . '` WHERE user_id = %d FOR UPDATE',
                $user_id
            ),
            ARRAY_A
        );

        if ( ! is_array( $row ) && '' !== $wpdb->last_error ) {
            throw new QueryException( 'select', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (find_for_update)' ) );
        }

        return is_array( $row ) ? Customer::from_row( $row ) : null;
    }

    /**
     * Applies a ledger row's effects to the cached aggregates. Relative
     * arithmetic (balance = balance + ?), so it is correct even without the
     * row lock. Which deltas a row counts toward is decided by the caller.
     *
     * @param int         $balance_delta           Signed.
     * @param int         $lifetime_earned_delta   Signed.
     * @param int         $lifetime_redeemed_delta Signed.
     * @param string|null $activity_at             Set to touch last_activity_at.
     * @throws QueryException When the write fails.
     */
    public function apply_delta(
        int $user_id,
        int $balance_delta,
        int $lifetime_earned_delta,
        int $lifetime_redeemed_delta,
        ?string $activity_at = null
    ): void {
        global $wpdb;

        $sets   = [
            'balance = balance + %d',
            'lifetime_earned = lifetime_earned + %d',
            'lifetime_redeemed = lifetime_redeemed + %d',
            'updated_at = %s',
        ];
        $values = [
            $balance_delta,
            $lifetime_earned_delta,
            $lifetime_redeemed_delta,
            Dates::now(),
        ];

        if ( null !== $activity_at ) {
            $sets[]   = 'last_activity_at = %s';
            $values[] = $activity_at;
        }

        $values[] = $user_id;

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $sets contains only literal fragments defined in this method; all values are bound.
        $sql = $wpdb->prepare(
            'UPDATE `' . esc_sql( $this->table() ) . '` SET ' . implode( ', ', $sets ) . ' WHERE user_id = %d',
            $values
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

        $result = $wpdb->query( $sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- a direct query on the plugin's own table; $sql is prepared above.

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (apply_delta)' ) );
        }
    }

    /**
     * The next unused anonymous id, read under a lock so two erases never take the same one. Call inside a transaction.
     *
     * @throws QueryException When the read fails.
     */
    public function next_anonymous_id(): int {
        global $wpdb;

        $max = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a locking read must reach the database, never a cache.
            $wpdb->prepare(
                'SELECT MAX(user_id) FROM `' . esc_sql( $this->table() ) . '` WHERE user_id >= %d FOR UPDATE',
                AnonymousId::BASE
            )
        );

        if ( '' !== $wpdb->last_error ) {
            throw new QueryException( 'select', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (next_anonymous_id)' ) );
        }

        return null === $max ? AnonymousId::BASE : (int) $max + 1;
    }

    /**
     * Moves the member row to $to without its birthday, referral code or pending points.
     *
     * @throws QueryException When the write fails.
     */
    public function reassign_user( int $from, int $to ): void {
        $this->reassign_user_rows(
            $from,
            $to,
            'user_id',
            ', birthday_month = NULL, birthday_day = NULL, referral_code = NULL, pending_points = 0, updated_at = %s',
            [ Dates::now() ]
        );
    }

    /**
     * Sets customers.expires_at, null for none. LedgerService calls it under the row lock.
     *
     * @throws QueryException When the write fails.
     */
    public function set_expires_at( int $user_id, ?string $expires_at ): void {
        $this->update( $user_id, [ 'expires_at' => $expires_at ], [ '%s' ] );
    }

    /**
     * Stores a birthday, creating the row for a customer who has none yet. Null for both clears it.
     *
     * @throws QueryException When a write fails.
     */
    public function set_birthday( int $user_id, ?int $month, ?int $day ): void {
        $this->ensure_row( $user_id );
        $this->update(
            $user_id,
            [
                'birthday_month' => $month,
                'birthday_day'   => $day,
                'updated_at'     => Dates::now(),
            ],
            [ '%d', '%d', '%s' ]
        );
    }

    /** The tier columns set_tier_state() may write, with their formats. */
    private const TIER_COLUMNS = [
        'tier_id'             => '%d',
        'tier_evaluated_at'   => '%s',
        'tier_progress_value' => '%s',
        'tier_achieved_at'    => '%s',
        'tier_manual_id'      => '%d',
        'tier_manual_until'   => '%s',
        'tier_held_until'     => '%s',
        'tier_held_from'      => '%s',
    ];

    /**
     * The only write to the tier columns. Called only by Pro\Services\TierEvaluator, under the customer row
     * lock (D20 in the tiers design). A null value writes SQL NULL.
     *
     * @param array<string, int|string|null> $columns Any of TIER_COLUMNS' keys.
     * @throws \InvalidArgumentException When $columns names any other column.
     * @throws QueryException When the write fails.
     */
    public function set_tier_state( int $user_id, array $columns ): void {
        $unknown = array_diff( array_keys( $columns ), array_keys( self::TIER_COLUMNS ) );

        if ( [] !== $unknown ) {
            throw new \InvalidArgumentException( esc_html( 'YayLoyalty: set_tier_state() writes tier columns only, not ' . implode( ', ', $unknown ) . '.' ) );
        }

        if ( [] === $columns ) {
            return;
        }

        $format = [];

        foreach ( array_keys( $columns ) as $column ) {
            $format[] = self::TIER_COLUMNS[ $column ];
        }

        $this->update( $user_id, $columns, $format );
    }

    /**
     * The next customers by ascending user id after $after_user_id, so a batched run can resume.
     *
     * @return int[]
     */
    public function user_ids_after( int $after_user_id, int $limit ): array {
        global $wpdb;

        $ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT user_id FROM `' . esc_sql( $this->table() ) . '` WHERE user_id > %d ORDER BY user_id ASC LIMIT %d',
                $after_user_id,
                $limit
            )
        );

        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /** Customers with a user id up to and including $user_id: a batched run's progress. */
    public function count_up_to( int $user_id ): int {
        global $wpdb;

        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT COUNT(*) FROM `' . esc_sql( $this->table() ) . '` WHERE user_id <= %d',
                $user_id
            )
        );
    }

    /**
     * Customers whose manual tier floor has an end at or before $now.
     *
     * @return int[]
     */
    public function floor_ended_user_ids( string $now, int $limit ): array {
        global $wpdb;

        $ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT user_id FROM `' . esc_sql( $this->table() ) . '`
                 WHERE tier_manual_id IS NOT NULL AND tier_manual_until IS NOT NULL AND tier_manual_until <= %s
                 ORDER BY user_id LIMIT %d',
                $now,
                $limit
            )
        );

        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /**
     * Customers with a tier whose rolling hold ends at or before $now, earliest end first.
     *
     * @return int[]
     */
    public function hold_ended_user_ids( string $now, int $limit ): array {
        global $wpdb;

        $ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT user_id FROM `' . esc_sql( $this->table() ) . '`
                 WHERE tier_id IS NOT NULL AND tier_held_until IS NOT NULL AND tier_held_until <= %s
                 ORDER BY tier_held_until, user_id LIMIT %d',
                $now,
                $limit
            )
        );

        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /**
     * Customers whose birthday is one of $days, with that birthday, by ascending user id after $after_user_id,
     * so a batched run can resume.
     *
     * @param array<int, array{month: int, day: int}> $days BirthdayWindow::due_days().
     * @return array<int, array{user_id: int, month: int, day: int}>
     */
    public function birthdays_on( array $days, int $after_user_id, int $limit ): array {
        global $wpdb;

        if ( [] === $days ) {
            return [];
        }

        $matches = [];
        $values  = [ $after_user_id ];

        foreach ( $days as $date ) {
            $matches[] = '( birthday_month = %d AND birthday_day = %d )';
            $values[]  = $date['month'];
            $values[]  = $date['day'];
        }

        $values[]  = $limit;
        $match_sql = implode( ' OR ', $matches );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $match_sql holds only placeholders, and $values binds them: the sniff cannot count through it.
        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT user_id, birthday_month, birthday_day FROM `' . esc_sql( $this->table() ) . "` WHERE user_id > %d AND ( {$match_sql} ) ORDER BY user_id LIMIT %d",
                $values
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        return array_map(
            static function ( array $row ): array {
                return [
                    'user_id' => (int) $row['user_id'],
                    'month'   => (int) $row['birthday_month'],
                    'day'     => (int) $row['birthday_day'],
                ];
            },
            is_array( $rows ) ? $rows : []
        );
    }

    /**
     * Customers with a balance whose expiry is due at $now, soonest first.
     *
     * @return int[]
     */
    public function due_user_ids( string $now, int $limit ): array {
        global $wpdb;

        $ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT user_id FROM `' . esc_sql( $this->table() ) . '`
                 WHERE expires_at IS NOT NULL AND expires_at <= %s AND balance > 0 ORDER BY expires_at LIMIT %d',
                $now,
                $limit
            )
        );

        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /**
     * Customers due an inactivity expiry reminder at $now (reminder_due_sql()), soonest first.
     *
     * @return int[]
     */
    public function reminder_due_user_ids( string $now, string $horizon, int $limit ): array {
        global $wpdb;

        list( $due_sql, $due_values ) = self::reminder_due_sql( $now, $horizon );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $due_sql holds only placeholders; its values are bound.
        $ids = $wpdb->get_col( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT user_id FROM `' . esc_sql( $this->table() ) . "` WHERE {$due_sql} ORDER BY expires_at LIMIT %d",
                array_merge( $due_values, [ $limit ] )
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /**
     * Claims $user_id's inactivity reminder: reads the balance and date, then stamps reminder_sent_at = $now
     * and reminder_for = that date only while the row still holds those values and is still due. Of two
     * racing runs only one gets the row, and a write landing in between leaves it unclaimed for the next
     * run. Returns what to remind about, or null when not claimed.
     *
     * @return array{points: int, expires_at: string, is_single_date: bool}|null The whole balance, on one date.
     * @throws QueryException When the write fails.
     */
    public function claim_reminder( int $user_id, string $now, string $horizon ): ?array {
        global $wpdb;

        $customer   = $this->find_by_user_id( $user_id );
        $expires_at = null !== $customer ? $customer->get_expires_at() : null;

        if ( null === $expires_at ) {
            return null;
        }

        list( $due_sql, $due_values ) = self::reminder_due_sql( $now, $horizon );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $due_sql holds only placeholders, and $due_values binds them: the sniff cannot count through it.
        $result = $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'UPDATE `' . esc_sql( $this->table() ) . "` SET reminder_sent_at = %s, reminder_for = expires_at
                 WHERE user_id = %d AND balance = %d AND expires_at = %s AND {$due_sql}",
                array_merge( [ $now, $user_id, $customer->get_balance(), $expires_at ], $due_values )
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (claim_reminder)' ) );
        }

        if ( 1 !== $result ) {
            return null;
        }

        return [
            'points'         => $customer->get_balance(),
            'expires_at'     => $expires_at,
            'is_single_date' => true,
        ];
    }

    /**
     * Records that a batch reminder went out at $now. Batch claims live on lots; this only dates the last one.
     *
     * @throws QueryException When the write fails.
     */
    public function mark_reminded( int $user_id, string $now ): void {
        $this->update( $user_id, [ 'reminder_sent_at' => $now ], [ '%s' ] );
    }

    /**
     * The one inactivity reminder rule, for the selector and the claim alike: a balance whose date falls
     * after $now and by $horizon, and that date not yet announced (reminder_for). Changing the timing never
     * re-announces a date; a date that moves is announced again once.
     *
     * @return array{0: string, 1: array<int, string|int>} SQL with placeholders, and their values.
     */
    private static function reminder_due_sql( string $now, string $horizon ): array {
        return [
            'balance > 0 AND expires_at > %s AND expires_at <= %s AND ( reminder_for IS NULL OR reminder_for <> expires_at )',
            [ $now, $horizon ],
        ];
    }

    /**
     * Clears every expiry date, for when expiry is turned off.
     *
     * @throws QueryException When the write fails.
     */
    public function clear_expiry(): void {
        global $wpdb;

        $result = $wpdb->query( 'UPDATE `' . esc_sql( $this->table() ) . '` SET expires_at = NULL WHERE expires_at IS NOT NULL' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- no values; the table name is escaped.

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (clear_expiry)' ) );
        }
    }

    /**
     * Recomputes every inactivity expiry after a settings change: last activity (or joining) + $days for
     * customers with a balance; NULL for the rest. With $keep, never sooner than $floor or the stored date.
     * Without it, only a customer with no stored date (expiry just turned on) gets the $floor; a stored
     * date moves to the new one even when that is already past.
     *
     * @param string $floor UTC MySQL datetime, now + the grace period.
     * @param bool   $keep  Whether the admin kept stored dates on shortening.
     * @throws QueryException When the write fails.
     */
    public function restamp_inactivity_expiry( int $days, string $floor, bool $keep ): void {
        global $wpdb;

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'UPDATE `' . esc_sql( $this->table() ) . '`
                 SET expires_at = IF(
                     balance > 0,
                     IF(
                         %d = 1 OR expires_at IS NULL,
                         GREATEST(DATE_ADD(COALESCE(last_activity_at, joined_at), INTERVAL %d DAY), CAST(%s AS DATETIME), COALESCE(expires_at, CAST(%s AS DATETIME))),
                         DATE_ADD(COALESCE(last_activity_at, joined_at), INTERVAL %d DAY)
                     ),
                     NULL
                 )',
                (int) $keep,
                $days,
                $floor,
                $floor,
                $days
            )
        );

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (restamp_inactivity_expiry)' ) );
        }
    }

    /**
     * Sets every customer's expiry to their soonest open lot's, for batch expiry; NULL with no open lot.
     *
     * @throws QueryException When the write fails.
     */
    public function restamp_expiry_from_lots(): void {
        global $wpdb;

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'UPDATE `' . esc_sql( $this->table() ) . '` c
                 SET c.expires_at = (SELECT MIN(l.expires_at) FROM `' . esc_sql( Table::name( 'lots' ) ) . '` l WHERE l.user_id = c.user_id AND l.status = %s)',
                LotStatus::OPEN
            )
        );

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (restamp_expiry_from_lots)' ) );
        }
    }

    /**
     * Moves customers.pending_points by a signed delta (stage +N, release or
     * discard −N). Relative arithmetic like apply_delta(). The caller holds
     * the row lock when it also writes the ledger. Never below zero.
     *
     * @throws QueryException When the write fails.
     */
    public function apply_pending_delta( int $user_id, int $delta ): void {
        global $wpdb;

        // The column is unsigned: MySQL rejects or wraps an underflow, so the floor is applied in SQL.
        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'UPDATE `' . esc_sql( $this->table() ) . '` SET pending_points = GREATEST(0, CAST(pending_points AS SIGNED) + %d), updated_at = %s WHERE user_id = %d',
                $delta,
                Dates::now(),
                $user_id
            )
        );

        if ( false === $result ) {
            throw new QueryException( 'update', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (apply_pending_delta)' ) );
        }
    }

    /**
     * The admin Customers list: search, filter, sort and paginate, LEFT JOINed with wp_users for name
     * and email. LEFT, not INNER: a deleted member's `customers` row must still appear. Its `u.*` columns
     * are NULL, and CustomerListFormatter::format_row() falls back to the `account_deleted` snapshot.
     * This is a read-side exception to the one-table rule, which is about write ownership.
     *
     * @param array<string, mixed>                                      $criteria CustomerRowFilters::to_criteria()'s shape.
     * @param array<string, mixed>                                      $order    CustomerRowSort::to_order()'s shape.
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function paginate_list( array $criteria, array $order, int $page, int $per_page ): array {
        global $wpdb;

        $page      = max( 1, $page );
        $per_page  = max( 1, min( $per_page, self::MAX_PER_PAGE ) );
        $total     = $this->count_list( $criteria );
        $where_sql = $this->list_where_sql( $criteria );
        $table     = esc_sql( $this->table() );
        $users     = esc_sql( $wpdb->users );

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $where_sql fragments are already prepared (see where_fragments()); identifiers are escaped above; only LIMIT/OFFSET are bound here.
        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT ' . self::LIST_ROW_COLUMNS . ' FROM `' . $table . '` c LEFT JOIN `' . $users . '` u ON u.ID = c.user_id'
                . $where_sql . ' ORDER BY ' . $this->order_by_sql( $order )
                . ' LIMIT %d OFFSET %d',
                $per_page,
                ( $page - 1 ) * $per_page
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

        return [
            'items'    => is_array( $rows ) ? $rows : [],
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
        ];
    }

    /**
     * Every user id paginate_list() would list, in its order.
     *
     * @param array<string, mixed> $criteria CustomerRowFilters::to_criteria()'s shape.
     * @param array<string, mixed> $order    CustomerRowSort::to_order()'s shape.
     * @return int[]
     * @throws QueryException When the read fails: an empty list would pass for a store with no customers.
     */
    public function list_ids( array $criteria, array $order ): array {
        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- list_where_sql()'s and order_by_sql()'s fragments are already prepared; identifiers are escaped.
        $ids = $wpdb->get_col( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            'SELECT c.user_id FROM `' . esc_sql( $this->table() ) . '` c LEFT JOIN `' . esc_sql( $wpdb->users ) . '` u ON u.ID = c.user_id'
            . $this->list_where_sql( $criteria ) . ' ORDER BY ' . $this->order_by_sql( $order )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

        $this->throw_on_read_error( 'list_ids' );

        return array_map( 'intval', $ids );
    }

    /**
     * paginate_list()'s rows for these users, in the order given; an id with no row is left out.
     *
     * @param int[] $user_ids
     * @return array<int, array<string, mixed>>
     * @throws QueryException When the read fails: the rows would be missing without a word.
     */
    public function list_rows( array $user_ids ): array {
        global $wpdb;

        if ( [] === $user_ids ) {
            return [];
        }

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            $wpdb->prepare(
                'SELECT ' . self::LIST_ROW_COLUMNS . ' FROM `' . esc_sql( $this->table() ) . '` c LEFT JOIN `' . esc_sql( $wpdb->users ) . '` u ON u.ID = c.user_id WHERE c.user_id IN (' . Sql::in_placeholders( $user_ids, '%d' ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the IN list is placeholders only; identifiers are escaped.
                ...$user_ids
            ),
            ARRAY_A
        );

        $this->throw_on_read_error( 'list_rows' );

        $by_id = array_column( (array) $rows, null, 'user_id' );

        return array_values( array_filter( array_map( fn( $id ) => $by_id[ $id ] ?? null, $user_ids ) ) );
    }

    /** @throws QueryException When the last read failed. */
    private function throw_on_read_error( string $method ): void {
        global $wpdb;

        if ( '' !== $wpdb->last_error ) {
            throw new QueryException( 'select', esc_html( $wpdb->last_error ), esc_html( $this->table() . ' (' . $method . ')' ) );
        }
    }

    /**
     * Customers per tier, for the tiers that have any.
     *
     * @return array<int, int> Tier id => customer count.
     */
    public function count_by_tier(): array {
        global $wpdb;

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            'SELECT tier_id, COUNT(*) AS members FROM `' . esc_sql( $this->table() ) . '` WHERE tier_id IS NOT NULL GROUP BY tier_id', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no values; the table name is escaped.
            ARRAY_A
        );

        $counts = [];

        foreach ( (array) $rows as $row ) {
            $counts[ (int) $row['tier_id'] ] = (int) $row['members'];
        }

        return $counts;
    }

    /**
     * Row count for one criteria set.
     *
     * @param array<string, mixed> $criteria CustomerRowFilters::to_criteria()'s shape.
     */
    public function count_list( array $criteria ): int {
        global $wpdb;

        $table = esc_sql( $this->table() );
        $users = esc_sql( $wpdb->users );

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- list_where_sql()'s fragments are already prepared; identifiers are escaped above.
        return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            'SELECT COUNT(*) FROM `' . $table . '` c LEFT JOIN `' . $users . '` u ON u.ID = c.user_id'
            . $this->list_where_sql( $criteria )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * What an adjust selection holds: the points still owed (positive balances only; balances below zero are not
     * liability) and whether any balance is below zero, of `$user_ids`, or of the rows `$criteria` matches when no
     * ids are given, minus `$exclude_ids`.
     *
     * @param array<string, mixed>|null $criteria    CustomerRowFilters::to_criteria()'s shape, or null for a ticked list.
     * @param int[]                     $user_ids    A ticked list; empty for "select all matching".
     * @param int[]                     $exclude_ids Rows unticked after "select all matching".
     * @return array{liability: int, has_negative: bool}
     */
    public function selection_liability( ?array $criteria, array $user_ids, array $exclude_ids ): array {
        global $wpdb;

        if ( null === $criteria && empty( $user_ids ) ) {
            return [
                'liability'    => 0,
                'has_negative' => false,
            ];
        }

        $where = null === $criteria ? [] : $this->where_fragments( $criteria );

        if ( ! empty( $user_ids ) ) {
            $where[] = $wpdb->prepare( 'c.user_id IN (' . Sql::in_placeholders( $user_ids, '%d' ) . ')', ...$user_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the IN list is placeholders only.
        }

        if ( ! empty( $exclude_ids ) ) {
            $where[] = $wpdb->prepare( 'c.user_id NOT IN (' . Sql::in_placeholders( $exclude_ids, '%d' ) . ')', ...$exclude_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the IN list is placeholders only.
        }

        $table = esc_sql( $this->table() );
        // Only the filters' search reads the users table; a ticked list needs no join.
        $join = null === $criteria ? '' : ' LEFT JOIN `' . esc_sql( $wpdb->users ) . '` u ON u.ID = c.user_id';

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- every fragment is prepared above or a literal; identifiers are escaped.
        $row = $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- a direct query: the plugin's own table has no WordPress API.
            'SELECT COALESCE(SUM(CASE WHEN c.balance > 0 THEN c.balance ELSE 0 END), 0) AS liability, COALESCE(MAX(c.balance < 0), 0) AS has_negative FROM `' . $table . '` c' . $join
            . ( empty( $where ) ? '' : ' WHERE ' . implode( ' AND ', $where ) ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

        return [
            'liability'    => (int) ( $row['liability'] ?? 0 ),
            'has_negative' => ! empty( $row['has_negative'] ),
        ];
    }

    private function list_where_sql( array $criteria ): string {
        $where = $this->where_fragments( $criteria );

        return empty( $where ) ? '' : ' WHERE ' . implode( ' AND ', $where );
    }

    /**
     * Every fragment is prepared here or a literal, never a raw criteria value.
     *
     * @param array<string, mixed> $criteria
     * @return string[]
     */
    private function where_fragments( array $criteria ): array {
        global $wpdb;

        $where = [];

        if ( empty( $criteria['include_erased'] ) ) {
            $where[] = $wpdb->prepare( 'c.user_id < %d', AnonymousId::BASE );
        }

        if ( '' !== $criteria['search'] ) {
            $like    = '%' . $wpdb->esc_like( $criteria['search'] ) . '%';
            $where[] = $wpdb->prepare( '(u.display_name LIKE %s OR u.user_email LIKE %s)', $like, $like );
        }

        if ( null !== $criteria['balance_min'] ) {
            $where[] = $wpdb->prepare( 'c.balance >= %d', $criteria['balance_min'] );
        }

        if ( null !== $criteria['balance_max'] ) {
            $where[] = $wpdb->prepare( 'c.balance <= %d', $criteria['balance_max'] );
        }

        if ( $criteria['expires_is_null'] ) {
            $where[] = 'c.expires_at IS NULL';
        } elseif ( null !== $criteria['expires_from'] ) {
            $where[] = $wpdb->prepare(
                'c.expires_at IS NOT NULL AND c.expires_at >= %s AND c.expires_at <= %s',
                $criteria['expires_from'],
                $criteria['expires_to']
            );
        }

        if ( ! empty( $criteria['tier_match_none'] ) ) {
            $where[] = '1 = 0';
        }

        $tier_where = $this->tier_where( (array) ( $criteria['tier_ids'] ?? [] ), ! empty( $criteria['tier_none'] ) );

        if ( '' !== $tier_where ) {
            $where[] = $tier_where;
        }

        return $where;
    }

    /** @param int[] $tier_ids */
    private function tier_where( array $tier_ids, bool $tier_none ): string {
        global $wpdb;

        $in = empty( $tier_ids )
            ? ''
            : $wpdb->prepare( 'c.tier_id IN (' . Sql::in_placeholders( $tier_ids, '%d' ) . ')', ...$tier_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the IN list is placeholders only.

        if ( '' !== $in && $tier_none ) {
            return '(' . $in . ' OR c.tier_id IS NULL)';
        }

        return $tier_none ? 'c.tier_id IS NULL' : $in;
    }

    /** @param array<string, mixed> $order CustomerRowSort::to_order()'s shape. */
    private function order_by_sql( array $order ): string {
        global $wpdb;

        $column    = self::LIST_ORDER_COLUMNS[ $order['column'] ] ?? self::LIST_ORDER_COLUMNS['balance'];
        $direction = 'ASC' === $order['direction'] ? 'ASC' : 'DESC';

        if ( 'tier' === $order['column'] ) {
            $tier_ids = array_map( 'intval', (array) ( $order['tier_ids'] ?? [] ) );

            if ( empty( $tier_ids ) ) {
                return 'c.user_id ASC';
            }

            // A tier's position in the rank-ordered list; tierless rows last in either direction.
            return '(c.tier_id IS NULL) ASC, '
                . $wpdb->prepare( 'FIELD(c.tier_id, ' . Sql::in_placeholders( $tier_ids, '%d' ) . ')', ...$tier_ids ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the FIELD list is placeholders only.
                . ' ' . $direction . ', c.user_id ASC';
        }

        // "(col IS NULL) ASC" puts NULLs last regardless of $direction.
        $nulls_last = $order['nulls_last'] ? "({$column} IS NULL) ASC, " : '';

        // Primary-key tie-break: without it, ties can land on two pages or none when paging through.
        return $nulls_last . $column . ' ' . $direction . ', c.user_id ASC';
    }
}
