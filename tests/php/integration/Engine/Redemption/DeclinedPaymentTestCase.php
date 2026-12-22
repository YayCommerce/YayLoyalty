<?php
namespace YayTests\Integration\Engine\Redemption;

use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Enums\Status;
use YayLoyalty\Models\Redemption;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\RedemptionRepository;
use YayLoyalty\Repositories\RewardRepository;
use YayLoyalty\Utils\Table;

require_once __DIR__ . '/FreeRewardTestCase.php';

/** Orders paid for with points, and what the ledger and the balance hold after each attempt. */
abstract class DeclinedPaymentTestCase extends FreeRewardTestCase {

    protected function service(): RedemptionService {
        return RedemptionService::build( $this->intent );
    }

    /** The built-in points discount, spending a typed amount at 100 points per 1.00. */
    protected function flexible(): Reward {
        $rewards = new RewardRepository();
        $reward  = $rewards->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
        $config  = array_merge(
            $reward->get_config(),
            [
                'redemption_mode'          => Reward::REDEMPTION_MODE_FREE_INPUT,
                'points_per_currency_unit' => 100,
                'min_points'               => 100,
                'increment'                => 1,
            ]
        );
        $rewards->update(
            (int) $reward->get_id(),
            [
                'config' => wp_json_encode( $config ),
                'status' => Status::ACTIVE,
            ],
            [ '%s', '%s' ]
        );

        return $rewards->find_by_slug( RewardRepository::FLEXIBLE_DISCOUNT_SLUG );
    }

    /** A 5.00 off coupon reward costing 100 points. */
    protected function five_off(): Reward {
        return $this->reward( RewardType::FIXED_COUPON, [ 'amount' => 5 ] );
    }

    /**
     * A pending order of one 50.00 product with a coupon line per code, as checkout leaves it.
     *
     * @param array<string, float> $discounts Coupon code => its discount.
     */
    protected function discounted_order( array $discounts ): \WC_Order {
        $product = $this->product( 50 );
        $order   = wc_create_order( [ 'customer_id' => $this->user_id ] );
        $line    = new \WC_Order_Item_Product();
        $line->set_product( $product );
        $line->set_quantity( 1 );
        $line->set_subtotal( 50 );
        $line->set_total( 50 - array_sum( $discounts ) );
        $order->add_item( $line );

        foreach ( $discounts as $code => $discount ) {
            $coupon = new \WC_Order_Item_Coupon();
            $coupon->set_code( $code );
            $coupon->set_discount( $discount );
            $order->add_item( $coupon );
        }

        $order->calculate_totals( false );
        $order->save();

        return $order;
    }

    /** The commit both checkouts run before the gateway. */
    protected function attempt( \WC_Order $order ): Outcome {
        return $this->service()->commit( wc_get_order( $order->get_id() ) );
    }

    protected function move( \WC_Order $order, string $status ): void {
        wc_get_order( $order->get_id() )->update_status( $status );
    }

    /** @return int[] The order's redeem and refund_redeem points, oldest first. */
    protected function moves( \WC_Order $order ): array {
        global $wpdb;

        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT points FROM `' . esc_sql( Table::name( 'ledger' ) ) . "` WHERE order_id = %d AND type IN ('redeem', 'refund_redeem') ORDER BY id", $order->get_id() ) ) ); // phpcs:ignore WordPress.DB -- tests read the table directly.
    }

    /** @return Redemption[] */
    protected function redemptions( \WC_Order $order ): array {
        return ( new RedemptionRepository() )->for_order( $order->get_id() );
    }

    protected function notes( \WC_Order $order ): string {
        return implode( "\n", array_map( static fn( $note ) => $note->content, wc_get_order_notes( [ 'order_id' => $order->get_id() ] ) ) );
    }

    /** Points spent somewhere else; the balance only. */
    protected function spend_elsewhere( int $points ): void {
        $this->ledger()->adjust( $this->user_id, -$points, 'spent elsewhere', 1, false );
    }
}
