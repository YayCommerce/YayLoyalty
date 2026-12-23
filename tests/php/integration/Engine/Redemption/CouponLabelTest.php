<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Redemption\CouponProvider;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\RedemptionRepository;
use YayLoyalty\Repositories\RewardRepository;

require_once __DIR__ . '/FreeRewardTestCase.php';

/**
 * What WooCommerce prints for a loyalty coupon in the classic totals, with names written straight to the table as a
 * version before the name cleaner stored them.
 *
 * @group P-31
 */
final class CouponLabelTest extends FreeRewardTestCase {

    private const SCRIPT = '<img src=x onerror=alert(1)>Deal';

    private const QUOTED = 'Tom & Jerry\'s "deal"';

    public function test_a_stored_script_prints_as_text_for_the_points_discount_and_a_picked_reward() {
        foreach ( [ $this->points_discount(), $this->reward( RewardType::FREE_SHIPPING, [] ) ] as $reward ) {
            $label = $this->printed_label( $this->renamed( $reward, self::SCRIPT ) );

            $this->assertSame( '&lt;img src=x onerror=alert(1)&gt;Deal', $label );
        }
    }

    public function test_ampersands_and_quotes_read_right_in_the_label_and_the_cell_title() {
        foreach ( [ $this->points_discount(), $this->reward( RewardType::FREE_SHIPPING, [] ) ] as $reward ) {
            $label = $this->printed_label( $this->renamed( $reward, self::QUOTED ) );

            $this->assertSame( self::QUOTED, html_entity_decode( $label, ENT_QUOTES ) );
            // cart-totals.php puts the label through esc_attr() for data-title.
            $this->assertSame( self::QUOTED, html_entity_decode( esc_attr( $label ), ENT_QUOTES ) );
        }
    }

    public function test_another_coupons_label_is_unchanged() {
        $coupon = new \WC_Coupon();
        $coupon->set_code( 'summer' );

        $this->assertSame( 'Coupon: <em>summer</em>', $this->provider()->label( 'Coupon: <em>summer</em>', $coupon ) );
    }

    public function test_the_block_carts_label_stays_raw() {
        $this->assertSame( self::QUOTED, CouponProvider::display_label( $this->renamed( $this->points_discount(), self::QUOTED ) ) );
    }

    private function points_discount(): Reward {
        return ( new RewardRepository() )->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
    }

    private function renamed( Reward $reward, string $name ): Reward {
        $rewards = new RewardRepository();
        $rewards->update( (int) $reward->get_id(), [ 'name' => $name ], [ '%s' ] );

        return $rewards->find_reward( (int) $reward->get_id() );
    }

    private function provider(): CouponProvider {
        return new CouponProvider( RedemptionService::build( $this->intent ), $this->intent, new RedemptionRepository() );
    }

    /** wc_cart_totals_coupon_label()'s output with a fresh provider, since the plugin's own has read the old name. */
    private function printed_label( Reward $reward ): string {
        remove_all_filters( 'woocommerce_cart_totals_coupon_label' );
        add_filter( 'woocommerce_cart_totals_coupon_label', [ $this->provider(), 'label' ], 10, 2 );

        $coupon = new \WC_Coupon();
        $coupon->set_code( $reward->get_coupon_code() );

        ob_start();
        wc_cart_totals_coupon_label( $coupon );

        return (string) ob_get_clean();
    }
}
