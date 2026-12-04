<?php
namespace YayLoyalty\Engine\Privacy;

use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * When an account's loyalty data was erased. An order placed or a review written before then belongs to the erased
 * record, so it never earns into the account's new one.
 */
final class ErasedAccount {

    public const META_KEY = '_yayloyalty_erased_at';

    public static function mark( int $user_id ): void {
        update_user_meta( $user_id, self::META_KEY, Dates::now() );
    }

    public static function predates_erase( \WC_Order $order ): bool {
        $created = $order->get_date_created();

        return null !== $created && self::predates( (int) $order->get_customer_id(), $created->getTimestamp() );
    }

    public static function review_predates_erase( \WP_Comment $comment ): bool {
        return self::predates( (int) $comment->user_id, Dates::to_timestamp( (string) $comment->comment_date_gmt ) );
    }

    private static function predates( int $user_id, int $timestamp ): bool {
        if ( $user_id < 1 ) {
            return false;
        }

        $erased_at = (string) get_user_meta( $user_id, self::META_KEY, true );

        return Dates::is_valid( $erased_at ) && $timestamp <= Dates::to_timestamp( $erased_at );
    }
}
