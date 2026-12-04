<?php
namespace YayLoyalty\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * The id range an erased loyalty record moves to: far above any WordPress user id and below PHP_INT_MAX,
 * so it stays a positive int that IdempotencyKey accepts. No account ever resolves to it.
 */
final class AnonymousId {

    public const BASE = 9000000000000000000;

    public static function is_anonymous( int $user_id ): bool {
        return $user_id >= self::BASE;
    }
}
