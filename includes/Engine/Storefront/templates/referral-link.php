<?php
/**
 * A member's referral link with Copy link, shared by Pro's Referrals tab and the placed link (placed-referral-link.php).
 * Pro's referral-link.js copies it. Styled by assets/storefront/account/referral-link.css.
 *
 * @var string $yayloyalty_referral_link     The member's link.
 * @var string $yayloyalty_referral_field_id The field's id, unique on the page; the caller prints its label.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="yayloyalty-referrals__link" data-yl-referral-link>
    <input id="<?php echo esc_attr( $yayloyalty_referral_field_id ); ?>" class="yayloyalty-referrals__input" type="text" dir="ltr" readonly value="<?php echo esc_attr( $yayloyalty_referral_link ); ?>">
    <button type="button" class="yayloyalty-account__button yayloyalty-referrals__copy" data-copied="<?php esc_attr_e( 'Copied', 'yayloyalty' ); ?>"><?php esc_html_e( 'Copy link', 'yayloyalty' ); ?></button>
    <span class="screen-reader-text" aria-live="polite"></span>
</div>
