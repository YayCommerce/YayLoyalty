<?php
namespace YayLoyalty\Engine\Earning\Listeners;

use Automattic\WooCommerce\Utilities\OrderUtil;
use YayLoyalty\Engine\Admin\OrderMissingPoints;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\GuestOrders;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Points\Result;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Routes order statuses to staging, award and reversal. The only class that routes on WooCommerce
 * order status strings; OrderStatus holds the ones read elsewhere. Every handler is safe to re-fire: staging and release are idempotent,
 * and the ledger's UNIQUE idempotency_key guards the award.
 * Only `completed` awards, by product decision: a store that leaves orders at `processing`
 * must complete them for them to earn. Virtual orders get there from payment_complete().
 */
final class OrderListener {

    /** Where an order that left cancelled or the trash must land to count as restored. Not failed, refunded or another plugin's status. */
    private const LIVE_STATUSES = [ 'pending', 'on-hold', 'processing', 'completed' ];

    private const DEAD_STATUSES = [ 'cancelled', 'trash' ];

    /** Where an unpaid order must land for the points its failed payment returned to be debited again. */
    private const PAID_STATUSES = [ 'on-hold', 'processing', 'completed' ];

    /** Internal action that awards a completed order as its completion would. Arg: the \WC_Order. */
    public const AWARD_ACTION = 'yayloyalty_award_order';

    /** Internal action that stages an open order's pending points, for one whose first save was too early to. Arg: the \WC_Order. */
    public const STAGE_ACTION = 'yayloyalty_stage_order';

    private EarningService $service;

    private PendingPoints $pending;

    /** For the reversed-earlier check on a duplicate. */
    private LedgerRepository $ledger;

    /** @var array<int, true> Orders this request is saving with another customer. */
    private array $moving = [];

    /** Takes the statuses that reverse (cancelled, trash, refunded). */
    private OrderReversalListener $reversals;

    public function __construct( EarningService $service, PendingPoints $pending, LedgerRepository $ledger, OrderReversalListener $reversals ) {
        $this->service   = $service;
        $this->pending   = $pending;
        $this->ledger    = $ledger;
        $this->reversals = $reversals;
    }

    /**
     * Call once at boot, after settings are readable. Two hooks, because a new order's first
     * status never fires `woocommerce_order_status_changed`. `woocommerce_new_order` covers it.
     * `untrashed_post` is for an order restored from the trash: under HPOS that is a status change
     * from `trash`; under legacy post storage it fires only this hook, after WordPress restored the status.
     */
    public function register(): void {
        add_action( 'woocommerce_order_status_changed', [ $this, 'on_status_changed' ], 10, 4 );
        add_action( 'woocommerce_new_order', [ $this, 'on_order_created' ], 10, 2 );
        add_action( 'untrashed_post', [ $this, 'on_order_untrashed' ], 10, 1 );
        add_action( 'woocommerce_before_order_object_save', [ $this, 'before_order_saved' ] );
        add_action( 'woocommerce_after_order_object_save', [ $this, 'on_order_saved' ] );
        // After OrderReversalListener's own refund handling.
        add_action( 'woocommerce_order_refunded', [ $this, 'on_order_refunded' ], 20 );
        add_action( 'woocommerce_refund_deleted', [ $this, 'on_refund_deleted' ], 20, 2 );
        add_action( self::AWARD_ACTION, [ $this, 'on_award_requested' ] );
        add_action( self::STAGE_ACTION, [ $this, 'on_stage_requested' ] );
    }

    /** @param \WC_Abstract_Order $order */
    public function before_order_saved( $order ): void {
        if ( $order instanceof \WC_Order && $order->get_id() > 0 && array_key_exists( 'customer_id', $order->get_changes() ) ) {
            $this->moving[ $order->get_id() ] = true;
        }
    }

    /**
     * Moves an open order's pending points to its new customer, as one figure off and a fresh one on: each holds one
     * customer's lock, never two. Runs before the save's own status change is routed.
     *
     * @param \WC_Abstract_Order $order
     */
    public function on_order_saved( $order ): void {
        $order_id = (int) $order->get_id();

        if ( ! isset( $this->moving[ $order_id ] ) ) {
            return;
        }

        unset( $this->moving[ $order_id ] );

        // Read again: the saved object may be older than the staged figure.
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        if ( PendingPoints::is_held_by_another( $order ) ) {
            ListenerGuard::for_order( 'OrderListener', 'unstage', $order_id, fn() => $this->pending->unstage( $order_id ) );
        }

        // Also when nobody held any, as after an excluded customer; and in another plugin's status, which keeps pending points.
        if ( (int) $order->get_customer_id() > 0 && ! $order->has_status( array_merge( OrderStatus::finished(), [ 'checkout-draft', 'auto-draft' ] ) ) ) {
            ListenerGuard::for_order( 'OrderListener', 'stage', $order_id, fn() => $this->on_stageable( $order ) );
        }
    }

    /** `woocommerce_order_refunded` adapter: an open order's pending points are worked out again on what is left of it. */
    public function on_order_refunded( int $order_id ): void {
        ListenerGuard::for_order( 'OrderListener', 'restage', $order_id, fn() => $this->restage( $order_id ) );
    }

    /** `woocommerce_refund_deleted` adapter. */
    public function on_refund_deleted( int $refund_id, int $order_id ): void {
        $this->on_order_refunded( $order_id );
    }

    /** Restages an order's figure at what it would award now. A gate that blocks earning may lift before the order completes, so the figure stays. */
    private function restage( int $order_id ): void {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order || ErasedAccount::predates_erase( $order ) || GuestOrders::never_earns( $order ) ) {
            return;
        }

        $result = $this->preview( $order );

        if ( $result->is_awarded() || in_array( $result->get_reason(), [ Result::REASON_NO_CAMPAIGNS, Result::REASON_NOT_ELIGIBLE, Result::REASON_ZERO_POINTS ], true ) ) {
            $this->pending->restage( $order_id, self::pending_points( $order, $result ) );
        }
    }

    /**
     * STAGE_ACTION adapter. Reads the order again: one finished since $order was loaded has already released
     * its points, and would keep whatever is staged now.
     */
    public function on_stage_requested( \WC_Order $order ): void {
        $order = wc_get_order( $order->get_id() );

        if ( $order instanceof \WC_Order && in_array( $order->get_status(), [ 'pending', 'on-hold' ], true ) ) {
            $this->route( (int) $order->get_id(), $order->get_status(), $order );
        }
    }

    /** AWARD_ACTION adapter: a completed order is routed as a completion; any other status is ignored. */
    public function on_award_requested( \WC_Order $order ): void {
        if ( OrderStatus::AWARD === $order->get_status() ) {
            $this->route( (int) $order->get_id(), OrderStatus::AWARD, $order );
        }
    }

    /**
     * Routes on $to, never $order->get_status(): by the time a late callback runs,
     * the order may have moved again. $from also decides whether the order came back
     * from cancelled or the trash, or was paid after it failed, which is handled before the route.
     */
    public function on_status_changed( int $order_id, string $from, string $to, \WC_Order $order ): void {
        Log::debug( 'OrderListener', 'order #' . $order_id . ' ' . $from . ' -> ' . $to );

        if ( in_array( $from, self::DEAD_STATUSES, true ) && in_array( $to, self::LIVE_STATUSES, true ) ) {
            $this->restore( $order_id, $order );
        } elseif ( in_array( $from, OrderStatus::unpaid(), true ) && in_array( $to, self::PAID_STATUSES, true ) ) {
            ListenerGuard::for_order( 'OrderListener', 'late payment', $order_id, fn() => $this->reversals->on_paid_after_failure( $order ) );
        }

        $this->route( $order_id, $to, $order );

        // The failed payment took the pending points back, and `processing` stages none of its own.
        if ( 'failed' === $from && 'processing' === $to ) {
            ListenerGuard::for_order( 'OrderListener', 'stage', $order_id, fn() => $this->on_stageable( $order ) );
        }
    }

    /** `untrashed_post` adapter; anything that is not an order, or an order restored to a status that is not live, is ignored. */
    public function on_order_untrashed( int $order_id ): void {
        if ( ! OrderUtil::is_order( $order_id, wc_get_order_types() ) ) {
            return;
        }

        $order = wc_get_order( $order_id );

        if ( $order instanceof \WC_Order && in_array( $order->get_status(), self::LIVE_STATUSES, true ) ) {
            $this->restore( $order_id, $order );
        }
    }

    /** An order back from cancelled or the trash: hands it to the reversal listener under the guard. */
    private function restore( int $order_id, \WC_Order $order ): void {
        ListenerGuard::for_order( 'OrderListener', 'restore', $order_id, fn() => $this->reversals->on_uncancelled( $order ) );
    }

    /** Routes a new order's first status, which on_status_changed() never sees. */
    public function on_order_created( int $order_id, \WC_Order $order ): void {
        Log::debug( 'OrderListener', 'order #' . $order_id . ' created at ' . $order->get_status() );
        $this->route( $order_id, $order->get_status(), $order );
    }

    /**
     * Shared by both entry points. Nothing dedups here, because every step is idempotent.
     * on-hold stages but never awards: the money has not arrived. A status another plugin
     * registers falls through, because it is not ours to interpret.
     */
    private function route( int $order_id, string $to, \WC_Order $order ): void {
        if ( OrderStatus::AWARD === $to ) {
            // Its pending points left when it was marked, unless that release failed.
            if ( GuestOrders::never_earns( $order ) ) {
                ListenerGuard::for_order( 'OrderListener', 'release', $order_id, fn() => $this->pending->release( $order_id ) );
                return;
            }

            if ( ErasedAccount::predates_erase( $order ) ) {
                return;
            }

            ListenerGuard::for_order( 'OrderListener', 'award', $order_id, fn() => $this->on_awardable( $order ) );

            /**
             * Fires once a completed order's triggers are awarded; not for a guest order claimed later.
             * Internal seam, not a public API.
             *
             * @param \WC_Order $order
             */
            do_action( 'yayloyalty_order_awarded', $order );
            return;
        }
        switch ( $to ) {
            case 'pending':
            case 'on-hold':
                ListenerGuard::for_order( 'OrderListener', 'stage', $order_id, fn() => $this->on_stageable( $order ) );
                break;
            case 'cancelled':
            case 'trash':
                ListenerGuard::for_order( 'OrderListener', 'cancel', $order_id, fn() => $this->reversals->on_cancelled( $order ) );
                break;
            case 'refunded':
                ListenerGuard::for_order( 'OrderListener', 'refund', $order_id, fn() => $this->reversals->on_status_refunded( $order ) );
                break;
            case 'failed':
                ListenerGuard::for_order( 'OrderListener', 'failed', $order_id, fn() => $this->reversals->on_failed( $order ) );
                break;
            case 'processing':
            case 'checkout-draft':
                // Paid but not completed, or not yet an order: neither stages nor awards.
                break;
        }
    }

    /**
     * Previews the purchase and stages its points, unless the order already earned: it never earns twice.
     * Scores the hook's own object, never a re-read: `woocommerce_new_order` fires before WooCommerce saves the
     * line items, so a fresh read has none.
     *
     * @throws \InvalidArgumentException When the order has no creation date (ListenerGuard::run() catches it).
     */
    public function on_stageable( \WC_Order $order ): void {
        if ( ErasedAccount::predates_erase( $order ) || GuestOrders::never_earns( $order ) ) {
            return;
        }

        $order_id = (int) $order->get_id();
        $points   = self::pending_points( $order, $this->preview( $order ) );

        if ( $points > 0 && [] === $this->ledger->earn_rows_for_order( $order_id ) ) {
            $user_id = (int) $order->get_customer_id();
            $this->pending->stage( $order_id, $user_id > 0 ? $user_id : null, $points );
        }
    }

    /** @throws \InvalidArgumentException When the order has no creation date (ListenerGuard::run() catches it). */
    private function preview( \WC_Order $order ): Result {
        $result = $this->service->preview( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) );

        PreviewLog::write( 'OrderListener', 'order #' . $order->get_id() . ' stage', $result );

        return $result;
    }

    private static function pending_points( \WC_Order $order, Result $result ): int {
        /**
         * Filters the points an open order stages as pending: the purchase preview, which Pro adds its order
         * bonuses to. Internal seam, not a public API.
         *
         * @param int       $points The purchase preview; 0 when it awards nothing.
         * @param \WC_Order $order
         */
        return (int) apply_filters( 'yayloyalty_order_pending_points', $result->is_awarded() ? $result->get_points() : 0, $order );
    }

    /**
     * Calls award() once per order trigger and notes each outcome on the order. An order refunded in full has
     * nothing left to score, so it is only noted.
     *
     * @throws \InvalidArgumentException When the order has no creation date (ListenerGuard::run() catches it).
     */
    public function on_awardable( \WC_Order $order ): void {
        if ( ErasedAccount::predates_erase( $order ) || GuestOrders::never_earns( $order ) ) {
            return;
        }

        $order_id = (int) $order->get_id();

        if ( Reversal::is_all_refunded( $order ) ) {
            $this->pending->release( $order_id );

            // Silent for a guest, as note() is.
            if ( $order->get_customer_id() > 0 ) {
                $order->add_order_note( [] === $this->ledger->earn_rows_for_order( $order_id ) ? __( 'No points earned: the order was fully refunded.', 'yayloyalty' ) : self::reversed_note() );
            }

            return;
        }

        /**
         * Triggers one completed order is awarded for, in order. Internal seam: Pro appends its order triggers.
         *
         * @param string[]  $triggers CampaignTrigger values.
         * @param \WC_Order $order
         */
        $triggers = (array) apply_filters( 'yayloyalty_order_award_triggers', [ CampaignTrigger::PURCHASE ], $order );

        $is_paid_to_another = false;

        foreach ( $triggers as $trigger ) {
            $outcome = $this->service->award( (string) $trigger, ContextFactory::from_order( $order ) );

            PreviewLog::write_outcome( 'OrderListener', 'order #' . $order_id . ' ' . $trigger, $outcome );

            if ( Outcome::DUPLICATE === $outcome->get_status() && ( null === $outcome->get_entry() || $outcome->get_entry()->get_user_id() !== (int) $order->get_customer_id() ) ) {
                $is_paid_to_another = true;
            } else {
                $this->note( $order, $outcome );
            }
        }

        if ( $is_paid_to_another ) {
            $order->add_order_note( __( 'No points earned: this order already earned points for its previous customer.', 'yayloyalty' ) );
        }

        // Completed ends staging whatever the triggers answered: a skipped award would otherwise leave pending forever.
        $this->pending->release( $order_id );
    }

    /**
     * Tells the merchant what an award did. Silent for a guest (every guest
     * order would say so) and for a plain duplicate (a re-fired status).
     */
    private function note( \WC_Order $order, Outcome $outcome ): void {
        if ( self::note_earned( $order, $outcome ) ) {
            return;
        }

        switch ( $outcome->get_status() ) {
            case Outcome::SKIPPED:
                if ( Result::REASON_ZERO_POINTS === $outcome->get_reason() && Reversal::left_nothing_to_earn( $order ) ) {
                    $order->add_order_note( __( 'No points earned: every product in the order was refunded.', 'yayloyalty' ) );
                } elseif ( ProgramGate::REASON_NO_CUSTOMER !== $outcome->get_reason() ) {
                    /* translators: %s: the reason, as a sentence */
                    $order->add_order_note( sprintf( __( 'No points earned: %s', 'yayloyalty' ), self::reason_text( (string) $outcome->get_reason() ) ) );
                }
                break;
            case Outcome::DUPLICATE:
                if ( $this->ledger->sum_refunded_for( $outcome->get_entry() ) > 0 ) {
                    $order->add_order_note( self::reversed_note() );
                }
                break;
        }
    }

    private static function reversed_note(): string {
        return __( 'Points for this order were reversed earlier and are not awarded again (adjust manually if needed).', 'yayloyalty' );
    }

    /** Why an order earned nothing. The order is scored as of its own date, so the two labels about today don't fit. */
    private static function reason_text( string $reason ): string {
        $labels = [
            Result::REASON_NO_CAMPAIGNS => __( 'No matching campaign was live when the order was placed.', 'yayloyalty' ),
            Result::REASON_ZERO_POINTS  => __( 'The live campaigns gave this order 0 points.', 'yayloyalty' ),
        ];

        return $labels[ $reason ] ?? OrderMissingPoints::reason_label( $reason );
    }

    /**
     * Notes one campaign's awards in one line, and what an earning limit held back of them; false, noting nothing, for any other outcomes.
     * Public for awards written outside this listener on the same order.
     */
    public static function note_earned( \WC_Order $order, Outcome ...$outcomes ): bool {
        $points    = 0;
        $held_back = 0;
        $campaign  = null;

        foreach ( $outcomes as $outcome ) {
            if ( Outcome::AWARDED === $outcome->get_status() ) {
                $points    += $outcome->get_entry()->get_points();
                $campaign   = $outcome->get_evaluation() ? $outcome->get_evaluation()->get_campaign() : null;
                $held_back += $outcome->held_back();
            } elseif ( Outcome::SKIPPED === $outcome->get_status() && EarningService::REASON_LIMIT_REACHED === $outcome->get_reason() ) {
                $campaign   = $outcome->get_evaluation() ? $outcome->get_evaluation()->get_campaign() : null;
                $held_back += $outcome->held_back();
            }
        }

        $name = $campaign ? $campaign->get_name() : '-';

        if ( $points > 0 ) {
            /* translators: 1: points, 2: campaign name */
            $order->add_order_note( sprintf( __( 'Earned %1$d points (campaign: %2$s).', 'yayloyalty' ), $points, $name ) );

            // EarningService::AWARD_POINTS_FILTER lowered the award below what the campaign evaluated.
            if ( $held_back > 0 ) {
                /* translators: %d: points */
                $order->add_order_note( sprintf( __( '%d points were held back by an earning limit.', 'yayloyalty' ), $held_back ) );
            }

            return true;
        }

        if ( $held_back > 0 ) {
            /* translators: 1: campaign name, 2: points */
            $order->add_order_note( sprintf( __( 'No points earned (campaign: %1$s): an earning limit held back all %2$d points.', 'yayloyalty' ), $name, $held_back ) );

            return true;
        }

        return false;
    }
}
