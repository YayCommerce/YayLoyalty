<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Engine\Earning\Listeners\ListenerGuard;
use YayLoyalty\Engine\Earning\Listeners\OrderReversalListener;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\AnonymousId;
use YayLoyalty\Utils\PointsMath;

defined( 'ABSPATH' ) || exit;

/**
 * After a refund, cancel or trash, takes back whole every order count or spend step the shopper no longer reaches,
 * on any of their orders. First order steps are left to their own order's cancel or full refund.
 */
final class MilestoneReconcile {

    private Reversal $reversal;

    private LedgerRepository $ledger;

    private CampaignRepository $campaigns;

    public function __construct( Reversal $reversal, LedgerRepository $ledger, CampaignRepository $campaigns ) {
        $this->reversal  = $reversal;
        $this->ledger    = $ledger;
        $this->campaigns = $campaigns;
    }

    public static function build(): self {
        return new self( Reversal::build(), new LedgerRepository(), new CampaignRepository() );
    }

    /** After a deleted refund too, at 20, once Lite restored what it reversed: a restored step may no longer be reached. */
    public function register(): void {
        add_filter( 'yayloyalty_milestones_reconciled', '__return_true' );
        add_action( 'yayloyalty_order_reversed', [ $this, 'on_order_reversed' ] );
        add_action( 'woocommerce_refund_deleted', [ $this, 'on_refund_deleted' ], 20, 2 );
    }

    public function on_order_reversed( \WC_Order $order ): void {
        ListenerGuard::for_order( 'MilestoneReconcile', 'milestone reconcile', (int) $order->get_id(), fn() => $this->reconcile( $order ) );
    }

    public function on_refund_deleted( int $refund_id, int $order_id ): void {
        $order = wc_get_order( $order_id );

        if ( $order instanceof \WC_Order ) {
            $this->on_order_reversed( $order );
        }
    }

    /** For the order's customer, and for the one it earned for before it moved to them. */
    private function reconcile( \WC_Order $order ): void {
        $customer_id = (int) $order->get_customer_id();
        $earner      = $this->ledger->earn_row_of_another_customer( (int) $order->get_id(), $customer_id );
        $outcomes    = $this->reconcile_customer( $order, $customer_id );

        // An erased record has no orders to stand on, so nothing it holds is judged again.
        if ( null !== $earner && ! AnonymousId::is_anonymous( $earner->get_user_id() ) ) {
            $outcomes = array_merge( $outcomes, $this->reconcile_customer( $order, $earner->get_user_id() ) );
        }

        OrderReversalListener::note_reversed( $order, $outcomes, self::reference( $order )[2] );
    }

    /** @return Outcome[] */
    private function reconcile_customer( \WC_Order $order, int $user_id ): array {
        $rows = $user_id > 0 ? $this->ledger->earn_rows_by_source( $user_id, LedgerSource::MILESTONE ) : [];

        if ( [] === $rows ) {
            return [];
        }

        $standing = MilestoneStanding::for_user( $user_id, null );
        $outcomes = [];

        // An order keeps counting for the customer it earned for, or a small refund after it moved would take their whole step.
        foreach ( $this->moved_away( $user_id ) as $moved ) {
            $standing = MilestoneStanding::with_order( $standing, $moved );
        }

        list( $reference_type, $reference_id ) = self::reference( $order );

        foreach ( $rows as $earn ) {
            $step = IdempotencyKey::parse_milestone( IdempotencyKey::qualifier_of( (string) $earn->get_idempotency_key() ) );

            if ( null === $step || $earn->get_points() <= $this->ledger->sum_refunded_for( $earn, false ) ) {
                continue;
            }

            $campaign = $this->campaigns->find_campaign( $step['campaign_id'] );

            if ( null === $campaign || ! in_array( $campaign->get_trigger(), [ CampaignTrigger::ORDER_COUNT, CampaignTrigger::SPEND_MILESTONE ], true ) ) {
                continue;
            }

            $trigger = $campaign->get_trigger();
            $reached = CampaignTrigger::SPEND_MILESTONE === $trigger ? PointsMath::snap( $standing['spend'] ) : (float) $standing['count'];

            if ( $reached < MilestoneSteps::threshold( $trigger, $step['step'] ) ) {
                $outcome = ReferenceType::REFUND === $reference_type ? $this->reversal->whole( $earn, $reference_type, $reference_id ) : null;

                // Without a refund, or when the refund already took back this step from a row since re-earned, the key is the
                // earn's own order: unique to that row, so another order's cancel never spends it.
                if ( null === $outcome || Outcome::DUPLICATE === $outcome->get_status() ) {
                    $outcome = $this->reversal->whole( $earn, ReferenceType::ORDER, (int) $earn->get_order_id() );
                }

                $outcomes[] = $outcome;
            }
        }

        return $outcomes;
    }

    /**
     * The paid orders that earned for the customer and belong to someone else now, without those refunded in full.
     *
     * @return \WC_Order[]
     */
    private function moved_away( int $user_id ): array {
        $order_ids = $this->ledger->order_ids_earned_by( $user_id );

        // An empty post__in would match every order.
        if ( [] === $order_ids ) {
            return [];
        }

        $orders = wc_get_orders(
            [
                'post__in' => $order_ids,
                'status'   => OrderStatus::paid(),
                'limit'    => -1,
            ]
        );

        return array_filter( $orders, static fn( \WC_Order $order ) => (int) $order->get_customer_id() !== $user_id && ! Reversal::is_all_refunded( $order ) );
    }

    /**
     * What the reversal rows are keyed on: the order's latest refund, or ORDER (keyed on each earn's own order) when it is cancelled or trashed or has no refund.
     *
     * @return array{0: string, 1: int, 2: string} [ reference type, reference id, the note's reason ]
     */
    private static function reference( \WC_Order $order ): array {
        $order_id = (int) $order->get_id();
        $refund   = Reversal::refunds( $order_id, 1 )[0] ?? null;

        if ( in_array( $order->get_status(), [ 'cancelled', 'trash' ], true ) ) {
            return [ ReferenceType::ORDER, $order_id, __( 'order cancelled', 'yayloyalty' ) ];
        }

        if ( ! $refund instanceof \WC_Order_Refund ) {
            return [ ReferenceType::ORDER, $order_id, __( 'order refunded', 'yayloyalty' ) ];
        }

        /* translators: %d: refund id */
        return [ ReferenceType::REFUND, (int) $refund->get_id(), sprintf( __( 'refund #%d', 'yayloyalty' ), (int) $refund->get_id() ) ];
    }
}
