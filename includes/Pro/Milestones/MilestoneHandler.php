<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Points\Breakdown;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\Triggers\PurchaseHandler;
use YayLoyalty\Engine\Points\Triggers\TriggerHandler;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Utils\PointsMath;

defined( 'ABSPATH' ) || exit;

/** Flat points for a milestone a shopper's order reaches. Which steps it reaches is MilestoneSteps', per order. */
final class MilestoneHandler implements TriggerHandler {

    /** The triggers it pays. */
    public const TRIGGERS = [ CampaignTrigger::FIRST_ORDER, CampaignTrigger::ORDER_COUNT, CampaignTrigger::SPEND_MILESTONE ];

    private string $trigger;

    /** @param string $trigger One of TRIGGERS. */
    public function __construct( string $trigger ) {
        $this->trigger = $trigger;
    }

    public function trigger(): string {
        return $this->trigger;
    }

    /** A shopper's order; a first order also needs its campaign's minimum subtotal, compared as a purchase does. */
    public function is_eligible( Campaign $campaign, Context $ctx ): bool {
        if ( null === $ctx->get_user_id() || null === $ctx->get_order_id() ) {
            return false;
        }

        if ( CampaignTrigger::FIRST_ORDER !== $this->trigger ) {
            return true;
        }

        $min = PurchaseHandler::min_subtotal( $campaign->get_config() );

        return $min <= 0 || PointsMath::snap( $ctx->get_order_subtotal() * $ctx->get_to_base_factor() ) >= $min;
    }

    public function compute_points( Campaign $campaign, Context $ctx ): Breakdown {
        return Breakdown::flat( $campaign->flat_points() );
    }

    public function advertised_points( Campaign $campaign ): float {
        return (float) $campaign->flat_points();
    }

    public function reference_type(): string {
        return ReferenceType::ORDER;
    }

    public function reference_id( Context $ctx ): ?int {
        return $ctx->get_order_id();
    }

    public function source(): string {
        return LedgerSource::MILESTONE;
    }
}
