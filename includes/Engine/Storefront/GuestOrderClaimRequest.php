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

    /** Order meta: `{user, requested, sent, hash}`, times as Unix timestamps. Only the key's hash is stored. */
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

    /** Records a request, at most one per order an hour and MAX_PER_DAY per account a day. False when over a limit. */
    public static function open( \WC_Order $order, int $user_id ): bool {
        return self::with_lock(
            $order,
            $user_id,
            static function () use ( $order, $user_id ): bool {
                $request = self::get( $order );
                $sends   = self::recent_sends( $user_id );

                if ( ( null !== $request && time() - $request['requested'] < HOUR_IN_SECONDS ) || count( $sends ) >= self::MAX_PER_DAY ) {
                    return false;
                }

                $now = time();
                self::save(
                    $order,
                    [
                        'user'      => $user_id,
                        'requested' => $now,
                        'sent'      => 0,
                        'hash'      => '',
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
        $user    = null !== $request && 0 === $request['sent'] ? get_userdata( $request['user'] ) : false;

        return $user && self::matches( $order, $user ) ? $user : null;
    }

    /** Makes the key for the waiting request and returns its link, valid for a day. */
    public static function issue_link( \WC_Order $order ): string {
        $key     = wp_generate_password( 20, false );
        $request = self::get( $order );

        if ( null !== $request ) {
            $request['sent'] = time();
            $request['hash'] = wp_hash( $key );
            self::save( $order, $request );
        }

        return AccountClaimOrder::confirm_link( $order, $key );
    }

    /** Whether $key is the order's unexpired link and $user is the account that asked for it. */
    public static function is_confirmed_by( \WC_Order $order, \WP_User $user, string $key ): bool {
        $request = self::get( $order );

        return null !== $request
            && '' !== $request['hash']
            && $request['user'] === $user->ID
            && time() - $request['sent'] < DAY_IN_SECONDS
            && self::matches( $order, $user )
            && hash_equals( $request['hash'], wp_hash( $key ) );
    }

    /** Ends the order's request, so its link stops working. */
    public static function close( \WC_Order $order ): void {
        $order->delete_meta_data( self::META );
        PendingPoints::save_meta( $order );
    }

    /** Takes back a request whose email was not sent, so the shopper can ask again at once. */
    public static function cancel( \WC_Order $order ): void {
        $request = self::get( $order );

        if ( null === $request ) {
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

                self::close( $order );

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

    /** @return array{user: int, requested: int, sent: int, hash: string}|null */
    private static function get( \WC_Order $order ): ?array {
        $request = $order->get_meta( self::META );

        if ( ! is_array( $request ) ) {
            return null;
        }

        return [
            'user'      => (int) ( $request['user'] ?? 0 ),
            'requested' => (int) ( $request['requested'] ?? 0 ),
            'sent'      => (int) ( $request['sent'] ?? 0 ),
            'hash'      => (string) ( $request['hash'] ?? '' ),
        ];
    }

    /** @param array{user: int, requested: int, sent: int, hash: string} $request */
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
