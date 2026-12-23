<?php
/**
 * Birthday points email (HTML).
 *
 * Override by copying to yourtheme/woocommerce/emails/yayloyalty-birthday-points.php.
 *
 * Variables mirror BirthdayPointsEmail::build_values() and the plain template's list; change them together.
 *
 * @var string    $email_heading
 * @var string    $additional_content
 * @var \WC_Email $email
 * @var string    $greeting_name The customer's first name, else display name; '' for none. Absent when there is no award to show.
 * @var string    $greeting      Escaped HTML by first name only: "Hi Anna," or "Hi there,". Absent when there is no award to show.
 * @var string    $greeting_text Escaped HTML, e.g. "Hi Anna,"; '' when $greeting_name is ''. Absent when there is no award to show.
 * @var string    $birthday_text Escaped HTML, e.g. "To celebrate your birthday, we added <strong>150 Points</strong> to your account."; '' when a filter hides it. Absent when there is no award to show.
 * @var string    $balance_text  The balance after this award, e.g. "300 Points". Absent when there is no award to show.
 * @var string    $balance_sentence Escaped HTML: the new balance as a sentence, $balance_text in bold. Absent when there is no award to show.
 * @var string    $balance_value What the balance is worth, as wc_price() HTML; '' while the discount reward is not live. Absent when there is no award to show.
 * @var string    $balance_value_text Escaped HTML, e.g. "That's worth <strong>$3.00</strong> in rewards."; '' when $balance_value is ''. Absent when there is no award to show.
 * @var string    $points       The points awarded, formatted, e.g. "150". Absent when there is no award to show.
 * @var string    $points_label "Point" or "Points", from the merchant's labels. Absent when there is no award to show.
 * @var string    $balance      The balance after this award, formatted, e.g. "300". Absent when there is no award to show.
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
    $values       = compact( 'entry', 'balance_value' );
    $reward_value = EmailParts::render(
        'reward_value',
        $values,
        [
            'label_color' => '#635173',
            'value_color' => '#2E1745',
        ]
    );
    $products     = EmailParts::render(
        'product_rows',
        $values,
        [
            'text_color'      => '#2E1745',
            'price_color'     => '#5D3288',
            'old_price_color' => '#655774',
            'tile_color'      => '#F7F1FC',
            'border_color'    => '#E7DFF0',
        ]
    );
    ?>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin:0 0 24px;"><tr>
<td style="padding:36px 60px;border-radius:12px;background-color:#FBF3E5;background-image:url(<?php echo esc_url( EmailParts::IMAGES_URL . 'printed-card.png' ); ?>);background-position:center;background-size:cover;text-align:center;color:#301D39;">
<div style="max-width:240px;margin:0 auto 16px;padding:16px 10px;border-radius:60px;background-color:#F4E9F4;box-shadow:inset 0 4px 4px rgba(0,0,0,0.1);color:#512563;">
<div style="font-size:42px;font-weight:700;line-height:50px;">+<?php echo esc_html( $points ); ?></div>
<div style="font-size:13px;font-weight:600;letter-spacing:1px;line-height:20px;text-transform:uppercase;">
    <?php
    /* translators: %s: the store's plural points label, e.g. "Points". */
    echo esc_html( sprintf( __( 'Birthday %s', 'yayloyalty' ), SettingsHelper::points_label_plural() ) );
    ?>
</div>
</div>
<div style="font-size:15px;font-weight:600;line-height:24px;"><?php echo wp_kses_post( $greeting ); ?></div>
    <?php if ( ! empty( $birthday_text ) ) : ?>
<div style="font-size:15px;line-height:24px;"><?php echo wp_kses_post( $birthday_text ); ?></div>
    <?php endif; ?>
</td>
</tr></table>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin:0 0 16px;border:1px solid #E7DFF0;border-radius:8px;"><tr>
<td style="padding:16px 10px;text-align:center;vertical-align:top;">
    <?php
    echo EmailParts::figure( __( 'Current balance', 'yayloyalty' ), esc_html( $balance_text ), '#635173', '#2E1745' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
</td>
    <?php if ( '' !== $reward_value ) : ?>
<td style="width:50%;padding:16px 10px;text-align:center;vertical-align:top;">
        <?php
        echo $reward_value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
        ?>
</td>
    <?php endif; ?>
</tr></table>
<?php else : ?>
<p><?php esc_html_e( 'To celebrate your birthday, we added bonus points to your account.', 'yayloyalty' ); ?></p>
<?php endif; ?>
<?php if ( ! empty( $cta_url ) ) : ?>
<p style="margin:16px 0;text-align:center;"><a class="button" href="<?php echo esc_url( $cta_url ); ?>" style="display:inline-block;padding:12px 24px;border-radius:5px;background-color:#35204D;color:#ffffff;text-decoration:none;font-weight:bold;"><?php echo esc_html( $cta_text ); ?></a></p>
<?php endif; ?>
<?php if ( ! empty( $products ) ) : ?>
<div style="margin:32px 0 12px;">
    <?php
    echo EmailParts::render( 'birthday_heading', $values, [ 'heading_color' => '#2E1745' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
</div>
<div style="margin:0 0 14px;">
    <?php
    echo EmailParts::render( 'bundle_points', $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
</div>
    <?php
    echo $products; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built; see EmailParts.
    ?>
<p style="margin:16px 0 24px;text-align:center;"><a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" style="color:#5D3288;font-weight:bold;"><?php esc_html_e( 'Shop the birthday edit', 'yayloyalty' ); ?></a></p>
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
