<?php
/**
 * Plugin Name: YayLoyalty E2E mail capture
 *
 * @package yaycommerce/yayloyalty
 */

defined( 'ABSPATH' ) || exit;

add_filter(
    'pre_wp_mail',
    static function ( $sent, array $mail ) {
        $dir = WP_CONTENT_DIR . '/uploads/qa-mail';
        wp_mkdir_p( $dir );
        $mail['time'] = gmdate( 'c' );
        unset( $mail['attachments'] );
        file_put_contents( sprintf( '%s/%s-%s.json', $dir, number_format( microtime( true ), 4, '-', '' ), wp_generate_password( 4, false ) ), wp_json_encode( $mail ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        return true;
    },
    10,
    2
);
