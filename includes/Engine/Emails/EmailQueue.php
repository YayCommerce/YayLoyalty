<?php
namespace YayLoyalty\Engine\Emails;

use YayLoyalty\Engine\Expiry\ExpiryRunner;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Loyalty emails sent from an Action Scheduler run, and held in an option while they can't go out: across a
 * deactivation, or while the yayloyalty_hold_emails filter says so. A held email more than MAX_LATE_DAYS past
 * its send time is dropped when it comes back.
 */
final class EmailQueue {

    /** The Action Scheduler action a queued email runs on. Args: the email action, the ledger row id (the order id for GUEST_ORDER_CONFIRM_ACTION). */
    public const SEND_ACTION = 'yayloyalty_send_queued_email';

    /** Held emails, each `{action, entry_id, due}` with `due` a UTC MySQL datetime. */
    public const OPTION = 'yayloyalty_held_emails';

    public const MAX_LATE_DAYS = 7;

    /** The email actions it sends; older builds queued them directly, with the ledger row id as their only argument. */
    private const EMAIL_ACTIONS = [ Emails::POINTS_EARNED_ACTION, Emails::POINTS_ADJUSTED_ACTION, Emails::GUEST_ORDER_CONFIRM_ACTION ];

    /**
     * Queues $action for $entry_id, or fires it at once without Action Scheduler. For admin endpoints that already
     * committed the row: a mailer fatal there would fail a write that happened. Dropped while emails are held:
     * only emails queued before the hold are kept.
     *
     * @return bool False when the email was dropped.
     */
    public static function queue( string $action, int $entry_id ): bool {
        if ( self::is_held() ) {
            Log::debug( 'EmailQueue', sprintf( 'dropped %s for ledger row %d: emails are held', $action, $entry_id ) );

            return false;
        }

        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( self::SEND_ACTION, [ $action, $entry_id ], ExpiryRunner::GROUP );

            return true;
        }

        self::send( $action, $entry_id );

        return true;
    }

    /**
     * Fires the email action, or holds it while emails are held.
     *
     * @param mixed $action   Stored argument.
     * @param mixed $entry_id Stored argument.
     */
    public static function send( $action, $entry_id ): void {
        if ( self::is_held() ) {
            self::hold( [ [ (string) $action, (int) $entry_id, Dates::now() ] ] );

            return;
        }

        /**
         * Fires once per queued grant or manual adjustment whose admin asked to notify the customer, and per claimed guest order.
         * WooCommerce relays it to {action}_notification. POINTS_EARNED_ACTION is documented in Emails::relay_award().
         *
         * @param int $entry_id The granted or adjusted ledger row, or the claimed order's id.
         */
        do_action( (string) $action, (int) $entry_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- $action is one of Emails' prefixed constants.
    }

    /** Moves every pending queued email of the group out of Action Scheduler into the option. Called on deactivation. */
    public static function hold_pending(): void {
        if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
            return;
        }

        $held = [];

        foreach ( array_merge( [ self::SEND_ACTION ], self::EMAIL_ACTIONS ) as $hook ) {
            $actions = as_get_scheduled_actions(
                [
                    'hook'     => $hook,
                    'group'    => ExpiryRunner::GROUP,
                    'status'   => \ActionScheduler_Store::STATUS_PENDING,
                    'per_page' => -1,
                ],
                'objects'
            );

            foreach ( $actions as $scheduled ) {
                $args   = array_values( (array) $scheduled->get_args() );
                $date   = $scheduled->get_schedule()->get_date();
                $held[] = [
                    self::SEND_ACTION === $hook ? (string) ( $args[0] ?? '' ) : $hook,
                    (int) ( self::SEND_ACTION === $hook ? ( $args[1] ?? 0 ) : ( $args[0] ?? 0 ) ),
                    $date ? Dates::to_utc( \DateTimeImmutable::createFromMutable( $date ) ) : Dates::now(),
                ];
            }
        }

        self::hold( $held );
    }

    /** Queues each held email again, drops those more than MAX_LATE_DAYS late, and empties the option; nothing while emails are held. */
    public static function release(): void {
        $held = get_option( self::OPTION, [] );

        if ( ! is_array( $held ) || [] === $held || self::is_held() ) {
            return;
        }

        delete_option( self::OPTION );
        $oldest = Dates::offset( -self::MAX_LATE_DAYS * DAY_IN_SECONDS );

        foreach ( $held as $email ) {
            if ( ! is_array( $email ) || ! in_array( $email['action'] ?? '', self::EMAIL_ACTIONS, true ) ) {
                continue;
            }

            if ( (string) ( $email['due'] ?? '' ) < $oldest ) {
                Log::warning( 'EmailQueue', sprintf( 'dropped %s for ledger row %d: more than %d days late', $email['action'], (int) ( $email['entry_id'] ?? 0 ), self::MAX_LATE_DAYS ) );
                continue;
            }

            self::queue( $email['action'], (int) ( $email['entry_id'] ?? 0 ) );
        }
    }

    private static function is_held(): bool {
        /**
         * Filters whether queued loyalty emails are held instead of sent. Internal seam, not a public API.
         *
         * @param bool $held Default false.
         */
        return (bool) apply_filters( 'yayloyalty_hold_emails', false );
    }

    /** @param array<int, array{0: string, 1: int, 2: string}> $emails Each email action, ledger row id and send time. */
    private static function hold( array $emails ): void {
        if ( [] === $emails ) {
            return;
        }

        $held = get_option( self::OPTION, [] );
        $held = is_array( $held ) ? $held : [];

        foreach ( $emails as $email ) {
            $held[] = [
                'action'   => $email[0],
                'entry_id' => $email[1],
                'due'      => $email[2],
            ];
        }

        update_option( self::OPTION, $held, false );
    }
}
