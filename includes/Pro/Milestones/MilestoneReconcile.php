<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Engine\Earning\Listeners\ListenerGuard;
use YayLoyalty\Engine\Earning\Listeners\OrderReversalListener;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\LedgerRepository;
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

    public function register(): void {
        add_action( 'yayloyalty_order_reversed', [ $this, 'on_order_reversed' ] );
    }

    public function on_order_reversed( \WC_Order $order ): void {
        ListenerGuard::for_order( 'MilestoneReconcile', 'milestone reconcile', (int) $order->get_id(), fn() => $this->reconcile( $order ) );
    }

    private function reconcile( \WC_Order $order ): void {
        $user_id = (int) $order->get_customer_id();

        if ( $user_id <= 0 ) {
            return;
        }

        $rows = $this->ledger->earn_rows_by_source( $user_id, LedgerSource::MILESTONE );

        if ( [] === $rows ) {
            return;
        }

        $standing = MilestoneStanding::for_user( $user_id, null );
        $outcomes = [];

        list( $reference_type, $reference_id, $reason ) = self::reference( $order );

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

            if ( $reached < MilestoneSteps::threshold( $trigger, $campaign->get_config(), $step['step'] ) ) {
                $outcome = $this->reversal->whole( $earn, $reference_type, $reference_id );

                // The refund already took back this step once, from a row since re-earned: key this reversal on the order.
                if ( Outcome::DUPLICATE === $outcome->get_status() && ReferenceType::ORDER !== $reference_type ) {
                    $outcome = $this->reversal->whole( $earn, ReferenceType::ORDER, (int) $order->get_id() );
                }

                $outcomes[] = $outcome;
            }
        }

        $points = OrderReversalListener::points_moved( $outcomes );

        if ( $points > 0 ) {
            /* translators: 1: points, 2: reason, e.g. "refund #12" */
            $order->add_order_note( sprintf( __( 'Reversed %1$d points (%2$s).', 'yayloyalty' ), $points, $reason ) );
        }
    }

    /**
     * What the reversal rows are keyed on: the order's latest refund, or the order itself when it is cancelled or trashed or has no refund.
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
