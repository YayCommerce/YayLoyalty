<?php
namespace YayLoyalty\Engine\Points\Triggers;

use YayLoyalty\Engine\Points\BaseCalculator;
use YayLoyalty\Engine\Points\Breakdown;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Utils\PointsMath;

defined( 'ABSPATH' ) || exit;

/**
 * Points for an order. Config gates are eligibility, not calculation: a
 * failed minimum falls through to the next campaign rather than earning
 * zero.
 */
final class PurchaseHandler implements TriggerHandler {

    /** @var BaseCalculator */
    private $base_calculator;

    public function __construct( BaseCalculator $base_calculator ) {
        $this->base_calculator = $base_calculator;
    }

    public function trigger(): string {
        return CampaignTrigger::PURCHASE;
    }

    public function is_eligible( Campaign $campaign, Context $ctx ): bool {
        return self::meets_min_subtotal( $campaign->get_config(), $ctx );
    }

    /**
     * Whether the order's subtotal, in base currency, reaches this config's min_subtotal.
     *
     * @param array<string, mixed> $config
     */
    public static function meets_min_subtotal( array $config, Context $ctx ): bool {
        $min = self::min_subtotal( $config );

        // Snapped, so float error at an exact converted boundary ($10.00 at 0.00004 is 249999.99999999997 ₫)
        // never fails the minimum.
        return $min <= 0 || PointsMath::snap( $ctx->get_order_subtotal() * $ctx->get_to_base_factor() ) >= $min;
    }

    public function compute_points( Campaign $campaign, Context $ctx ): Breakdown {
        $config   = $campaign->get_config();
        $base     = $this->base_calculator->compute( $campaign, $ctx );
        $rounding = self::rounding( $config );
        $rate     = self::rate_of( $config );

        $raw    = $base * $rate;
        $points = PointsMath::round_points( $raw, $rounding );

        /**
         * Points an order earns from a campaign, after rounding and before caps.
         *
         * @param int      $points
         * @param Campaign $campaign
         * @param Context  $ctx
         * @param float    $base
         * @param float    $rate
         */
        $points = (int) apply_filters( 'yayloyalty_points_for_order', $points, $campaign, $ctx, $base, $rate );

        return new Breakdown( $points, $base, $rate, $raw, $rounding );
    }

    /** Points per currency unit. */
    public function advertised_points( Campaign $campaign ): float {
        return self::rate_of( $campaign->get_config() );
    }

    public function reference_type(): string {
        return ReferenceType::ORDER;
    }

    public function reference_id( Context $ctx ): ?int {
        return $ctx->get_order_id();
    }

    public function source(): string {
        return LedgerSource::ORDER;
    }

    /**
     * How this config rounds an order's raw points: PointsMath::ROUND_DOWN, ROUND_NEAREST or ROUND_UP.
     *
     * @param array<string, mixed> $config
     */
    public static function rounding( array $config ): string {
        return (string) ( $config['rounding'] ?? PointsMath::ROUND_DOWN );
    }

    /**
     * The order subtotal (base currency) below which this config does not pay; 0 for none.
     *
     * @param array<string, mixed> $config
     */
    public static function min_subtotal( array $config ): float {
        return max( 0.0, (float) ( $config['min_subtotal'] ?? 0 ) );
    }

    /**
     * Points per currency unit a purchase config pays.
     *
     * @param array<string, mixed> $config
     */
    private static function rate_of( array $config ): float {
        return (float) ( $config['points_per_unit'] ?? 0 );
    }
}
