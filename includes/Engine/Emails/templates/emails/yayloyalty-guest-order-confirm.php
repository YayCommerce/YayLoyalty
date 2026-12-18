<?php
/**
 * Confirm a guest order email (HTML).
 *
 * Override by copying to yourtheme/woocommerce/emails/yayloyalty-guest-order-confirm.php.
 *
 * Variables mirror GuestOrderConfirmEmail::prepare() and the plain template's list; change them together.
 *
 * @var string    $email_heading
 * @var string    $additional_content
 * @var \WC_Email $email
 * @var string    $order_number   The order's number. Absent when there is no request to show, as are all below.
 * @var string    $message_text   What was asked and what to do, plain text.
 * @var string    $cta_text       The button's text.
 * @var string    $cta_url        The confirmation link.
 * @var string    $cta_color      The button's background: the store's email base colour.
 * @var string    $cta_text_color The button's text colour, readable on $cta_color.
 */

use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own email hooks give this email the store's header, footer and styles; variables are function-local, since wc_get_template() includes this file inside a function.

$is_email_improvements_enabled = FeaturesUtil::feature_is_enabled( 'email_improvements' );

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<?php if ( $is_email_improvements_enabled ) : ?>
<div class="email-introduction">
<?php endif; ?>
<?php if ( ! empty( $cta_url ) ) : ?>
<p><?php echo esc_html( $message_text ); ?></p>
<p><a class="button" href="<?php echo esc_url( $cta_url ); ?>" style="display:inline-block;padding:12px 24px;background-color:<?php echo esc_attr( $cta_color ); ?>;color:<?php echo esc_attr( $cta_text_color ); ?>;text-decoration:none;font-weight:bold;"><?php echo esc_html( $cta_text ); ?></a></p>
<?php endif; ?>
<?php if ( $is_email_improvements_enabled ) : ?>
</div>
<?php endif; ?>

<?php
if ( $additional_content ) {
    if ( $is_email_improvements_enabled ) {
        echo '<table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation"><tr><td class="email-additional-content email-additional-content-aligned">';
    }
    echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
    if ( $is_email_improvements_enabled ) {
        echo '</td></tr></table>';
    }
}

do_action( 'woocommerce_email_footer', $email );
