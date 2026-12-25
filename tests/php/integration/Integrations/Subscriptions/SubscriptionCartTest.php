<?php
namespace YayTests\Integration\Integrations\Subscriptions;

use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Enums\RewardType;
use YayTests\Integration\Engine\Redemption\FreeRewardTestCase;

require_once dirname( __DIR__, 2 ) . '/Engine/Redemption/FreeRewardTestCase.php';
require_once __DIR__ . '/wcs-recurring-cart-stub.php';

/**
 * A loyalty discount on a cart with a subscription comes off the first payment and never off later renewals.
 *
 * @group B-21
 */
final class SubscriptionCartTest extends FreeRewardTestCase {

	/** @var int */
	private $instance_id = 0;

	public function set_up() {
		parent::set_up();
		\WC_Subscriptions_Cart::attach();
		WC()->cart->add_to_cart( $this->product( 60 )->get_id(), 1 );
	}

	public function tear_down() {
		if ( $this->instance_id ) {
			\WC_Shipping_Zones::get_zone( 0 )->delete_shipping_method( $this->instance_id );
		}

		parent::tear_down();
	}

	public function test_a_points_discount_comes_off_the_first_payment_only() {
		$this->intent->set( 1000 );
		WC()->cart->calculate_totals();
		WC()->cart->calculate_totals();

		$this->assertSame( 1000, $this->intent->get() );
		$this->assertContains( RedemptionService::build( $this->intent )->flexible_discount_code(), WC()->cart->get_applied_coupons() );
		$this->assertSame( 50.0, (float) WC()->cart->get_total( 'edit' ) );
		$this->assertSame( [], \WC_Subscriptions_Cart::$recurring_cart->get_applied_coupons() );
		$this->assertSame( 60.0, (float) \WC_Subscriptions_Cart::$recurring_cart->get_total( 'edit' ) );
	}

	public function test_the_shopper_removing_the_discount_still_cancels_it() {
		$this->intent->set( 1000 );
		WC()->cart->calculate_totals();

		WC()->cart->remove_coupon( RedemptionService::build( $this->intent )->flexible_discount_code() );
		WC()->cart->calculate_totals();

		$this->assertSame( 0, $this->intent->get() );
		$this->assertSame( 60.0, (float) WC()->cart->get_total( 'edit' ) );
	}

	public function test_free_shipping_frees_the_first_payment_only() {
		$this->instance_id = (int) \WC_Shipping_Zones::get_zone( 0 )->add_shipping_method( 'flat_rate' );
		update_option(
			'woocommerce_flat_rate_' . $this->instance_id . '_settings',
			[
				'title'      => 'Flat rate',
				'tax_status' => 'none',
				'cost'       => '7',
			]
		);
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		WC()->shipping()->load_shipping_methods();
		WC()->customer->set_shipping_country( 'US' );
		WC()->customer->set_shipping_state( 'CA' );
		WC()->customer->set_shipping_postcode( '90210' );
		$reward = $this->reward( RewardType::FREE_SHIPPING, [] );
		WC()->cart->calculate_totals();

		$this->pick( [ (int) $reward->get_id() ] );

		$this->assertContains( (int) $reward->get_id(), $this->intent->rewards() );
		$this->assertSame( 60.0, (float) WC()->cart->get_total( 'edit' ) );
		$this->assertSame( 67.0, (float) \WC_Subscriptions_Cart::$recurring_cart->get_total( 'edit' ) );
	}

	public function test_a_subscription_is_never_given_as_a_free_product() {
		$subscription = $this->product( 18 );
		$subscription->update_meta_data( '_yay_tests_subscription', 'yes' );
		$subscription->save();
		$reward = $this->reward( RewardType::FREE_PRODUCT, [ 'product_id' => $subscription->get_id(), 'qty' => 1 ] );

		$this->pick( [ (int) $reward->get_id() ] );

		$this->assertNotContains( $reward->get_coupon_code(), WC()->cart->get_applied_coupons() );
		$this->assertCount( 1, WC()->cart->get_cart() );
	}

	/**
	 * @group P-38
	 * @dataProvider copies
	 */
	public function test_subscriptions_never_copies_an_orders_points( string $type ) {
		$points = array_fill_keys( [ '_yayloyalty_points_pending', '_yayloyalty_points_pending_user', '_yayloyalty_points_released_at', '_yayloyalty_points_earned', '_yayloyalty_campaign_id', '_yayloyalty_award_basis', '_yayloyalty_points_redeemed', '_yayloyalty_redeem_value' ], '60' );

		$this->assertSame( [ '_other' => 1 ], apply_filters( 'wc_subscriptions_' . $type . '_data', $points + [ '_other' => 1 ] ) );
	}

	public static function copies(): array {
		return [ [ 'subscription' ], [ 'renewal_order' ], [ 'resubscribe_order' ] ];
	}
}
