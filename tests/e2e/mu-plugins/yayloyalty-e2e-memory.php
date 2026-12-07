<?php
/**
 * Test sites only. wp-env's PHP allows 128 MB, and every WP-CLI command runs WooCommerce's CLI runner, which
 * builds data for every REST route: WordPress 7.1 + WooCommerce 11.2 alone peak near 119 MB.
 */
if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
    $yayloyalty_e2e_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );

    if ( -1 !== $yayloyalty_e2e_limit && $yayloyalty_e2e_limit < 268435456 ) {
        ini_set( 'memory_limit', '256M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- test sites only.
    }
}
