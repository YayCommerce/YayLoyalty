<?php
/**
 * Confirm a guest order email (plain text).
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/yayloyalty-guest-order-confirm.php.
 *
 * Variables mirror GuestOrderConfirmEmail::prepare() and the HTML template's list; change them together.
 *
 * @var string $email_heading
 * @var string $additional_content
 * @var string $order_number The order's number. Absent when there is no request to show, as are all below.
 * @var string $message_text What was asked and what to do, plain text.
 * @var string $cta_text     The link's text.
 * @var string $cta_url      The confirmation link.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hooks: firing them is what gives this email the store's header, footer and styles.

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

if ( ! empty( $cta_url ) ) {
    echo esc_html( $message_text ) . "\n\n";
    echo esc_html( $cta_text ) . ': ' . esc_url_raw( $cta_url ) . "\n\n";
}

if ( $additional_content ) {
    echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
