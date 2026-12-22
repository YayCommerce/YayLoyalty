<?php
/**
 * The member's referral link, placed by [yayloyalty_referral_link] and its block.
 *
 * @var string $yayloyalty_referral_link The member's link.
 * @var array  $yayloyalty_options       PlacementOptions::read().
 */

use YayLoyalty\Engine\Storefront\PlacementOptions;

defined( 'ABSPATH' ) || exit;

$yayloyalty_heading           = PlacementOptions::heading( $yayloyalty_options, __( 'Your referral link', 'yayloyalty' ) );
$yayloyalty_referral_field_id = wp_unique_id( 'yayloyalty-referral-link-' );
?>
<section class="yayloyalty-account__section">
    <?php if ( '' !== $yayloyalty_heading ) : ?>
        <h3 class="yayloyalty-account__title"><?php echo esc_html( $yayloyalty_heading ); ?></h3>
    <?php endif; ?>
    <label class="screen-reader-text" for="<?php echo esc_attr( $yayloyalty_referral_field_id ); ?>"><?php esc_html_e( 'Your link', 'yayloyalty' ); ?></label>
    <?php require __DIR__ . '/referral-link.php'; ?>
</section>
