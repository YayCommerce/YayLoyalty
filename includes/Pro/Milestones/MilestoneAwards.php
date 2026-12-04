<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Engine\Earning\Listeners\ListenerGuard;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\LedgerRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Pays the milestone steps a completed order takes its shopper to: one row per live campaign step, never
 * a step the shopper already holds. No back-pay: only the order that crosses a step pays it.
 */
final class MilestoneAwards {

    private EarningService $service;

    private PointsEngine $engine;

    private LedgerRepository $ledger;

    public function __construct( EarningService $service, PointsEngine $engine, LedgerRepository $ledger ) {
        $this->service = $service;
        $this->engine  = $engine;
        $this->ledger  = $ledger;
    }

    public static function build(): self {
        return new self( EarningService::build(), PointsEngine::build( new CampaignRepository() ), new LedgerRepository() );
    }

    public function register(): void {
        add_action( 'yayloyalty_order_awarded', [ $this, 'on_order_awarded' ] );
    }

    public function on_order_awarded( \WC_Order $order ): void {
        ListenerGuard::for_order( 'MilestoneAwards', 'milestone award', (int) $order->get_id(), fn() => $this->award( $order ) );
    }

    /** @throws \InvalidArgumentException When the order has no creation date (ListenerGuard catches it). */
    private function award( \WC_Order $order ): void {
        $user_id = (int) $order->get_customer_id();

        if ( $user_id <= 0 ) {
            return;
        }

        $ctx     = ContextFactory::from_order( $order );
        $results = [];

        foreach ( MilestoneHandler::TRIGGERS as $trigger ) {
            $results[ $trigger ] = $this->engine->evaluate_each( $trigger, $ctx );
        }

        // The standing loads the shopper's orders: read only when a milestone campaign matches.
        if ( [] === array_merge( ...array_values( $results ) ) ) {
            return;
        }

        $before = MilestoneStanding::for_user( $user_id, (int) $order->get_id() );
        $after  = MilestoneStanding::for_user( $user_id, null );
        $last   = null;

        foreach ( $results as $trigger => $trigger_results ) {
            foreach ( $trigger_results as $result ) {
                $campaign = $result->get_campaign();
                $steps    = MilestoneSteps::crossed( $trigger, $campaign->get_config(), self::standing( $trigger, $before ), self::standing( $trigger, $after ) );

                foreach ( $steps as $step ) {
                    $qualifier = IdempotencyKey::milestone_qualifier( (int) $campaign->get_id(), $step );
                    $outcome   = $this->service->award_step( $trigger, $result, $ctx, $qualifier, fn(): bool => $this->holds( $user_id, $qualifier ) );

                    OrderListener::note_earned( $order, $outcome );

                    if ( Outcome::AWARDED === $outcome->get_status() && null !== $outcome->get_entry() ) {
                        $last = $outcome->get_entry();
                    }
                }
            }
        }

        if ( null !== $last ) {
            Emails::relay_milestones( $last );
        }
    }

    /**
     * A trigger's standing as MilestoneSteps compares it; a first order's is 1 once another order counts.
     *
     * @param array{count: int, spend: float, has_earlier_order: bool} $standing MilestoneStanding::for_user().
     */
    private static function standing( string $trigger, array $standing ): float {
        switch ( $trigger ) {
            case CampaignTrigger::SPEND_MILESTONE:
                return $standing['spend'];
            case CampaignTrigger::ORDER_COUNT:
                return (float) $standing['count'];
            default:
                return $standing['has_earlier_order'] ? 1.0 : 0.0;
        }
    }

    /** Whether the shopper holds a live row for this step: earned on any order and not wholly taken back. */
    private function holds( int $user_id, string $qualifier ): bool {
        foreach ( $this->ledger->earn_rows_by_source( $user_id, LedgerSource::MILESTONE ) as $earn ) {
            if ( IdempotencyKey::qualifier_of( (string) $earn->get_idempotency_key() ) === $qualifier && $earn->get_points() > $this->ledger->sum_refunded_for( $earn ) ) {
                return true;
            }
        }

        return false;
    }
}
