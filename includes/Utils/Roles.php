<?php
namespace YayLoyalty\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Role slugs a customer holds against role slugs a merchant picked. Picked ones are stored in lowercase (conditions) or
 * through sanitize_key() (settings and design), while WordPress keeps a slug as it was registered ("Wholesale_VIP").
 */
final class Roles {

    /**
     * Whether the customer holds a role picked in the settings or the design, whatever its case.
     *
     * @param string[] $roles  The customer's roles.
     * @param string[] $picked The merchant's.
     */
    public static function intersects( array $roles, array $picked ): bool {
        $held = self::keys( $roles );

        return [] !== array_intersect( array_merge( $held, array_map( 'sanitize_key', $held ) ), self::keys( $picked ) );
    }

    /**
     * The slugs in the form a condition stores them in.
     *
     * @return string[]
     */
    public static function keys( array $roles ): array {
        return array_values( array_filter( array_map( 'strtolower', array_map( 'strval', array_filter( $roles, 'is_scalar' ) ) ), 'strlen' ) );
    }
}
