<?php
/**
 * Points earned email (HTML).
 *
 * Override by copying to yourtheme/woocommerce/emails/yayloyalty-points-earned.php.
 *
 * Variables mirror PointsEarnedEmail::build_values() and the plain template's list; change them together.
 *
 * @var string    $email_heading
 * @var string    $additional_content
 * @var \WC_Email $email
 * @var string    $greeting_name The customer's first name, else display name; '' for none. Absent when there is no award to show.
 * @var string    $greeting      Escaped HTML by first name only: "Hi Anna," or "Hi there,". Absent when there is no award to show.
 * @var string    $greeting_text Escaped HTML, e.g. "Hi Anna,"; '' when $greeting_name is ''. Absent when there is no award to show.
 * @var string    $earned_text   Escaped HTML, e.g. "You earned <strong>50 Points</strong> for order #123."; '' when a filter hides it. Absent when there is no award to show.
 * @var string    $balance_text  The balance after this award, e.g. "120 Points". Absent when there is no award to show.
 * @var string    $balance_sentence Escaped HTML: the new balance as a sentence, $balance_text in bold. Absent when there is no award to show.
 * @var string    $balance_value What the balance is worth, as wc_price() HTML; '' while the discount reward is not live. Absent when there is no award to show.
 * @var string    $balance_value_text Escaped HTML, e.g. "That's worth <strong>$1.50</strong> in rewards."; '' when $balance_value is ''. Absent when there is no award to show.
 * @var string    $points       The points earned, formatted, e.g. "50". Absent when there is no award to show.
 * @var string    $points_label "Point" or "Points", from the merchant's labels. Absent when there is no award to show.
 * @var string    $balance      The balance after this award, formatted, e.g. "120". Absent when there is no award to show.
 * @var string    $order_number The order the points were earned for; '' unless earned from an order. Absent when there is no award to show.
 * @var array|null $next_reward The balance, the balance that takes the next, larger discount and what that takes off; null while the discount is off. Absent when there is no award to show.
 * @var \YayLoyalty\Models\LedgerEntry $entry The awarded row, for overrides. Absent when there is no award to show.
 * @var string    $cta_text  The button's text, e.g. "View your Points". Absent when there is no award to show.
 * @var string    $cta_url   Where the button links. Absent when there is no award to show.
 */

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Helpers\SettingsHelper;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own email hooks give this email the store's header, footer and styles; variables are function-local, since wc_get_template() includes this file inside a function.

$is_email_improvements_enabled = FeaturesUtil::feature_is_enabled( 'email_improvements' );

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<?php if ( $is_email_improvements_enabled ) : ?>
<div class="email-introduction">
<?php endif; ?>
<?php if ( ! empty( $entry ) ) : ?>
    <?php
    $values       = compact( 'entry', 'balance_value', 'next_reward' );
    $reward_value = EmailParts::render(
        'reward_value',
        $values,
        [
            'label'       => __( 'Worth in rewards', 'yayloyalty' ),
            'value_color' => '#5D19E0',
        ]
    );
    $progress     = EmailParts::render( 'next_reward', $values );
    $products     = EmailParts::render( 'product_trio', $values );
    // A long number can't wrap, so it shrinks to fit a 320px screen.
    $points_size = min( 72, intdiv( 440, 1 + mb_strlen( $points ) ) );
    ?>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin:0 0 24px;"><tr>
<td style="padding:32px 24px;border-radius:12px;background-color:#5D19E0;background-image:url(<?php echo esc_url( EmailParts::IMAGES_URL . 'hero-balance.png' ); ?>);background-position:center;background-size:cover;text-align:center;color:#ffffff;">
<div style="font-size:12px;font-weight:600;letter-spacing:2px;line-height:18px;text-transform:uppercase;">
    <?php
    /* translators: %s: the store's plural points label, e.g. "Points". */
    echo esc_html( sprintf( __( '%s earned', 'yayloyalty' ), SettingsHelper::points_label_plural() ) );
    ?>
</div>
<div style="font-family:Georgia,serif;font-size:<?php echo esc_attr( $points_size ); ?>px;line-height:92px;">+<?php echo esc_html( $points ); ?></div>
<div style="font-size:18px;line-height:26px;"><?php echo wp_kses_post( $greeting ); ?></div>
    <?php if ( ! empty( $earned_text ) ) : ?>
<div style="font-size:15px;line-height:24px;"><?php echo wp_kses_post( $earned_text ); ?></div>
    <?php endif; ?>
</td>
</tr></table>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin:0 0 16px;"><tr>
<td style="width:50%;padding:0;text-align:<?php echo esc_attr( EmailParts::start() ); ?>;vertical-align:top;">
    <?php
    echo EmailParts::figure( __( 'Your balance', 'yayloyalty' ), esc_html( $balance_text ), '#6A6485', '#170B33' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
</td>
    <?php if ( '' !== $reward_value ) : ?>
<td style="width:50%;padding:0;text-align:<?php echo esc_attr( EmailParts::start() ); ?>;vertical-align:top;">
        <?php
        echo $reward_value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
        ?>
</td>
    <?php endif; ?>
</tr></table>
    <?php
    echo $progress; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
<?php else : ?>
<p>
    <?php
    /* translators: %s: the store's plural points label, e.g. "Points". */
    echo esc_html( sprintf( __( 'Thanks for being part of our loyalty program. New %s have been added to your account.', 'yayloyalty' ), SettingsHelper::points_label_plural() ) );
    ?>
</p>
<?php endif; ?>
<?php if ( ! empty( $cta_url ) ) : ?>
<p style="margin:20px 0;"><a class="button" href="<?php echo esc_url( $cta_url ); ?>" style="display:inline-block;padding:12px 24px;border-radius:30px;background-color:#5D19E0;color:#ffffff;text-decoration:none;font-weight:bold;"><?php echo esc_html( $cta_text ); ?></a></p>
<?php endif; ?>
<?php if ( ! empty( $products ) ) : ?>
<div style="margin:32px 0 16px;">
    <?php
    echo EmailParts::render( 'trio_heading', $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
</div>
    <?php
    echo $products; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
<p style="margin:16px 0 24px;text-align:center;"><a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" style="display:inline-block;padding:12px 24px;border:1px solid #170B33;border-radius:30px;color:#170B33;text-decoration:none;font-weight:bold;"><?php esc_html_e( 'Shop new arrivals', 'yayloyalty' ); ?></a></p>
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
