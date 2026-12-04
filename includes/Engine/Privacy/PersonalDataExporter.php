<?php
namespace YayLoyalty\Engine\Privacy;

use YayLoyalty\Engine\Storefront\ShopperActivityRow;
use YayLoyalty\Enums\ActivityEvent;
use YayLoyalty\Repositories\CustomerMetaRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Repositories\RedemptionRepository;
use YayLoyalty\Repositories\RewardRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/** Tools › Export Personal Data: the loyalty summary, then one page each of points history, redeemed rewards and activity. */
final class PersonalDataExporter {

    private const ID = 'yayloyalty';

    private const PER_PAGE = 100;

    /**
     * @param array<string, array<string, mixed>> $exporters
     * @return array<string, array<string, mixed>>
     */
    public static function add( $exporters ): array {
        $exporters             = (array) $exporters;
        $exporters[ self::ID ] = [
            'exporter_friendly_name' => __( 'Loyalty points', 'yayloyalty' ),
            'callback'               => [ self::class, 'export' ],
        ];

        return $exporters;
    }

    /**
     * @param string $email_address
     * @param int    $page
     * @return array{data: array<int, array<string, mixed>>, done: bool}
     */
    public static function export( $email_address, $page = 1 ): array {
        $page = max( 1, (int) $page );
        $data = [];
        $done = true;

        foreach ( PersonalDataEraser::user_ids_for( (string) $email_address ) as $user_id ) {
            if ( 1 === $page ) {
                $data = array_merge( $data, self::summary( $user_id ) );
            }

            $history     = ( new LedgerRepository() )->paginate_for_user( $user_id, self::page_args( $page ) );
            $redemptions = ( new RedemptionRepository() )->paginate_for_user( $user_id, self::page_args( $page ) );
            $activity    = ( new CustomerMetaRepository() )->paginate_activity( $user_id, self::page_args( $page ) + [ 'event_types' => ActivityEvent::ALL ] );

            $data = array_merge( $data, self::history( $history['items'] ), self::redemptions( $redemptions['items'] ), self::activity( $activity['items'] ) );

            foreach ( [ $history, $redemptions, $activity ] as $result ) {
                $done = $done && $page * self::PER_PAGE >= $result['total'];
            }
        }

        return [
            'data' => $data,
            'done' => $done,
        ];
    }

    /** @return array{page: int, per_page: int, orderby: string, order: string} */
    private static function page_args( int $page ): array {
        return [
            'page'     => $page,
            'per_page' => self::PER_PAGE,
            'orderby'  => 'id',
            'order'    => 'asc',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function summary( int $user_id ): array {
        $customer = ( new CustomerRepository() )->find_by_user_id( $user_id );

        if ( null === $customer ) {
            return [];
        }

        $fields = [
            __( 'Points balance', 'yayloyalty' )           => (string) $customer->get_balance(),
            __( 'Pending points', 'yayloyalty' )           => (string) $customer->get_pending_points(),
            __( 'Lifetime points earned', 'yayloyalty' )   => (string) $customer->get_lifetime_earned(),
            __( 'Lifetime points redeemed', 'yayloyalty' ) => (string) $customer->get_lifetime_redeemed(),
            __( 'Joined', 'yayloyalty' )                   => Dates::to_site_date( $customer->get_joined_at() ),
            __( 'Last activity', 'yayloyalty' )            => null === $customer->get_last_activity_at() ? '' : Dates::to_site_date( $customer->get_last_activity_at() ),
        ];

        /**
         * Fields added to the loyalty summary of a personal data export.
         *
         * @param array<string, string> $fields Label => value.
         * @param int                   $user_id
         */
        $fields = (array) apply_filters( 'yayloyalty_privacy_export_fields', $fields, $user_id );

        return [ self::item( 'yayloyalty-points', __( 'Loyalty points', 'yayloyalty' ), 'yayloyalty-points-' . $user_id, $fields ) ];
    }

    /**
     * @param \YayLoyalty\Models\LedgerEntry[] $entries
     * @return array<int, array<string, mixed>>
     */
    private static function history( array $entries ): array {
        $items = [];

        foreach ( ShopperActivityRow::history_rows( $entries ) as $index => $row ) {
            $items[] = self::item(
                'yayloyalty-history',
                __( 'Points history', 'yayloyalty' ),
                'yayloyalty-ledger-' . (int) $entries[ $index ]->get_id(),
                [
                    __( 'Date', 'yayloyalty' )    => Dates::to_site_date( $row['created_at'] ),
                    __( 'Event', 'yayloyalty' )   => $row['label'],
                    __( 'Order', 'yayloyalty' )   => $row['order'],
                    __( 'Points', 'yayloyalty' )  => (string) $row['points'],
                    __( 'Balance', 'yayloyalty' ) => (string) $row['balance'],
                ]
            );
        }

        return $items;
    }

    /**
     * @param \YayLoyalty\Models\Redemption[] $redemptions
     * @return array<int, array<string, mixed>>
     */
    private static function redemptions( array $redemptions ): array {
        $rewards = new RewardRepository();
        $names   = [];
        $items   = [];

        foreach ( $redemptions as $redemption ) {
            $reward_id = $redemption->get_reward_id();

            if ( ! array_key_exists( $reward_id, $names ) ) {
                $reward              = $rewards->find_reward( $reward_id );
                $names[ $reward_id ] = null === $reward ? '' : $reward->get_name();
            }

            $items[] = self::item(
                'yayloyalty-redemptions',
                __( 'Rewards redeemed', 'yayloyalty' ),
                'yayloyalty-redemption-' . (int) $redemption->get_id(),
                [
                    __( 'Date', 'yayloyalty' )        => Dates::to_site_date( $redemption->get_created_at() ),
                    __( 'Reward', 'yayloyalty' )      => $names[ $reward_id ],
                    __( 'Coupon code', 'yayloyalty' ) => (string) $redemption->get_coupon_code(),
                    __( 'Points', 'yayloyalty' )      => (string) $redemption->get_points(),
                    __( 'Value', 'yayloyalty' )       => trim( $redemption->get_value() . ' ' . $redemption->get_currency() ),
                ]
            );
        }

        return $items;
    }

    /**
     * Staff-only rows quote internal notes, so they stay out.
     *
     * @param \YayLoyalty\Models\CustomerMeta[] $rows
     * @return array<int, array<string, mixed>>
     */
    private static function activity( array $rows ): array {
        $items = [];

        foreach ( $rows as $row ) {
            $event = $row->to_array();

            if ( $event['staff_only'] ) {
                continue;
            }

            $items[] = self::item(
                'yayloyalty-activity',
                __( 'Loyalty activity', 'yayloyalty' ),
                'yayloyalty-activity-' . (int) $event['id'],
                [
                    __( 'Date', 'yayloyalty' )    => Dates::to_site_date( (string) $event['occurred_at'] ),
                    __( 'Event', 'yayloyalty' )   => (string) $event['event_type'],
                    __( 'Details', 'yayloyalty' ) => (string) wp_json_encode( $event['data'] ),
                ]
            );
        }

        return $items;
    }

    /**
     * @param array<string, string> $fields Label => value.
     * @return array<string, mixed>
     */
    private static function item( string $group_id, string $group_label, string $item_id, array $fields ): array {
        $data = [];

        foreach ( $fields as $name => $value ) {
            $data[] = [
                'name'  => (string) $name,
                'value' => (string) $value,
            ];
        }

        return [
            'group_id'    => $group_id,
            'group_label' => $group_label,
            'item_id'     => $item_id,
            'data'        => $data,
        ];
    }
}
