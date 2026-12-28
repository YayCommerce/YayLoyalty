<?php
namespace YayLoyalty\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Role slugs a customer holds against role slugs a merchant picked. Picked ones are stored in lowercase, while
 * WordPress keeps a role's slug as it was registered ("Wholesale_VIP").
 */
final class Roles {

    /**
     * Whether both lists share a role, whatever its case.
     *
     * @param string[] $roles  The customer's roles.
     * @param string[] $picked The merchant's.
     */
    public static function intersects( array $roles, array $picked ): bool {
        return [] !== array_intersect( self::keys( $roles ), self::keys( $picked ) );
    }

    /**
     * The slugs in the form picked roles are stored in.
     *
     * @return string[]
     */
    public static function keys( array $roles ): array {
        return array_values( array_filter( array_map( 'sanitize_key', array_filter( $roles, 'is_scalar' ) ), 'strlen' ) );
    }
}
