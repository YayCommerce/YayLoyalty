<?php
namespace YayLoyalty\Pro\Services;

use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Points\Multiplier;
use YayLoyalty\Models\Tier;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * The tier and multiplier a customer held when an order was placed, saved on the order so every award
 * from it uses them. Written while the order has none or is still a block checkout draft, never after.
 * A tierless customer is saved with no tier, so the order pays ×1 even if they gain one before completion.
 */
final class OrderTierSnapshot {

    public const META_KEY = '_yayloyalty_order_tier';

    private const DRAFT_STATUS = 'checkout-draft';

    public function register(): void {
        add_action( 'woocommerce_checkout_create_order', [ self::class, 'stage' ], 20, 1 );
        add_action( 'woocommerce_store_api_checkout_update_order_meta', [ self::class, 'stage' ], 20, 1 );
        // Before OrderListener (10), so a new order's staged preview already reads the snapshot.
        add_action( 'woocommerce_new_order', [ self::class, 'on_new_order' ], 5, 2 );

        // Subscriptions copies an order's meta to its subscription and on to each renewal; a renewal takes its own.
        foreach ( [ 'subscription', 'renewal_order', 'resubscribe_order' ] as $type ) {
            add_filter( 'wc_subscriptions_' . $type . '_data', [ self::class, 'without_snapshot' ] );
        }
    }

    /**
     * @param mixed $data Meta key to value, as Subscriptions copies it.
     * @return mixed
     */
    public static function without_snapshot( $data ) {
        if ( is_array( $data ) ) {
            unset( $data[ self::META_KEY ] );
        }

        return $data;
    }

    /**
     * Stages the meta only; both checkout hooks that call this save the order afterwards. Returns whether it staged.
     *
     * @param \WC_Order $order
     */
    public static function stage( $order ): bool {
        if ( ! $order instanceof \WC_Order || ! self::is_writable( $order ) ) {
            return false;
        }

        $live = TierMultiplier::read( (int) $order->get_customer_id() );

        $order->update_meta_data(
            self::META_KEY,
            [
                'user_id'    => (int) $order->get_customer_id(),
                'tier_id'    => null === $live ? null : $live->get_tier_id(),
                'multiplier' => null === $live ? Tier::MULTIPLIER_MIN : $live->get_factor(),
            ]
        );

        return true;
    }

    /**
     * Every order that no checkout hook saw: Subscriptions renewals, admin and REST orders.
     *
     * @param int       $order_id
     * @param \WC_Order $order
     */
    public static function on_new_order( $order_id, $order = null ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the hook's signature.
        if ( self::stage( $order ) ) {
            PendingPoints::save_meta( $order );
        }
    }

    /**
     * The saved multiplier: the tier's, Multiplier::none() for a customer who had no tier, or null when
     * the order has no snapshot (placed before 1.1.1, by a guest, or with tiers off), it is malformed, or
     * it was saved for another customer than $user_id (the order was reassigned).
     */
    public static function read( \WC_Order $order, int $user_id ): ?Multiplier {
        $saved = $order->get_meta( self::META_KEY );

        if ( '' === $saved || null === $saved ) {
            return null;
        }

        $owner   = is_array( $saved ) ? ( $saved['user_id'] ?? null ) : null;
        $tier_id = is_array( $saved ) ? ( $saved['tier_id'] ?? null ) : null;
        $factor  = is_array( $saved ) ? Tier::normalize_multiplier( $saved['multiplier'] ?? null ) : null;

        if ( null === $factor || ! is_numeric( $owner ) || ( null !== $tier_id && ! is_numeric( $tier_id ) ) ) {
            Log::warning( 'OrderTierSnapshot', 'order #' . $order->get_id() . ': ignored a malformed tier snapshot' );

            return null;
        }

        if ( (int) $owner !== $user_id ) {
            return null;
        }

        return null === $tier_id ? Multiplier::none() : new Multiplier( $factor, (int) $tier_id );
    }

    /** A customer's order, tiers on, with no snapshot yet or still a draft. */
    private static function is_writable( \WC_Order $order ): bool {
        if ( (int) $order->get_customer_id() <= 0 || ! TierEvaluator::is_enabled() ) {
            return false;
        }

        return '' === $order->get_meta( self::META_KEY ) || self::DRAFT_STATUS === $order->get_status();
    }
}
