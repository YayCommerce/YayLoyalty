<?php
namespace YayLoyalty\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * The id range an erased loyalty record moves to: far above any WordPress user id, and below 2^53 so the
 * admin app's JavaScript numbers hold it exactly. No account ever resolves to it.
 */
final class AnonymousId {

    public const BASE = 9000000000000000;

    public static function is_anonymous( int $user_id ): bool {
        return $user_id >= self::BASE;
    }

    /** What every screen calls an erased record. */
    public static function label(): string {
        return __( 'Erased customer', 'yayloyalty' );
    }
}
