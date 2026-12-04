<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Utils\PointsMath;

defined( 'ABSPATH' ) || exit;

/**
 * Milestone step maths. A first order has step 1; an order count's step is the count; a spend's step k has the
 * threshold k × spend_amount. A step is crossed when before < threshold <= after.
 */
final class MilestoneSteps {

    /**
     * The steps an order crossed, lowest first.
     *
     * @param array<string, mixed> $config The campaign's config.
     * @param float                $before The standing without the order (first order: 1 when another order counts, else 0).
     * @param float                $after  The standing with the order.
     * @return int[]
     */
    public static function crossed( string $trigger, array $config, float $before, float $after ): array {
        $unit = self::unit( $trigger, $config );

        if ( $unit <= 0 ) {
            return [];
        }

        $before = PointsMath::snap( $before );
        $after  = PointsMath::snap( $after );
        $last   = self::repeats( $trigger, $config ) ? (int) floor( $after / $unit ) + 1 : 1;
        $steps  = [];

        // Candidates either side of the division's float error, kept only when their threshold is crossed.
        for ( $k = max( 1, (int) floor( $before / $unit ) ); $k <= $last; $k++ ) {
            $threshold = self::threshold( $trigger, $config, self::step( $trigger, $unit, $k ) );

            if ( $before < $threshold && $threshold <= $after ) {
                $steps[] = self::step( $trigger, $unit, $k );
            }
        }

        return $steps;
    }

    /** The standing a step needs: the count for an order count, k × spend_amount for a spend, 1 for a first order. */
    public static function threshold( string $trigger, array $config, int $step ): float {
        return CampaignTrigger::SPEND_MILESTONE === $trigger ? PointsMath::snap( $step * self::unit( $trigger, $config ) ) : (float) $step;
    }

    /** Whether the config has a step size, so it can pay. */
    public static function has_steps( string $trigger, array $config ): bool {
        return self::unit( $trigger, $config ) > 0;
    }

    /** The k-th step: an order count's step is its count, the others' is k. */
    private static function step( string $trigger, float $unit, int $k ): int {
        return CampaignTrigger::ORDER_COUNT === $trigger ? (int) round( $k * $unit ) : $k;
    }

    /** The distance between steps; 0 for a trigger or config that has none. */
    private static function unit( string $trigger, array $config ): float {
        switch ( $trigger ) {
            case CampaignTrigger::FIRST_ORDER:
                return 1.0;
            case CampaignTrigger::ORDER_COUNT:
                return (float) max( 0, (int) ( $config['order_count'] ?? 0 ) );
            case CampaignTrigger::SPEND_MILESTONE:
                return max( 0.0, (float) ( $config['spend_amount'] ?? 0 ) );
            default:
                return 0.0;
        }
    }

    private static function repeats( string $trigger, array $config ): bool {
        return CampaignTrigger::FIRST_ORDER !== $trigger && ! empty( $config['repeat'] );
    }
}
