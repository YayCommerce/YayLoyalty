<?php
namespace YayLoyalty\Engine\Earning;

use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * The points an order holds as pending until it is awarded. Order meta is the truth, and
 * customers.pending_points is its cached sum. Every method is idempotent, and the award
 * never depends on staging having happened.
 */
final class PendingPoints {

    /** The staged figure; its presence is the "already staged" key. */
    public const META_PENDING = '_yayloyalty_points_pending';

    /** The release flag, separate from the figure: set exactly once, at award or cancel. A failed payment clears the figure instead. */
    public const META_RELEASED_AT = '_yayloyalty_points_released_at';

    /** Projections written at award for the order screen and emails; never read to compute a balance. */
    public const META_EARNED   = '_yayloyalty_points_earned';
    public const META_CAMPAIGN = '_yayloyalty_campaign_id';

    /**
     * What the refunds made before each award left: ledger row id => `refunds`, their ids, and `kept`, order item id =>
     * the line total scored. A row that isn't in it counted none.
     */
    public const META_COUNTED_REFUNDS = '_yayloyalty_counted_refunds';

    private CustomerRepository $customers;

    public function __construct( CustomerRepository $customers ) {
        $this->customers = $customers;
    }

    /**
     * Stages the preview figure once: while META_PENDING exists, another call is a no-op.
     * Returns whether this call staged. A guest gets order meta only.
     */
    public function stage( int $order_id, ?int $user_id, int $points ): bool {
        $order = wc_get_order( $order_id );

        if ( $points < 1 || ! $order instanceof \WC_Order || '' !== (string) $order->get_meta( self::META_PENDING ) ) {
            return false;
        }

        $order->update_meta_data( self::META_PENDING, $points );
        self::save_meta( $order );

        if ( null !== $user_id ) {
            $this->customers->ensure_row( $user_id );
            $this->customers->apply_pending_delta( $user_id, $points );
        }

        return true;
    }

    /**
     * Releases the staged figure once. META_RELEASED_AT guards it, not the figure, so a later status
     * bounce cannot release twice. Returns the amount released, or 0. The award calls it inside
     * its transaction, so the cache and the ledger move together.
     */
    public function release( int $order_id ): int {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            return 0;
        }

        $pending = self::unreleased( $order );

        if ( $pending < 1 ) {
            return 0;
        }

        $order->update_meta_data( self::META_RELEASED_AT, Dates::now() );
        self::save_meta( $order );
        $this->take_off( $order, $pending );

        return $pending;
    }

    /**
     * Takes back the staged figure of an order whose payment failed, and forgets it, so stage() can run again if the
     * order comes back. A released order keeps its flag and its figure. Both writes stand or fall together: with the
     * figure gone, nothing else knows what the customer's total still holds.
     */
    public function unstage( int $order_id ): void {
        $order   = wc_get_order( $order_id );
        $pending = $order instanceof \WC_Order ? self::unreleased( $order ) : 0;

        if ( $pending < 1 ) {
            return;
        }

        Transaction::run(
            function () use ( $order, $pending ): void {
                $order->delete_meta_data( self::META_PENDING );
                self::save_meta( $order );
                $this->take_off( $order, $pending );
            }
        );
    }

    /** Lowers the pending total of the order's customer by a figure the order no longer holds. */
    private function take_off( \WC_Order $order, int $pending ): void {
        // The order's customer now, not at staging: a reassigned order releases from its new owner (floored at 0).
        $user_id = (int) $order->get_customer_id();

        // A pre-erase order's figure left with the erased record, which holds no pending points.
        if ( $user_id > 0 && ! ErasedAccount::predates_erase( $order ) ) {
            $this->customers->apply_pending_delta( $user_id, -$pending );
        }
    }

    /** The staged figure while the order has not been released, else 0. */
    public static function unreleased( \WC_Order $order ): int {
        return '' === (string) $order->get_meta( self::META_RELEASED_AT ) ? (int) $order->get_meta( self::META_PENDING ) : 0;
    }

    /**
     * Adds an awarded row to the order's projections: META_EARNED sums every
     * trigger's row, META_CAMPAIGN keeps the first row's campaign. Call once
     * per awarded row, never for a duplicate, or the sum double counts.
     *
     * @param array{refunds?: int[], kept?: array<int, float>} $counted_refunds $entry's META_COUNTED_REFUNDS value; [] when no refund came first.
     */
    public function mark_awarded( int $order_id, LedgerEntry $entry, array $counted_refunds = [] ): void {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $order->update_meta_data( self::META_EARNED, (int) $order->get_meta( self::META_EARNED ) + $entry->get_points() );

        if ( '' === (string) $order->get_meta( self::META_CAMPAIGN ) && null !== $entry->get_campaign_id() ) {
            $order->update_meta_data( self::META_CAMPAIGN, $entry->get_campaign_id() );
        }

        if ( [] !== $counted_refunds ) {
            $counted = $order->get_meta( self::META_COUNTED_REFUNDS );
            $counted = is_array( $counted ) ? $counted : [];

            $counted[ (int) $entry->get_id() ] = $counted_refunds;
            $order->update_meta_data( self::META_COUNTED_REFUNDS, $counted );
        }

        self::save_meta( $order );
    }

    /**
     * The refunds an earn row was scored without, so they are not taken from it again, and the line totals it was scored on.
     *
     * @return array{refunds: int[], kept: array<int, float>}|null Null when it counted none.
     */
    public static function counted_refunds( \WC_Order $order, int $entry_id ): ?array {
        $counted = $order->get_meta( self::META_COUNTED_REFUNDS );
        $row     = is_array( $counted ) ? ( $counted[ $entry_id ] ?? null ) : null;

        return is_array( $row ) && isset( $row['refunds'], $row['kept'] ) ? [
            'refunds' => array_map( 'intval', (array) $row['refunds'] ),
            'kept'    => array_map( 'floatval', (array) $row['kept'] ),
        ] : null;
    }

    /**
     * Meta only, never a full save: these run inside the award transaction
     * under the customer lock, where woocommerce_update_order must not fire.
     * HPOS turns save_meta_data() into save() once date_modified is in the
     * past; the filter is WooCommerce's own switch for that.
     */
    public static function save_meta( \WC_Order $order ): void {
        add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false' );

        try {
            $order->save_meta_data();
        } finally {
            remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false' );
        }
    }
}
