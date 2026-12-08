<?php
namespace YayLoyalty\Pro\Services;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Points\Multiplier;
use YayLoyalty\Engine\Storefront\LauncherCopy;
use YayLoyalty\Models\Tier;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * The tier and multiplier a customer held when an order was placed, saved on the order so every award
 * from it uses them. Written while the order has none, and again each time an unpaid order (a block checkout
 * draft, or a pending or failed order) is checked out, so it holds the tier at the payment that succeeds.
 * A tierless customer is saved with no tier, so the order pays ×1 even if they gain one before completion.
 */
final class OrderTierSnapshot {

    public const META_KEY = '_yayloyalty_order_tier';

    private const UNPAID_STATUSES = [ 'checkout-draft', 'pending', 'failed' ];

    /** @var array<int, true> Orders whose tier note this request already wrote. */
    private static $noted = [];

    public function register(): void {
        add_action( 'woocommerce_checkout_create_order', [ self::class, 'stage' ], 20, 1 );
        add_action( 'woocommerce_store_api_checkout_update_order_meta', [ self::class, 'stage' ], 20, 1 );
        add_action( 'woocommerce_before_pay_action', [ self::class, 'stage' ], 20, 1 );
        // Before WooCommerce's order attribution (2), which saves an admin order and so runs its award, and OrderListener (10).
        add_action( 'woocommerce_new_order', [ self::class, 'on_new_order' ], 1, 2 );
        add_action( EarningService::AWARDED_ACTION, [ self::class, 'note_tier' ] );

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
     * Stages the meta only; the checkout and pay-for-order hooks that call this save the order afterwards. Returns whether it staged.
     *
     * @param \WC_Order $order
     */
    public static function stage( $order ): bool {
        if ( ! $order instanceof \WC_Order || ! self::is_writable( $order ) ) {
            return false;
        }

        $user_id = (int) $order->get_customer_id();
        $live    = TierMultiplier::read( $user_id );

        $order->update_meta_data(
            self::META_KEY,
            [
                'user_id'    => $user_id,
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
     * Notes once per order per request the tier an award paid at, when it came from the order's snapshot.
     *
     * @param mixed $awarded The awarded Outcome.
     */
    public static function note_tier( $awarded ): void {
        $entry    = $awarded instanceof Outcome ? $awarded->get_entry() : null;
        $order_id = null === $entry ? null : $entry->get_order_id();
        $tier_id  = null === $entry ? null : $entry->get_tier_id();

        if ( null === $order_id || null === $tier_id || isset( self::$noted[ $order_id ] ) ) {
            return;
        }

        $order    = wc_get_order( $order_id );
        $snapshot = $order instanceof \WC_Order ? self::read( $order, $entry->get_user_id() ) : null;

        if ( null === $snapshot || $snapshot->get_tier_id() !== $tier_id ) {
            return;
        }

        self::$noted[ $order_id ] = true;
        $name                     = ( new TierRepository() )->names_by_id( [ $tier_id ] )[ $tier_id ] ?? '#' . $tier_id;

        $order->add_order_note(
            /* translators: 1: tier name, 2: its multiplier, as "1.5" */
            sprintf( __( 'Points for this order use the %1$s tier (×%2$s), the tier held when it was placed.', 'yayloyalty' ), $name, LauncherCopy::multiplier_number( $snapshot->get_factor() ) )
        );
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

    /** A customer's order (not a subscription, which Subscriptions also creates as one), tiers on, with no snapshot yet or still unpaid. */
    private static function is_writable( \WC_Order $order ): bool {
        if ( 'shop_order' !== $order->get_type() || (int) $order->get_customer_id() <= 0 || ! TierEvaluator::is_enabled() ) {
            return false;
        }

        return '' === $order->get_meta( self::META_KEY ) || in_array( $order->get_status(), self::UNPAID_STATUSES, true );
    }
}
