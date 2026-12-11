<?php
namespace YayLoyalty\Pro\Milestones;

use YayLoyalty\Engine\Storefront\LauncherCopy;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Models\Campaign;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/** A "Ways to earn" row per live milestone campaign that pays points, left out once a one-time step is behind the viewer. */
final class MilestoneEarnRow {

    public function register(): void {
        add_filter( 'yayloyalty_launcher_earn_rows', [ $this, 'add_rows' ], 10, 3 );
    }

    /**
     * @param array[] $rows      Each row as the yayloyalty_launcher_earn_rows filter documents it (LauncherEarnRules::member_rows()).
     * @param array   $earn      LauncherEarnRules::advertise()'s `earn`.
     * @param int     $viewer_id The viewer the rows are for; 0 for a guest.
     * @return array[]
     */
    public function add_rows( array $rows, array $earn, int $viewer_id ): array {
        $campaigns = new CampaignRepository();
        $now       = Dates::now();
        $standing  = null;

        foreach ( MilestoneHandler::TRIGGERS as $trigger ) {
            $live = $campaigns->live_for_trigger( $trigger, $now );

            if ( CampaignTrigger::FIRST_ORDER === $trigger && [] !== $live && MilestoneStanding::has_order( $viewer_id ) ) {
                continue;
            }

            foreach ( $live as $campaign ) {
                $config = $campaign->get_config();

                if ( $campaign->flat_points() <= 0 || ! MilestoneSteps::has_steps( $trigger, $config ) ) {
                    continue;
                }

                // A one-time step the viewer already reached never pays again (no back-pay). Read the standing once, only for those.
                if ( CampaignTrigger::FIRST_ORDER !== $trigger && empty( $config['repeat'] ) && $viewer_id > 0 ) {
                    $standing = $standing ?? MilestoneStanding::for_user( $viewer_id, null );

                    if ( [] !== MilestoneSteps::crossed( $trigger, $config, 0.0, MilestoneStanding::of( $trigger, $standing ) ) ) {
                        continue;
                    }
                }

                $rows[] = self::row( $trigger, $campaign );
            }
        }

        return $rows;
    }

    private static function row( string $trigger, Campaign $campaign ): array {
        $config      = $campaign->get_config();
        $repeat      = ! empty( $config['repeat'] );
        $count       = (int) ( $config['order_count'] ?? 0 );
        $spend       = LauncherCopy::money( LauncherCopy::from_base( (float) ( $config['spend_amount'] ?? 0 ) ) );
        $description = '';

        switch ( $trigger ) {
            case CampaignTrigger::ORDER_COUNT:
                /* translators: %d: number of orders */
                $label = sprintf( _n( 'Place %d order', 'Place %d orders', $count, 'yayloyalty' ), $count );
                /* translators: %d: number of orders */
                $description = $repeat ? sprintf( _n( 'Every %d order.', 'Every %d orders.', $count, 'yayloyalty' ), $count ) : '';
                break;
            case CampaignTrigger::SPEND_MILESTONE:
                /* translators: %s: amount, as "$500" */
                $label = sprintf( __( 'Spend %s', 'yayloyalty' ), $spend );
                /* translators: %s: amount, as "$500" */
                $description = $repeat ? sprintf( __( 'Every %s spent.', 'yayloyalty' ), $spend ) : '';
                break;
            default:
                $label = __( 'First order', 'yayloyalty' );
        }

        return [
            'trigger'     => $trigger,
            'label'       => $label,
            'value'       => LauncherCopy::points_gain( $campaign->flat_points() ),
            'description' => $description,
            'url'         => '',
        ];
    }
}
