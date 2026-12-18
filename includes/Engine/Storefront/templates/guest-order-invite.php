<?php
/**
 * The order-received page's line for a guest whose order can earn. Styled by assets/storefront/thankyou-points.css.
 *
 * @var array{line: string, url: string} $yayloyalty_invite GuestOrderInvite::render_on_order_page().
 */

use YayLoyalty\Engine\Storefront\GuestOrderInvite;
use YayLoyalty\Engine\Storefront\ThankYouPoints;

defined( 'ABSPATH' ) || exit;

$yayloyalty_class = ThankYouPoints::CSS_CLASS;
?>
<section class="<?php echo esc_attr( $yayloyalty_class . ' ' . $yayloyalty_class . '--guest' ); ?>">
    <p class="<?php echo esc_attr( $yayloyalty_class ); ?>__invite"><?php echo esc_html( $yayloyalty_invite['line'] ); ?></p>
    <a class="<?php echo esc_attr( $yayloyalty_class ); ?>__button" href="<?php echo esc_url( $yayloyalty_invite['url'] ); ?>"><?php echo esc_html( GuestOrderInvite::button() ); ?></a>
</section>
