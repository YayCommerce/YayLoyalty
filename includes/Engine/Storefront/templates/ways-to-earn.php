<?php
/**
 * "Ways to earn": the My Points tab's list, also in the launcher panel and placed by [yayloyalty_ways_to_earn] and its block.
 * Styled by assets/storefront/account/ways-to-earn.css; each row by rule-list-item.php.
 *
 * @var array      $yayloyalty_earn    LauncherEarnRules::for_viewer().
 * @var array|null $yayloyalty_options PlacementOptions::read(); unset where everything shows.
 */

use YayLoyalty\Engine\Storefront\LauncherEarnRules;
use YayLoyalty\Engine\Storefront\PlacementOptions;

defined( 'ABSPATH' ) || exit;

if ( LauncherEarnRules::is_empty( $yayloyalty_earn ) ) {
    return;
}

$yayloyalty_heading = PlacementOptions::heading( $yayloyalty_options ?? null, __( 'Ways to earn', 'yayloyalty' ) );
?>
<section class="yayloyalty-account__section yayloyalty-account__earn">
    <?php if ( '' !== $yayloyalty_heading ) : ?>
        <h3 class="yayloyalty-account__title"><?php echo esc_html( $yayloyalty_heading ); ?></h3>
    <?php endif; ?>
    <?php if ( [] !== $yayloyalty_earn['rows'] ) : ?>
        <ul class="yayloyalty-account__list">
            <?php
            foreach ( $yayloyalty_earn['rows'] as $yayloyalty_earn_row ) {
                $yayloyalty_item = LauncherEarnRules::list_item( $yayloyalty_earn_row );

                require __DIR__ . '/rule-list-item.php';
            }
            ?>
        </ul>
    <?php endif; ?>
    <?php if ( '' !== $yayloyalty_earn['limit_line'] ) : ?>
        <p class="yayloyalty-account__hint"><?php echo esc_html( $yayloyalty_earn['limit_line'] ); ?></p>
    <?php endif; ?>
</section>
