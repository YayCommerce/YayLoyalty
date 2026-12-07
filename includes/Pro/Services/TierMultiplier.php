<?php
namespace YayLoyalty\Pro\Services;

use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\Multiplier;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\TierRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Answers PointsEngine::MULTIPLIER_FILTER with the customer's tier multiplier. An award for an order
 * with an OrderTierSnapshot uses the tier saved when the order was placed, so every award from one order
 * pays at one tier. Any other award reads the tier the customer holds now. Guests, tierless customers,
 * a deleted tier and tiers off all leave the multiplier neutral. A customer's entry is forgotten when
 * their tier changes, so a later award in the same request without a snapshot reads the new tier.
 */
final class TierMultiplier {

    /** @var array<int, Multiplier|null> Per user id for this request; null means no tier multiplier. */
    private $by_user = [];

    /** @var array<string, Multiplier|null> Per order and user id for this request: its snapshot, or null when it has none. */
    private $by_order = [];

    public function register(): void {
        add_filter( PointsEngine::MULTIPLIER_FILTER, [ $this, 'for_context' ], 10, 3 );
        add_action( 'yayloyalty_tier_changed', [ $this, 'forget' ] );
    }

    /** @param int $user_id The customer whose tier changed. */
    public function forget( $user_id ): void {
        unset( $this->by_user[ (int) $user_id ] );
    }

    /**
     * @param mixed    $multiplier The filtered value, Multiplier::none() unless another subscriber ran.
     * @param Campaign $campaign   The campaign that pays; unused, a tier multiplies every campaign.
     * @param Context  $ctx        The event.
     * @return mixed The tier's Multiplier, or $multiplier unchanged.
     */
    public function for_context( $multiplier, Campaign $campaign, Context $ctx ) {
        $user_id = $ctx->get_user_id();

        if ( null === $user_id || ! TierEvaluator::is_enabled() ) {
            return $multiplier;
        }

        $snapshot = $this->snapshot( $ctx->get_order_id(), $user_id );

        if ( null !== $snapshot ) {
            return $snapshot->is_neutral() ? $multiplier : $snapshot;
        }

        if ( ! array_key_exists( $user_id, $this->by_user ) ) {
            $this->by_user[ $user_id ] = self::read( $user_id );
        }

        return $this->by_user[ $user_id ] ?? $multiplier;
    }

    /** The order's saved tier multiplier for this customer, or null when there is no order or no snapshot of theirs. */
    private function snapshot( ?int $order_id, int $user_id ): ?Multiplier {
        if ( null === $order_id ) {
            return null;
        }

        $key = $order_id . ':' . $user_id;

        if ( ! array_key_exists( $key, $this->by_order ) ) {
            $order                  = wc_get_order( $order_id );
            $this->by_order[ $key ] = $order instanceof \WC_Order ? OrderTierSnapshot::read( $order, $user_id ) : null;
        }

        return $this->by_order[ $key ];
    }

    /** The multiplier of the customer's live tier, or null when they have none. */
    public static function read( int $user_id ): ?Multiplier {
        $customer = ( new CustomerRepository() )->find_by_user_id( $user_id );
        $tier_id  = null !== $customer ? $customer->get_tier_id() : null;

        if ( null === $tier_id ) {
            return null;
        }

        $tier = ( new TierRepository() )->find_live( $tier_id );

        return null !== $tier ? new Multiplier( $tier->get_multiplier(), (int) $tier->get_id() ) : null;
    }
}
