<?php
/**
 * The member's tier card without the all-tiers table, placed by [yayloyalty_tier_progress] and its block.
 *
 * @var array $yayloyalty_tier    AccountMyPoints::member_tier(), with a tier name.
 * @var array $yayloyalty_options PlacementOptions::read().
 */

use YayLoyalty\Engine\Storefront\LauncherCopy;
use YayLoyalty\Engine\Storefront\PlacementOptions;

defined( 'ABSPATH' ) || exit;

$yayloyalty_heading         = PlacementOptions::heading( $yayloyalty_options, __( 'Your tier', 'yayloyalty' ) );
$yayloyalty_tier_multiplier = (float) $yayloyalty_tier['multiplier'] > 1 ? LauncherCopy::tier_multiplier( $yayloyalty_tier['multiplier'] ) : null;
?>
<section class="yayloyalty-account__section">
    <?php if ( '' !== $yayloyalty_heading ) : ?>
        <h3 class="yayloyalty-account__title"><?php echo esc_html( $yayloyalty_heading ); ?></h3>
    <?php endif; ?>
    <div class="yayloyalty-account__tiers-card">
        <?php require __DIR__ . '/tier-summary.php'; ?>
    </div>
</section>
