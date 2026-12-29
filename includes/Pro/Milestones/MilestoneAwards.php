<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Engine\Earning\Listeners\ListenerGuard;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Engine\Points\Result;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Log;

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
        // A claimed order is the shopper's own: it pays the steps it takes them to, as if it had completed in the account.
        add_action( 'yayloyalty_order_claimed', [ $this, 'on_order_awarded' ] );
        add_filter( 'yayloyalty_order_pending_points', [ $this, 'on_pending_points' ], 10, 2 );
    }

    public function on_order_awarded( \WC_Order $order ): void {
        ListenerGuard::for_order( 'MilestoneAwards', 'milestone award', (int) $order->get_id(), fn() => $this->award( $order ) );
    }

    /**
     * Adds the bonus of every step an open order would pay on completion, read now, to its pending points.
     * A failure leaves the purchase preview staged and is logged.
     */
    public function on_pending_points( int $points, \WC_Order $order ): int {
        $user_id = (int) $order->get_customer_id();
        $bonus   = 0;

        // An order saved before its items (wc_create_order(), the admin's new order) is staged again once it has them.
        if ( $user_id <= 0 || [] === $order->get_items() ) {
            return $points;
        }

        try {
            foreach ( $this->crossed( $order, ContextFactory::from_order( $order ), true ) as list( , $result, $qualifier ) ) {
                $bonus += $this->holds( $user_id, $qualifier ) ? 0 : (int) $result->get_points();
            }
        } catch ( \Throwable $e ) {
            Log::error( 'MilestoneAwards', 'order #' . (int) $order->get_id() . ' pending milestones: ' . $e->getMessage() );

            return $points;
        }

        return $points + $bonus;
    }

    /** @throws \InvalidArgumentException When the order has no creation date (ListenerGuard catches it). */
    private function award( \WC_Order $order ): void {
        $user_id = (int) $order->get_customer_id();

        if ( $user_id <= 0 || Reversal::is_all_refunded( $order ) ) {
            return;
        }

        $ctx         = ContextFactory::from_order( $order );
        $last        = null;
        $by_campaign = [];

        try {
            foreach ( $this->crossed( $order, $ctx, false ) as list( $trigger, $result, $qualifier ) ) {
                $outcome = $this->service->award_step( $trigger, $result, $ctx, $qualifier, fn(): bool => $this->holds( $user_id, $qualifier ) );

                $by_campaign[ (int) $result->get_campaign()->get_id() ][] = $outcome;

                if ( Outcome::AWARDED === $outcome->get_status() && null !== $outcome->get_entry() ) {
                    $last = $outcome->get_entry();
                }
            }
        } finally {
            // Also when a step throws: the steps before it are paid, and a later run finds them paid and tells no one.
            foreach ( $by_campaign as $outcomes ) {
                OrderListener::note_earned( $order, ...$outcomes );
            }

            if ( null !== $last ) {
                Emails::relay_milestones( $last );
            }
        }
    }

    /**
     * Every step the order takes its shopper to, with its campaign's Result and earn qualifier.
     *
     * @param bool $is_open Whether the order is still open: its standing after is then read as if it completed.
     * @return array<int, array{0: string, 1: Result, 2: string}> [ trigger, Result, qualifier ] per step.
     */
    private function crossed( \WC_Order $order, Context $ctx, bool $is_open ): array {
        $user_id = (int) $order->get_customer_id();
        $results = [];

        foreach ( MilestoneHandler::TRIGGERS as $trigger ) {
            $results[ $trigger ] = $this->engine->evaluate_each( $trigger, $ctx );
        }

        // The standing loads the shopper's orders: read only when a milestone campaign matches.
        if ( [] === array_merge( ...array_values( $results ) ) ) {
            return [];
        }

        $before = MilestoneStanding::for_user( $user_id, (int) $order->get_id() );
        $after  = $is_open ? MilestoneStanding::with_order( $before, $order ) : MilestoneStanding::for_user( $user_id, null );
        $steps  = [];

        foreach ( $results as $trigger => $trigger_results ) {
            foreach ( $trigger_results as $result ) {
                $campaign = $result->get_campaign();

                foreach ( MilestoneSteps::crossed( $trigger, $campaign->get_config(), MilestoneStanding::of( $trigger, $before ), MilestoneStanding::of( $trigger, $after ) ) as $step ) {
                    $steps[] = [ $trigger, $result, IdempotencyKey::milestone_qualifier( (int) $campaign->get_id(), $step ) ];
                }
            }
        }

        return $steps;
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
