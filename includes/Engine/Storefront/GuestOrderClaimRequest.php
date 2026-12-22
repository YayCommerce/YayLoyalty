<?php
namespace YayLoyalty\Engine\Storefront;

use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Repositories\CustomerRepository;

defined( 'ABSPATH' ) || exit;

/**
 * A shopper's request to add a guest order to their account, kept on the order until they open the link emailed to its
 * billing address (GuestOrderConfirmEmail). An account email that matches proves nothing: WooCommerce lets a customer change it unconfirmed.
 */
final class GuestOrderClaimRequest {

    /** Order meta: `{user, requested, waiting, sent, hash}`, times as Unix timestamps. `sent` and `hash` are the last link's; only the key's hash is stored. */
    public const META = '_yayloyalty_claim_request';

    /** User meta: the times of the account's requests in the last day. */
    public const SENDS_META = '_yayloyalty_claim_emails';

    public const MAX_PER_DAY = 5;

    /** Whether the order is a guest's, placed with the account's current email. */
    public static function matches( \WC_Order $order, \WP_User $user ): bool {
        return 0 === $order->get_customer_id() && self::has_same_email( $order, $user );
    }

    public static function has_same_email( \WC_Order $order, \WP_User $user ): bool {
        return 0 === strcasecmp( trim( (string) $order->get_billing_email() ), trim( (string) $user->user_email ) );
    }

    /**
     * Whether WooCommerce (11.0+) has confirmed the account's current email. It has no public function for this, so its
     * user meta is read; without it the shopper gets our link, never a claim without proof.
     */
    public static function is_email_confirmed( \WP_User $user ): bool {
        global $wpdb;

        $confirmed = (string) get_user_meta( $user->ID, '_wc_email_verified_' . rtrim( $wpdb->get_blog_prefix(), '_' ), true );

        return '' !== $confirmed && strtolower( (string) $user->user_email ) === $confirmed;
    }

    /**
     * Records a request, at most one per order an hour and MAX_PER_DAY per account a day. False when over a limit.
     * The hour holds only while the account that asked still has the order's email, so a stranger who borrowed it can't hold off its buyer.
     */
    public static function open( \WC_Order $order, int $user_id ): bool {
        return self::with_lock(
            $order,
            $user_id,
            static function () use ( $order, $user_id ): bool {
                $request = self::get( $order );
                $sends   = self::recent_sends( $user_id );

                if ( ( null !== $request && time() - $request['requested'] < HOUR_IN_SECONDS && self::still_matches( $order, $request['user'] ) ) || count( $sends ) >= self::MAX_PER_DAY ) {
                    return false;
                }

                $now     = time();
                $is_same = null !== $request && $request['user'] === $user_id;
                self::save(
                    $order,
                    [
                        'user'      => $user_id,
                        'requested' => $now,
                        'waiting'   => true,
                        'sent'      => $is_same ? $request['sent'] : 0,
                        'hash'      => $is_same ? $request['hash'] : '',
                    ]
                );
                update_user_meta( $user_id, self::SENDS_META, array_merge( $sends, [ $now ] ) );

                return true;
            }
        );
    }

    /** The account whose request still waits for its email, or null when there is none or the emails no longer match. */
    public static function waiting_user( \WC_Order $order ): ?\WP_User {
        $request = self::get( $order );

        return null !== $request && $request['waiting'] && self::still_matches( $order, $request['user'] ) ? get_userdata( $request['user'] ) : null;
    }

    /** Whether account $user_id still exists and the order is a guest's placed with its email. */
    private static function still_matches( \WC_Order $order, int $user_id ): bool {
        $user = get_userdata( $user_id );

        return $user && self::matches( $order, $user );
    }

    /** Makes $key the order's link for a day, in place of any earlier one. Called once its email is out, so a failed send leaves the earlier link working. */
    public static function activate( \WC_Order $order, string $key ): void {
        $request = self::get( $order );

        if ( null === $request ) {
            return;
        }

        $request['waiting'] = false;
        $request['sent']    = time();
        $request['hash']    = wp_hash( $key );
        self::save( $order, $request );
    }

    /**
     * Spends the order's link when $key is it and $user asked for it, so it stops working. Under the customer's row lock:
     * a link opened twice at once is spent once.
     *
     * @return array{user: int, requested: int, waiting: bool, sent: int, hash: string}|null The request spent, for restore(), or null when $key opens nothing.
     */
    public static function take( \WC_Order $order, \WP_User $user, string $key ): ?array {
        $taken = null;

        self::with_lock(
            $order,
            $user->ID,
            static function () use ( $order, $user, $key, &$taken ): bool {
                if ( ! self::is_confirmed_by( $order, $user, $key ) ) {
                    return false;
                }

                $taken = self::get( $order );
                $order->delete_meta_data( self::META );
                PendingPoints::save_meta( $order );

                return true;
            }
        );

        return $taken;
    }

    /**
     * Puts back a request take() spent, when its claim was refused, so the link works again.
     *
     * @param array{user: int, requested: int, waiting: bool, sent: int, hash: string} $request
     */
    public static function restore( \WC_Order $order, array $request ): void {
        self::save( $order, $request );
    }

    /** Whether $key is the order's unexpired link and $user is the account that asked for it. */
    private static function is_confirmed_by( \WC_Order $order, \WP_User $user, string $key ): bool {
        $request = self::get( $order );

        return null !== $request
            && '' !== $request['hash']
            && $request['user'] === $user->ID
            && time() - $request['sent'] < DAY_IN_SECONDS
            && self::matches( $order, $user )
            && hash_equals( $request['hash'], wp_hash( $key ) );
    }

    /** Takes back a request whose email was not sent, so the shopper can ask again at once. An earlier link keeps working. Nothing once the email is out. */
    public static function cancel( \WC_Order $order ): void {
        $request = self::get( $order );

        if ( null === $request || ! $request['waiting'] ) {
            return;
        }

        self::with_lock(
            $order,
            $request['user'],
            static function () use ( $order, $request ): bool {
                $sends = self::recent_sends( $request['user'] );
                $index = array_search( $request['requested'], $sends, true );

                if ( false !== $index ) {
                    unset( $sends[ $index ] );
                    update_user_meta( $request['user'], self::SENDS_META, array_values( $sends ) );
                }

                $request['requested'] = 0;
                $request['waiting']   = false;
                self::save( $order, $request );

                return true;
            }
        );
    }

    /** Runs $work under the customer's row lock, with both metas read again after it, so requests sent at the same moment can't all pass the limits. */
    private static function with_lock( \WC_Order $order, int $user_id, callable $work ): bool {
        return Transaction::run(
            static function () use ( $order, $user_id, $work ): bool {
                ( new CustomerRepository() )->ensure_and_lock( $user_id );
                wp_cache_delete( $user_id, 'user_meta' );
                $order->read_meta_data( true );

                return $work();
            }
        );
    }

    /** @return array{user: int, requested: int, waiting: bool, sent: int, hash: string}|null */
    private static function get( \WC_Order $order ): ?array {
        $request = $order->get_meta( self::META );

        if ( ! is_array( $request ) ) {
            return null;
        }

        return [
            'user'      => (int) ( $request['user'] ?? 0 ),
            'requested' => (int) ( $request['requested'] ?? 0 ),
            'waiting'   => ! empty( $request['waiting'] ),
            'sent'      => (int) ( $request['sent'] ?? 0 ),
            'hash'      => (string) ( $request['hash'] ?? '' ),
        ];
    }

    /** @param array{user: int, requested: int, waiting: bool, sent: int, hash: string} $request */
    private static function save( \WC_Order $order, array $request ): void {
        $order->update_meta_data( self::META, $request );
        PendingPoints::save_meta( $order );
    }

    /** @return int[] */
    private static function recent_sends( int $user_id ): array {
        $sends = get_user_meta( $user_id, self::SENDS_META, true );
        $since = time() - DAY_IN_SECONDS;

        return array_values(
            array_filter(
                array_map( 'intval', is_array( $sends ) ? $sends : [] ),
                static function ( int $sent_at ) use ( $since ): bool {
                    return $sent_at > $since;
                }
            )
        );
    }
}
