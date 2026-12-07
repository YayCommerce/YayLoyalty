<?php
namespace YayLoyalty\Pro\Renewals;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Points\Result;
use YayLoyalty\Enums\CampaignTrigger;

defined( 'ABSPATH' ) || exit;

/**
 * A renewal whose campaign replaces order points, refused entirely by an earning limit, earns the order's
 * normal points instead, under what the limit leaves, and the order notes say why. A renewal the limit
 * only cut counts as paid.
 */
final class RenewalFallback {

    public function register(): void {
        add_action( EarningService::LIMITED_ACTION, [ $this, 'on_limited' ], 10, 3 );
    }

    /**
     * @param mixed  $outcome The limited Outcome.
     * @param string $trigger CampaignTrigger value.
     * @param mixed  $ctx     The award's Context.
     */
    public function on_limited( $outcome, $trigger, $ctx ): void {
        if ( CampaignTrigger::RENEWAL !== $trigger || ! $outcome instanceof Outcome || ! $ctx instanceof Context ) {
            return;
        }

        if ( Outcome::SKIPPED !== $outcome->get_status() || EarningService::REASON_LIMIT_REACHED !== $outcome->get_reason() ) {
            return;
        }

        $evaluation = $outcome->get_evaluation();
        $campaign   = $evaluation instanceof Result ? $evaluation->get_campaign() : null;
        $order_id   = $ctx->get_order_id();
        $order      = null === $order_id ? null : wc_get_order( $order_id );

        if ( null === $campaign || empty( $campaign->get_config()['replace_purchase'] ) || ! $order instanceof \WC_Order ) {
            return;
        }

        $fallback = EarningService::build()->award( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order ) );
        $note     = Outcome::AWARDED === $fallback->get_status()
            /* translators: %s: renewal campaign name */
            ? __( 'The renewal campaign %s was skipped: the daily earning limit is reached. This renewal earns order points instead.', 'yayloyalty' )
            /* translators: %s: renewal campaign name */
            : __( 'The renewal campaign %s was skipped: the daily earning limit is reached. Order points were held back by the limit too.', 'yayloyalty' );

        RenewalTriggers::note_once( $order, sprintf( $note, $campaign->get_name() ) );

        if ( Outcome::AWARDED === $fallback->get_status() ) {
            OrderListener::note_earned( $order, $fallback );
        }
    }
}
