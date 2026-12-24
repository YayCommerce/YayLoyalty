<?php
namespace YayLoyalty\Engine\Earning;

use YayLoyalty\Engine\Earning\Listeners\ListenerGuard;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * A guest order that joins an account, by a claim or by WooCommerce linking it. The change of customer moves no
 * status, so OrderListener never sees it: settle() awards or stages the order as if it had been the customer's all along.
 */
final class GuestOrders {

    /** Order meta: the order joined an account past the merchant's limit, so it never earns, even if it completes later. */
    public const META_TOO_OLD = '_yayloyalty_guest_order_too_old';

    /** Statuses that never earn: a claim would only move someone else's history into the account. */
    public const UNCLAIMABLE = [ 'cancelled', 'refunded', 'failed', 'trash', 'checkout-draft' ];

    /** Statuses OrderListener stages on; it stages a guest order nothing, so settle() stages it. */
    private const STAGEABLE = [ 'pending', 'on-hold' ];

    private OrderListener $orders;

    /** For the duplicate guard. */
    private LedgerRepository $ledger;

    public function __construct( OrderListener $orders, LedgerRepository $ledger ) {
        $this->orders = $orders;
        $this->ledger = $ledger;
    }

    /** Whether the order was created more store-calendar days ago than `guest_order_days` allows; never without a limit. */
    public static function is_too_old( \WC_Order $order ): bool {
        $created = $order->get_date_created();

        return null !== $created && self::is_past_limit( gmdate( Dates::MYSQL_FORMAT, $created->getTimestamp() ) );
    }

    /** is_too_old() for a UTC MySQL DATETIME. The day exactly `guest_order_days` ago still counts. */
    public static function is_past_limit( string $created_utc ): bool {
        $days = SettingsHelper::get_settings()['guest_order_days'];

        return null !== $days && Dates::site_day_start( $created_utc ) < Dates::site_day_start( Dates::now() )->modify( '-' . $days . ' days' );
    }

    /** Whether the order joined its account past the limit. */
    public static function never_earns( \WC_Order $order ): bool {
        return '' !== (string) $order->get_meta( self::META_TOO_OLD );
    }

    /**
     * Awards a completed order and stages an open one, once its customer is saved. Past the limit it marks the order
     * instead. Does nothing for an order that already earned, so every path to an account may call it.
     */
    public function settle( \WC_Order $order ): void {
        $order_id = (int) $order->get_id();
        $user_id  = (int) $order->get_customer_id();

        if ( $user_id < 1 || [] !== $this->ledger->earn_rows_for_order( $order_id ) ) {
            return;
        }

        // Marked whatever its status: a cancelled order can be restored and completed.
        if ( self::is_too_old( $order ) ) {
            $order->update_meta_data( self::META_TOO_OLD, Dates::now() );
            PendingPoints::save_meta( $order );
            $order->add_order_note( __( 'Added to the account too late to earn points (Settings → General → Guest orders).', 'yayloyalty' ) );
            // Staff may move the status in the save that adds the customer, which stages the order before this mark.
            ListenerGuard::for_order( 'GuestOrders', 'release', $order_id, fn() => ( new PendingPoints( new CustomerRepository() ) )->release( $order_id ) );

            return;
        }

        // Not remembered: a claimed order counts as the customer's history, and a dead one is none.
        if ( in_array( $order->get_status(), self::UNCLAIMABLE, true ) ) {
            return;
        }

        AccountClaimOrder::remember( $user_id, $order_id );

        if ( in_array( $order->get_status(), self::STAGEABLE, true ) ) {
            ListenerGuard::for_order( 'GuestOrders', 'stage', $order_id, fn() => $this->orders->on_stageable( $order ) );
        }

        if ( OrderStatus::AWARD !== $order->get_status() ) {
            return;
        }

        ListenerGuard::for_order(
            'GuestOrders',
            'award',
            $order_id,
            fn() => $this->orders->on_awardable( $order )
        );

        /**
         * Fires once a completed guest order that joined an account is awarded, in place of yayloyalty_order_awarded,
         * which never fires for it. Internal seam, not a public API.
         *
         * @param \WC_Order $order
         */
        do_action( 'yayloyalty_order_claimed', $order );
    }
}
