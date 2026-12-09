<?php
namespace YayLoyalty\Pro\Licence;

use YayLoyalty\Utils\Dates;
use YayLoyaltyScoped\YayCommerce\AdminShell\License\LicenseState;

defined( 'ABSPATH' ) || exit;

/**
 * When Pro had no active licence key: each pause as `{from, to}` in UTC MySQL datetimes, `to` null while it lasts.
 * An expired key is not a pause; see LicenseState::allows_features().
 */
final class PauseLog {

    public const OPTION = 'yayloyalty_pro_pauses';

    /** Fires when a pause closes. Args: its start and end, UTC MySQL datetimes. */
    public const RESUMED_ACTION = 'yayloyalty_pro_resumed';

    private const KEEP = 50;

    private const LICENCE_OPTIONS = [ 'yayloyalty_license_key', 'yayloyalty_license_info' ];

    public static function register(): void {
        foreach ( self::LICENCE_OPTIONS as $option ) {
            add_action( "add_option_{$option}", [ self::class, 'sync' ] );
            add_action( "update_option_{$option}", [ self::class, 'sync' ] );
            add_action( "delete_option_{$option}", [ self::class, 'sync' ] );
        }

        add_action( 'init', [ self::class, 'sync' ] );
    }

    /** Opens a pause when the licence stopped allowing features, or closes the open one when it allows them again. */
    public static function sync(): void {
        $licensed = LicenseState::allows_features( 'yayloyalty' );

        if ( self::is_paused() !== $licensed ) {
            return;
        }

        $pauses = self::pauses();
        $now    = Dates::now();

        if ( ! $licensed ) {
            $pauses[] = [
                'from' => $now,
                'to'   => null,
            ];
            update_option( self::OPTION, array_slice( $pauses, -self::KEEP ) );

            return;
        }

        $last                  = count( $pauses ) - 1;
        $pauses[ $last ]['to'] = $now;
        update_option( self::OPTION, $pauses );

        /**
         * Fires once when Pro's licence allows features again. Pro-internal.
         *
         * @param string $from When the pause started, UTC.
         * @param string $to   When it ended, UTC.
         */
        do_action( self::RESUMED_ACTION, (string) $pauses[ $last ]['from'], $now ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
    }

    public static function is_paused(): bool {
        $pauses = self::pauses();

        return [] !== $pauses && null === end( $pauses )['to'];
    }

    public static function has_paused(): bool {
        return [] !== self::pauses();
    }

    /** Whether a past or open pause includes $utc, a UTC MySQL datetime. */
    public static function covers( string $utc ): bool {
        foreach ( self::pauses() as $pause ) {
            if ( $utc >= $pause['from'] && ( null === $pause['to'] || $utc < $pause['to'] ) ) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array{from: string, to: string|null}> */
    private static function pauses(): array {
        $stored = get_option( self::OPTION, [] );
        $pauses = [];

        foreach ( is_array( $stored ) ? $stored : [] as $pause ) {
            if ( is_array( $pause ) && Dates::is_valid( $pause['from'] ?? null ) ) {
                $pauses[] = [
                    'from' => (string) $pause['from'],
                    'to'   => Dates::is_valid( $pause['to'] ?? null ) ? (string) $pause['to'] : null,
                ];
            }
        }

        return $pauses;
    }
}
