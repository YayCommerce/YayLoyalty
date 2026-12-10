<?php
/**
 * "Ways to redeem": the My Points tab's list, also in the launcher panel and placed by [yayloyalty_ways_to_redeem] and its block.
 * The points discount, then the offers Pro adds.
 * No stylesheet of its own: the list and its rows are rule-list-item.php and rule-list-item.css.
 *
 * @var array $yayloyalty_payload LauncherPayload::for_user(), or Launcher::view() in the panel: its `redeem` (null
 *                                 while the discount reward is not live) and `offers`.
 * @var array|null $yayloyalty_options PlacementOptions::read(); unset where everything shows.
 */

use YayLoyalty\Engine\Storefront\AccountMyPointsIcon;
use YayLoyalty\Engine\Storefront\LauncherCopy;
use YayLoyalty\Engine\Storefront\LauncherPayload;
use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Helpers\SettingsHelper;

defined( 'ABSPATH' ) || exit;

$yayloyalty_redeem = $yayloyalty_payload['redeem'];
$yayloyalty_offers = $yayloyalty_payload['offers'];

if ( LauncherPayload::redeem_is_empty( $yayloyalty_payload ) ) {
    return;
}

$yayloyalty_heading = PlacementOptions::heading( $yayloyalty_options ?? null, __( 'Ways to redeem', 'yayloyalty' ) );
$yayloyalty_items   = [];

if ( null !== $yayloyalty_redeem ) {
    $yayloyalty_items[] = [
        'icon'  => AccountMyPointsIcon::design( 'discount' ),
        'name'  => $yayloyalty_redeem['name'],
        'text'  => LauncherCopy::redeem_limits( $yayloyalty_redeem ),
        'value' => LauncherCopy::redeem_rate( $yayloyalty_redeem['points_per_unit'] ),
    ];
}

foreach ( $yayloyalty_offers as $yayloyalty_offer ) {
    $yayloyalty_items[] = [
        'icon'  => AccountMyPointsIcon::design( 'offer' ),
        'name'  => $yayloyalty_offer['name'],
        'text'  => $yayloyalty_offer['text'],
        'value' => SettingsHelper::points_text( $yayloyalty_offer['cost'] ),
    ];
}
?>
<section class="yayloyalty-account__section yayloyalty-account__redeem">
    <?php if ( '' !== $yayloyalty_heading ) : ?>
        <h3 class="yayloyalty-account__title"><?php echo esc_html( $yayloyalty_heading ); ?></h3>
    <?php endif; ?>
    <ul class="yayloyalty-account__list">
        <?php
        foreach ( $yayloyalty_items as $yayloyalty_item ) {
            require __DIR__ . '/rule-list-item.php';
        }
        ?>
    </ul>
</section>
