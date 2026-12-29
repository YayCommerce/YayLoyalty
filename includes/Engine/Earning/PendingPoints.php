<?php
namespace YayLoyalty\Engine\Earning;

use Automattic\WooCommerce\Caches\OrderCache;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStoreMeta;
use YayLoyalty\Database\QueryException;
use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Enums\OrderStatus;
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

    /** Whose total holds the staged figure, 0 for a guest's. Kept when the order moves to another customer, so it leaves the right one. */
    public const META_PENDING_USER = '_yayloyalty_points_pending_user';

    /** The release flag, separate from the figure: set exactly once, at award or cancel. A failed payment clears the figure instead. */
    public const META_RELEASED_AT = '_yayloyalty_points_released_at';

    /** Projections written at award for the order screen and emails; never read to compute a balance. */
    public const META_EARNED   = '_yayloyalty_points_earned';
    public const META_CAMPAIGN = '_yayloyalty_campaign_id';

    /**
     * What the refunds made before each award left: ledger row id => `refunds`, their ids, and `kept` and `kept_tax`,
     * order item id => the line total and tax scored. A row that isn't in it counted none.
     */
    public const META_COUNTED_REFUNDS = '_yayloyalty_counted_refunds';

    /**
     * What each award was worked out on: ledger row id => `counted`, the order items its campaign counted => their `product` and scored `amount`, and `with_tax`.
     * A row that isn't in it counted every line, without tax.
     */
    public const META_AWARD_BASIS = '_yayloyalty_award_basis';

    private CustomerRepository $customers;

    public function __construct( CustomerRepository $customers ) {
        $this->customers = $customers;
    }

    /**
     * Stages the preview figure once: while META_PENDING exists, another call is a no-op.
     * Nor does it stage an order another request finished meanwhile, which nothing would release again.
     * Returns whether this call staged. A guest gets order meta only.
     */
    public function stage( int $order_id, ?int $user_id, int $points ): bool {
        if ( $points < 1 ) {
            return false;
        }

        return 0 !== $this->change(
            $order_id,
            (int) $user_id,
            true,
            static function ( \WC_Order $order ) use ( $points ): int {
                if ( '' !== (string) $order->get_meta( self::META_PENDING ) || $order->has_status( OrderStatus::finished() ) ) {
                    return 0;
                }

                $order->update_meta_data( self::META_PENDING, $points );
                $order->update_meta_data( self::META_PENDING_USER, (int) $order->get_customer_id() );

                return $points;
            }
        );
    }

    /**
     * Changes an order's staged figure to $points, in one step. A figure of 0 stays on the order, so a deleted refund
     * can raise it again. Nothing for an order that staged none, was released or is finished.
     */
    public function restage( int $order_id, int $points ): void {
        $order = wc_get_order( $order_id );

        $this->change(
            $order_id,
            $order instanceof \WC_Order ? self::holder_of( $order ) : 0,
            false,
            static function ( \WC_Order $order ) use ( $points ): int {
                if ( '' === (string) $order->get_meta( self::META_PENDING ) || '' !== (string) $order->get_meta( self::META_RELEASED_AT ) || $order->has_status( OrderStatus::finished() ) ) {
                    return 0;
                }

                $delta = max( 0, $points ) - (int) $order->get_meta( self::META_PENDING );

                $order->update_meta_data( self::META_PENDING, max( 0, $points ) );

                return $delta;
            }
        );
    }

    /**
     * Releases the staged figure once. META_RELEASED_AT guards it, not the figure, so a later status
     * bounce cannot release twice. Returns the amount released, or 0.
     */
    public function release( int $order_id ): int {
        return $this->take_off( $order_id, static fn( \WC_Order $order ) => $order->update_meta_data( self::META_RELEASED_AT, Dates::now() ) );
    }

    /**
     * release() for an award, inside its transaction. A figure another customer holds waits for the commit: taking it
     * now would lock a second customer, and a lock that fails would undo the award.
     */
    public function release_on_award( int $order_id ): void {
        $order = wc_get_order( $order_id );

        if ( $order instanceof \WC_Order && self::is_held_by_another( $order ) ) {
            Transaction::after_commit( fn() => $this->release( $order_id ) );
            return;
        }

        $this->release( $order_id );
    }

    /**
     * Takes back the staged figure of an order whose payment failed, and forgets it, so stage() can run again if the
     * order comes back. A released order keeps its flag and its figure.
     */
    public function unstage( int $order_id ): void {
        $this->take_off(
            $order_id,
            static function ( \WC_Order $order ): void {
                $order->delete_meta_data( self::META_PENDING );
                $order->delete_meta_data( self::META_PENDING_USER );
            }
        );
    }

    /**
     * Takes the order's unreleased figure off the total that holds it, and returns it. $mark records on the order that it left.
     *
     * @param callable(\WC_Order): void $mark
     */
    private function take_off( int $order_id, callable $mark ): int {
        $order = wc_get_order( $order_id );

        return -$this->change(
            $order_id,
            $order instanceof \WC_Order ? self::holder_of( $order ) : 0,
            false,
            static function ( \WC_Order $order ) use ( $mark ): int {
                $pending = self::unreleased( $order );

                if ( $pending > 0 ) {
                    $mark( $order );
                }

                return -$pending;
            }
        );
    }

    /**
     * The one way a figure changes, so two requests on one order move the customer's total once. The customer's lock
     * must be the transaction's first query, and the order is read again after it: a read before it, or the order this
     * request already loaded, would miss what the other request wrote. The figure and the total stand or fall together.
     * An order whose figure belongs to someone else by then starts over under that one's lock.
     *
     * @param int                      $user_id    The customer to lock; 0 for a guest, who has no total.
     * @param bool                     $is_staging Creates the customer's row when there is none.
     * @param callable(\WC_Order): int $decide     Sets the order's meta and returns the signed change; 0 saves nothing.
     */
    private function change( int $order_id, int $user_id, bool $is_staging, callable $decide ): int {
        $owner_id = $user_id;
        $delta    = Transaction::run(
            function () use ( $order_id, $user_id, $is_staging, $decide, &$owner_id ): int {
                if ( $user_id > 0 ) {
                    $is_staging ? $this->customers->ensure_and_lock( $user_id ) : $this->customers->find_for_update( $user_id );
                }

                $order = self::read_from_database( $order_id );

                if ( null === $order ) {
                    return 0;
                }

                $owner_id = $is_staging ? (int) $order->get_customer_id() : self::holder_of( $order );

                if ( $owner_id !== $user_id ) {
                    return 0;
                }

                $delta = $decide( $order );

                if ( 0 === $delta ) {
                    return 0;
                }

                self::save_meta( $order );
                // Another request may have cached the order as it was before the commit.
                Transaction::after_commit( static fn() => self::forget( $order ) );

                // A pre-erase order's figure left with the erased record, which holds no pending points.
                if ( $user_id > 0 && ! ErasedAccount::predates_erase( $order, $user_id ) ) {
                    $this->customers->apply_pending_delta( $user_id, $delta );
                }

                return $delta;
            }
        );

        return $owner_id === $user_id ? $delta : $this->change( $order_id, $owner_id, $is_staging, $decide );
    }

    /** Whose total holds the staged figure: the order's customer when it doesn't say, as one staged before 1.1.2. */
    private static function holder_of( \WC_Order $order ): int {
        $holder = $order->get_meta( self::META_PENDING_USER );

        return is_numeric( $holder ) ? (int) $holder : (int) $order->get_customer_id();
    }

    /** Whether an unreleased figure is in the total of someone other than the order's customer. */
    public static function is_held_by_another( \WC_Order $order ): bool {
        return self::unreleased( $order ) > 0 && self::holder_of( $order ) !== (int) $order->get_customer_id();
    }

    /** The order as stored now, past WooCommerce's and WordPress's caches. */
    private static function read_from_database( int $order_id ): ?\WC_Order {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            return null;
        }

        self::forget( $order );

        $class = get_class( $order );
        $order = new $class( $order_id );
        $order->read_meta_data( true );

        return $order;
    }

    /** Drops the order from the object cache. Not clean_post_cache(): page-cache plugins purge on its hooks. */
    private static function forget( \WC_Order $order ): void {
        $order_id = $order->get_id();

        wp_cache_delete( $order_id, 'posts' );
        wp_cache_delete( $order_id, 'post_meta' );

        if ( $order->get_data_store()->has_callable( 'clear_cached_data' ) ) {
            $order->get_data_store()->clear_cached_data( [ $order_id ] );
        }

        // The call above leaves the meta cached when the order's own entry was already gone.
        if ( method_exists( OrdersTableDataStoreMeta::class, 'clear_cached_data' ) ) {
            wc_get_container()->get( OrdersTableDataStoreMeta::class )->clear_cached_data( [ $order_id ] );
        }

        wc_get_container()->get( OrderCache::class )->remove( $order_id );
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
     * @param array{refunds?: int[], kept?: array<int, float>, kept_tax?: array<int, float>} $counted_refunds $entry's META_COUNTED_REFUNDS value; [] when no refund came first.
     * @param array{counted?: array<int, array{product: int, amount: float}>, with_tax?: bool} $basis          $entry's META_AWARD_BASIS value, from BaseCalculator::basis(); [] when every line counts.
     */
    public function mark_awarded( int $order_id, LedgerEntry $entry, array $counted_refunds = [], array $basis = [] ): void {
        $order = self::read_from_database( $order_id );

        if ( null === $order ) {
            return;
        }

        $order->update_meta_data( self::META_EARNED, (int) $order->get_meta( self::META_EARNED ) + $entry->get_points() );

        if ( '' === (string) $order->get_meta( self::META_CAMPAIGN ) && null !== $entry->get_campaign_id() ) {
            $order->update_meta_data( self::META_CAMPAIGN, $entry->get_campaign_id() );
        }

        self::set_for_entry( $order, self::META_COUNTED_REFUNDS, (int) $entry->get_id(), $counted_refunds );
        self::set_for_entry( $order, self::META_AWARD_BASIS, (int) $entry->get_id(), $basis );
        self::save_meta( $order );

        // WooCommerce doesn't report a failed write. Without the record, a refund would take points for lines that earned none.
        $saved = [] === $basis ? null : self::read_from_database( $order_id );
        // Not left in the cache: the transaction may still roll back.
        self::forget( $order );

        if ( null !== $saved && null === self::award_basis( $saved, (int) $entry->get_id() ) ) {
            throw new QueryException( 'write', '', esc_html( self::META_AWARD_BASIS . ' of order ' . $order_id ) );
        }

        // Another request may have cached the order as it was before the commit.
        Transaction::after_commit( static fn() => self::forget( $order ) );

        if ( [] !== array_filter( array_keys( $basis['counted'] ?? [] ), static fn( int $item_id ): bool => $item_id < 0 ) ) {
            self::name_lines_once_saved( $order_id, (int) $entry->get_id() );
        }
    }

    /**
     * An order created as completed earns before WooCommerce saves its lines: gives the recorded lines their ids right after.
     * Until then, and if that save never comes, a refund finds them by product.
     */
    private static function name_lines_once_saved( int $order_id, int $entry_id ): void {
        $listener = static function ( $saved ) use ( &$listener, $order_id, $entry_id ): void {
            if ( ! $saved instanceof \WC_Order || $saved->get_id() !== $order_id ) {
                return;
            }

            $order = self::read_from_database( $order_id );
            $basis = null === $order ? null : self::award_basis( $order, $entry_id );

            if ( null === $basis ) {
                remove_action( 'woocommerce_after_order_object_save', $listener );
                return;
            }

            $products = array_map( static fn( \WC_Order_Item $item ): int => $item instanceof \WC_Order_Item_Product ? $item->get_product_id() : 0, $order->get_items() );
            $counted  = [];

            foreach ( $basis['counted'] as $item_id => $line ) {
                // Lines are saved in the order they were scored, so the first free one of the product is it.
                $found = $item_id < 0 ? array_search( $line['product'], array_diff_key( $products, $counted ), true ) : $item_id;

                // Another copy of the order was saved before the lines were: wait for theirs.
                if ( false === $found ) {
                    return;
                }

                $counted[ $found ] = $line;
            }

            remove_action( 'woocommerce_after_order_object_save', $listener );

            self::set_for_entry( $order, self::META_AWARD_BASIS, $entry_id, array_replace( $basis, [ 'counted' => $counted ] ) );
            self::save_meta( $order );
            self::forget( $order );
        };

        add_action( 'woocommerce_after_order_object_save', $listener );
    }

    /**
     * Stores the refunds an earn row came after on its order, for counted_refunds() to read. The order is read again first,
     * so another row's refunds stored meanwhile are kept.
     *
     * @param array{refunds: int[], kept: array<int, float>, kept_tax: array<int, float>} $counted_refunds ContextFactory::counted_refunds().
     */
    public static function record_counted_refunds( int $order_id, int $entry_id, array $counted_refunds ): void {
        $order = self::read_from_database( $order_id );

        if ( null === $order ) {
            return;
        }

        self::set_for_entry( $order, self::META_COUNTED_REFUNDS, $entry_id, $counted_refunds );
        self::save_meta( $order );
        // Another request may have cached the order as it was before the commit.
        Transaction::after_commit( static fn() => self::forget( $order ) );
    }

    /**
     * Sets one ledger row's value in an order meta keyed by row id.
     *
     * @param array<string, mixed> $value [] sets nothing.
     */
    private static function set_for_entry( \WC_Order $order, string $meta_key, int $entry_id, array $value ): void {
        if ( [] === $value ) {
            return;
        }

        $by_entry = $order->get_meta( $meta_key );
        $by_entry = is_array( $by_entry ) ? $by_entry : [];

        $by_entry[ $entry_id ] = $value;
        $order->update_meta_data( $meta_key, $by_entry );
    }

    /**
     * What an earn row was worked out on, so its refunds are shared the same way whatever its campaign says by then.
     *
     * @return array{counted: array<int, array{product: int, amount: float}>, with_tax: bool}|null Null when every line counts, without tax.
     */
    public static function award_basis( \WC_Order $order, int $entry_id ): ?array {
        $by_entry = $order->get_meta( self::META_AWARD_BASIS );
        $row      = is_array( $by_entry ) ? ( $by_entry[ $entry_id ] ?? null ) : null;

        return is_array( $row ) && isset( $row['counted'] ) ? [
            'counted'  => array_map(
                static fn( $line ): array => [
                    'product' => (int) ( $line['product'] ?? 0 ),
                    'amount'  => (float) ( $line['amount'] ?? 0 ),
                ],
                (array) $row['counted']
            ),
            'with_tax' => ! empty( $row['with_tax'] ),
        ] : null;
    }

    /**
     * The refunds an earn row was scored without, so they are not taken from it again, and the line totals and taxes it was scored on.
     *
     * @return array{refunds: int[], kept: array<int, float>, kept_tax: array<int, float>}|null Null when it counted none.
     */
    public static function counted_refunds( \WC_Order $order, int $entry_id ): ?array {
        $counted = $order->get_meta( self::META_COUNTED_REFUNDS );
        $row     = is_array( $counted ) ? ( $counted[ $entry_id ] ?? null ) : null;

        return is_array( $row ) && isset( $row['refunds'], $row['kept'] ) ? [
            'refunds'  => array_map( 'intval', (array) $row['refunds'] ),
            'kept'     => array_map( 'floatval', (array) $row['kept'] ),
            'kept_tax' => array_map( 'floatval', (array) ( $row['kept_tax'] ?? [] ) ),
        ] : null;
    }

    /**
     * Meta only, never a full save: these run inside the award transaction
     * under the customer lock, where woocommerce_update_order must not fire.
     * HPOS turns save_meta_data() into save() once date_modified is in the
     * past; the filter is WooCommerce's own switch for that.
     */
    public static function save_meta( \WC_Abstract_Order $order ): void {
        add_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false' );

        try {
            $order->save_meta_data();
        } finally {
            remove_filter( 'woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false' );
        }
    }
}
