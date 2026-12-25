<?php
namespace YayLoyalty\Controllers;

use YayLoyalty\Enums\CustomerFilters;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * The Customers list's filter rules: search, balance buckets, the
 * expiring-soon window and tiers. SQL-free: it owns every threshold and edge, and
 * CustomerRepository turns them into WHERE.
 */
final class CustomerRowFilters {

    /** Every param's "not filtering" value. */
    private const DEFAULTS = [
        'search'        => '',
        'balance_range' => CustomerFilters::BALANCE_RANGES[0],
        'expiring_soon' => CustomerFilters::EXPIRY_RANGES[0],
        'tier'          => '',
    ];

    /** The `erased` value that lists records a privacy erase moved to an anonymous id; any other value hides them. */
    public const SHOW_ERASED = 'show';

    /** The `tier` token for customers with no tier. */
    public const TIER_NONE = 'none';

    /**
     * Wire params off the request, defaulted.
     *
     * @return array<string, string>
     */
    public static function from_request( \WP_REST_Request $request ): array {
        return [
            'search'        => (string) $request->get_param( 'search' ),
            'balance_range' => (string) $request->get_param( 'balance_range' ),
            'expiring_soon' => (string) $request->get_param( 'expiring_soon' ),
            'tier'          => (string) $request->get_param( 'tier' ),
            'erased'        => (string) $request->get_param( 'erased' ),
        ];
    }

    /**
     * Normalises filter params into the logical criteria CustomerRepository turns into SQL.
     *
     * @param array<string, string> $filters search / balance_range / expiring_soon / tier
     * @return array{
     *     search: string,
     *     balance_min: int|null,
     *     balance_max: int|null,
     *     expires_from: string|null,
     *     expires_to: string|null,
     *     expires_is_null: bool,
     *     tier_ids: int[],
     *     tier_none: bool,
     *     tier_match_none: bool,
     *     include_erased: bool,
     * }
     */
    public static function to_criteria( array $filters ): array {
        [ $balance_min, $balance_max ]                   = self::balance_bounds( (string) ( $filters['balance_range'] ?? self::DEFAULTS['balance_range'] ) );
        [ $expires_from, $expires_to, $expires_is_null ] = self::expiry_window( (string) ( $filters['expiring_soon'] ?? self::DEFAULTS['expiring_soon'] ) );
        [ $tier_ids, $tier_none, $tier_match_none ]      = self::tier_tokens( (string) ( $filters['tier'] ?? self::DEFAULTS['tier'] ) );

        return [
            'search'          => strtolower( trim( (string) ( $filters['search'] ?? self::DEFAULTS['search'] ) ) ),
            'balance_min'     => $balance_min,
            'balance_max'     => $balance_max,
            'expires_from'    => $expires_from,
            'expires_to'      => $expires_to,
            'expires_is_null' => $expires_is_null,
            'tier_ids'        => $tier_ids,
            'tier_none'       => $tier_none,
            'tier_match_none' => $tier_match_none,
            'include_erased'  => self::SHOW_ERASED === ( $filters['erased'] ?? '' ),
        ];
    }

    /**
     * "Which filter should I drop?" candidate param sets, for the controller
     * to count. Empty below two active filters: the one candidate would be
     * "no filters", not worth suggesting over "Clear all".
     *
     * @param array<string, string> $filters
     * @return array<string, array<string, string>> param name => candidate params
     */
    public static function candidates_for_no_match( array $filters ): array {
        $active_keys = array_keys(
            array_filter(
                self::DEFAULTS,
                fn( $default, $key ) => ( $filters[ $key ] ?? $default ) !== $default,
                ARRAY_FILTER_USE_BOTH
            )
        );

        if ( count( $active_keys ) < 2 ) {
            return [];
        }

        $candidates = [];

        foreach ( $active_keys as $key ) {
            $candidate = 'search' === $key
                ? array_merge( self::DEFAULTS, [ 'search' => $filters['search'] ?? '' ] )
                : array_merge( self::DEFAULTS, $filters, [ $key => self::DEFAULTS[ $key ] ] );

            $candidates[ $key ] = $candidate;
        }

        return $candidates;
    }

    /**
     * @return array{0: int|null, 1: int|null} [min, max], where null means unbounded.
     */
    private static function balance_bounds( string $range ): array {
        switch ( $range ) {
            case 'negative':
                return [ null, -1 ];
            case '0-1000':
                return [ 0, 1000 ];
            case '1000-10000':
                return [ 1001, 10000 ];
            case '10000-plus':
                return [ 10001, null ];
            case 'any':
            default:
                return [ null, null ];
        }
    }

    /**
     * `tier` is comma-separated tier ids and/or `none`; anything else is dropped, and so is a tier that
     * isn't live, which customers keep until the sweep reaches them. A filter left with nothing, or any
     * filter while tiers are off, matches no row: never the same as no filter.
     *
     * @return array{0: int[], 1: bool, 2: bool} [live tier ids, include tierless, match no row].
     */
    private static function tier_tokens( string $value ): array {
        if ( '' === trim( $value ) ) {
            return [ [], false, false ];
        }

        if ( true !== ( SettingsHelper::get_settings()['tiers_enabled'] ?? false ) ) {
            return [ [], false, true ];
        }

        $ids  = [];
        $none = false;

        foreach ( explode( ',', $value ) as $token ) {
            $token = trim( $token );

            if ( self::TIER_NONE === $token ) {
                $none = true;
            } elseif ( ctype_digit( $token ) && (int) $token >= 1 ) {
                $ids[] = (int) $token;
            }
        }

        $live = array_map( static fn( $tier ) => (int) $tier->get_id(), ( new TierRepository() )->live() );
        $ids  = array_values( array_intersect( $live, $ids ) );

        return [ $ids, $none, [] === $ids && ! $none ];
    }

    /**
     * A day-window option means now to now + N days. Already-expired rows match neither.
     *
     * @return array{0: string|null, 1: string|null, 2: bool} [from, to, is_null].
     */
    private static function expiry_window( string $option ): array {
        if ( 'no_expiry' === $option ) {
            return [ null, null, true ];
        }

        if ( 'off' === $option ) {
            return [ null, null, false ];
        }

        return [ Dates::now(), Dates::offset( (int) $option * DAY_IN_SECONDS ), false ];
    }
}
