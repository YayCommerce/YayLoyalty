<?php
/**
 * My Account → Rewards: the points card, the member's tier (account-tier.php, Pro only), ways to earn and redeem,
 * the guest order claim form, then the points history.
 * Styled by assets/storefront/account/account-rewards.css; each partial by the CSS file named after it.
 *
 * @var array $view AccountMyPoints::view().
 */

use YayLoyalty\Engine\Storefront\AccountMyPoints;
use YayLoyalty\Engine\Storefront\LauncherEarnRules;
use YayLoyalty\Engine\Storefront\LauncherPayload;

defined( 'ABSPATH' ) || exit;

// The names the partials read.
$yayloyalty_payload = $view['payload'];
$yayloyalty_card    = $view;
$yayloyalty_earn    = $view['earn'];
$yayloyalty_tier    = $view['tier'];
$yayloyalty_history = $view['history'];
$yayloyalty_shown   = $view['sections'];

$yayloyalty_earn_empty   = $yayloyalty_shown['earn'] && LauncherEarnRules::is_empty( $yayloyalty_earn );
$yayloyalty_redeem_empty = $yayloyalty_shown['redeem'] && LauncherPayload::redeem_is_empty( $yayloyalty_payload );

// Both lists print nothing when empty, so one card stands in for the shown lists when all of them are empty.
if ( $yayloyalty_shown['earn'] && $yayloyalty_shown['redeem'] ) {
    $yayloyalty_no_ways = $yayloyalty_earn_empty && $yayloyalty_redeem_empty ? 'both' : null;
} else {
    $yayloyalty_no_ways = $yayloyalty_earn_empty ? 'earn' : ( $yayloyalty_redeem_empty ? 'redeem' : null );
}
?>
<div class="yayloyalty-account">
    <p class="yayloyalty-account__intro"><?php echo esc_html( AccountMyPoints::intro() ); ?></p>
    <?php require __DIR__ . '/points-card.php'; ?>
    <?php if ( $yayloyalty_shown['tier'] ) : ?>
        <?php require __DIR__ . '/account-tier.php'; ?>
    <?php endif; ?>
    <?php if ( null !== $yayloyalty_no_ways ) : ?>
        <?php require __DIR__ . '/no-ways-card.php'; ?>
    <?php else : ?>
        <?php if ( $yayloyalty_shown['earn'] ) : ?>
            <?php require __DIR__ . '/ways-to-earn.php'; ?>
        <?php endif; ?>
        <?php if ( $yayloyalty_shown['redeem'] ) : ?>
            <?php require __DIR__ . '/ways-to-redeem.php'; ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ( $yayloyalty_shown['claim'] ) : ?>
        <?php require __DIR__ . '/claim-order.php'; ?>
    <?php endif; ?>
    <?php if ( $yayloyalty_shown['history'] ) : ?>
        <?php require __DIR__ . '/points-history.php'; ?>
    <?php endif; ?>
</div>
