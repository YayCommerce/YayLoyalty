<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Utils\PointsMath;

defined( 'ABSPATH' ) || exit;

/**
 * Milestone step maths. A first order has step 1; an order count's step is the count; a spend's k-th step is its
 * threshold k × spend_amount in thousandths, so a paid step keeps its amount when spend_amount is edited.
 * A step is crossed when before < threshold <= after.
 */
final class MilestoneSteps {

    private const SPEND_SCALE = 1000;

    /** The most steps of one campaign one order pays, so a tiny step on a big order stays quick; the rest are not paid. */
    public const MAX_PER_ORDER = 100;

    /**
     * The steps an order crossed, lowest first, at most MAX_PER_ORDER.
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
            $step      = self::step( $trigger, $unit, $k );
            $threshold = self::threshold( $trigger, $step );

            if ( $before < $threshold && $threshold <= $after ) {
                $steps[] = $step;
            }

            if ( self::MAX_PER_ORDER === count( $steps ) ) {
                break;
            }
        }

        return $steps;
    }

    /** The standing a step needs: the count for an order count, the amount for a spend, 1 for a first order. */
    public static function threshold( string $trigger, int $step ): float {
        return CampaignTrigger::SPEND_MILESTONE === $trigger ? PointsMath::snap( $step / self::SPEND_SCALE ) : (float) $step;
    }

    /** Whether the config has a step size, so it can pay. */
    public static function has_steps( string $trigger, array $config ): bool {
        return self::unit( $trigger, $config ) > 0;
    }

    /** The k-th step: an order count's is its count, a spend's its amount in thousandths, a first order's 1. */
    private static function step( string $trigger, float $unit, int $k ): int {
        switch ( $trigger ) {
            case CampaignTrigger::ORDER_COUNT:
                return (int) round( $k * $unit );
            case CampaignTrigger::SPEND_MILESTONE:
                return (int) round( PointsMath::snap( $k * $unit ) * self::SPEND_SCALE );
            default:
                return $k;
        }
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
