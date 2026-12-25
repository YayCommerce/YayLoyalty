<?php
namespace YayLoyalty\Engine\Earning;

use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\LedgerService;

defined( 'ABSPATH' ) || exit;

/**
 * Takes earned points back: in full when an order is cancelled or a paid review is removed,
 * in proportion per refund, and restored when a refund is deleted. Works per earn row, so each
 * is reversed by what its own award counted. An order is not re-awarded after a reversal: the earn key is spent.
 */
final class Reversal {
    /** On a refund: order item id => [ total, tax ] of the line when the refund was made. */
    private const META_LINE_WORTH = '_yayloyalty_line_worth';

    private LedgerService $writer;

    private LedgerRepository $ledger;

    public function __construct( LedgerService $writer, LedgerRepository $ledger ) {
        $this->writer = $writer;
        $this->ledger = $ledger;
    }

    /** Composition root and a listed LedgerService construction site. */
    public static function build(): self {
        $ledger = new LedgerRepository();

        return new self( new LedgerService( $ledger, new CustomerRepository(), new CampaignRepository() ), $ledger );
    }

    /**
     * Claws back everything the order earned that is not yet clawed back (cancel, trash, admin refund).
     *
     * @return Outcome[] One per earn row.
     */
    public function full_order( \WC_Order $order ): array {
        $order_id = (int) $order->get_id();

        return array_map(
            fn( LedgerEntry $earn ): Outcome => $this->writer->refund_earn( $earn, $earn->get_points(), ReferenceType::ORDER, $order_id ),
            $this->ledger->earn_rows_for_order( $order_id )
        );
    }

    /**
     * Claws back each earn row's share of what the order's refunds took so far, keyed on this refund.
     *
     * A refund with no line items (amount only) removes no base and claws back
     * nothing, unless it leaves nothing to refund: a fully refunded order owes
     * every point back. A refund made before the award already lowered the row
     * (PendingPoints::counted_refunds()), so it takes nothing more from it.
     *
     * @return Outcome[] One per earn row; with Pro, none for a milestone row until the order is fully refunded.
     */
    public function refund( \WC_Order $order, int $refund_id ): array {
        list( $refunds, , $is_fully_refunded ) = self::refund_state( $order );

        self::record_line_worth( $order, $refunds, $refund_id );

        $outcomes = [];
        // Also with shipping kept: a line put in after the award is in no row's base, yet its refund can be the last product back.
        $owes_all = $is_fully_refunded || self::left_nothing_to_earn( $order );

        foreach ( $this->ledger->earn_rows_for_order( (int) $order->get_id() ) as $earn ) {
            // A milestone step is taken back whole by Pro's reconcile, not pro rata; without Pro, pro rata like any other row.
            if ( LedgerSource::MILESTONE === $earn->get_source() && ! $is_fully_refunded && self::milestones_reconciled() ) {
                continue;
            }

            list( $original, $refunded ) = self::bases( $order, $refunds, $earn );

            $owed       = ClawbackMath::owed( $earn->get_points(), $refunded, $original, $owes_all );
            $outcomes[] = $this->writer->refund_earn( $earn, $owed, ReferenceType::REFUND, $refund_id );
        }

        return $outcomes;
    }

    /** Whether something else takes milestone steps back after a partial refund: Pro, not Lite. */
    private static function milestones_reconciled(): bool {
        /**
         * Filters whether a partial refund leaves milestone rows alone. Internal seam, not a public API.
         *
         * @param bool $reconciled Default false; Pro answers true.
         */
        return (bool) apply_filters( 'yayloyalty_milestones_reconciled', false );
    }

    /**
     * The `refunded` status. Reverses in full, keyed on the order, only when no refund object exists:
     * then the order was marked refunded outside WooCommerce's refunds. Otherwise the refunds drive it.
     *
     * @return Outcome[] One per earn row; none when refund objects exist.
     */
    public function refunded_status( \WC_Order $order ): array {
        return [] === self::refunds( (int) $order->get_id(), 1 ) ? $this->full_order( $order ) : [];
    }

    /**
     * Restores what a deleted refund clawed back.
     *
     * @return Outcome[] One per clawback row the refund wrote.
     */
    public function refund_deleted( int $refund_id ): array {
        return array_map(
            fn( LedgerEntry $refund_row ): Outcome => $this->writer->restore_refund( $refund_row, $refund_id ),
            $this->ledger->refund_rows_for_refund( $refund_id )
        );
    }

    /** Claws back what is left of one earn row, keyed on the given reference. */
    public function whole( LedgerEntry $earn, string $reference_type, int $reference_id ): Outcome {
        return $this->writer->refund_earn( $earn, $earn->get_points(), $reference_type, $reference_id );
    }

    /** Claws back a review's whole earn; null when the review never earned. */
    public function full_review( int $comment_id ): ?Outcome {
        $earn = $this->ledger->find_earn_for_reference( ReferenceType::COMMENT, $comment_id );

        return null === $earn ? null : $this->writer->refund_earn( $earn, $earn->get_points(), ReferenceType::COMMENT, $comment_id );
    }

    /** Gives back what full_review() took, when the review is approved again; null when the review never earned. */
    public function restore_review( int $comment_id ): ?Outcome {
        $earn = $this->ledger->find_earn_for_reference( ReferenceType::COMMENT, $comment_id );

        return null === $earn ? null : $this->writer->earn_again( $earn, IdempotencyKey::next_review_qualifier( IdempotencyKey::qualifier_of( (string) $earn->get_idempotency_key() ) ) );
    }

    /**
     * The order's refunds as stored now. Not WC_Order::get_refunds() or its
     * refund totals: those are cached, and after a refund is deleted the
     * cache can still count it, which would read as fully refunded.
     * Shared with Engine\Redemption\Reversal.
     *
     * @param int $limit -1 for all; 1 when only whether any exists matters.
     * @return \WC_Order_Refund[]
     */
    public static function refunds( int $order_id, int $limit = -1 ): array {
        return (array) wc_get_orders(
            [
                'type'   => 'shop_order_refund',
                'parent' => $order_id,
                'limit'  => $limit,
            ]
        );
    }

    /**
     * The order's refunds, what they add up to, and whether they leave nothing to refund.
     * Shared with Engine\Redemption\Reversal, which prorates by the amount.
     *
     * @return array{0: \WC_Order_Refund[], 1: float, 2: bool} [ refunds, refunded total, is fully refunded ]
     */
    public static function refund_state( \WC_Order $order ): array {
        $refunds        = self::refunds( (int) $order->get_id() );
        $refunded_total = array_sum( array_map( static fn( \WC_Order_Refund $refund ): float => (float) $refund->get_amount(), $refunds ) );
        $decimals       = wc_get_price_decimals();
        // Rounded like WooCommerce's own remaining amount: 0.35 + 0.10 is not >= 0.45 in floats.
        $is_fully_refunded = round( $refunded_total, $decimals ) >= round( (float) $order->get_total(), $decimals );

        return [ $refunds, (float) $refunded_total, $is_fully_refunded ];
    }

    /** Whether refunds took the whole order back. A free order isn't one, even with a $0 refund that restocks an item. */
    public static function is_all_refunded( \WC_Order $order ): bool {
        list( , $refunded_total, $is_fully_refunded ) = self::refund_state( $order );

        return $refunded_total > 0 && $is_fully_refunded;
    }

    /** Whether refunds left nothing that earns: the whole order back, or every product with only shipping or fees kept. */
    public static function left_nothing_to_earn( \WC_Order $order ): bool {
        if ( self::is_all_refunded( $order ) ) {
            return true;
        }

        $value = static function ( array $refunds ) use ( $order ): float {
            // Line by line: a trade-in, a line below 0, doesn't cancel a product still kept.
            $values = array_map( static fn( array $line ): float => max( 0.0, $line['total'] + $line['tax'] ), KeptLines::after( $order, $refunds ) );

            return round( array_sum( $values ), self::decimals( $order ) );
        };

        // Free products had nothing for a refund to take.
        return $value( [] ) > 0 && $value( self::refunds( (int) $order->get_id() ) ) <= 0;
    }

    /** The decimals the order's amounts are entered with. The store's setting says nothing about another currency. */
    private static function decimals( \WC_Order $order ): int {
        return get_option( 'woocommerce_currency' ) === $order->get_currency() ? wc_get_price_decimals() : 2;
    }

    /** Stores on a refund what the lines it names were worth: staff and ERPs reprice lines later, which must not change its share. */
    private static function record_line_worth( \WC_Order $order, array $refunds, int $refund_id ): void {
        foreach ( $refunds as $refund ) {
            if ( (int) $refund->get_id() !== $refund_id || $refund->meta_exists( self::META_LINE_WORTH ) ) {
                continue;
            }

            $worth = [];

            foreach ( $refund->get_items() as $line ) {
                $item = $order->get_item( (int) $line->get_meta( '_refunded_item_id' ) );

                if ( $item instanceof \WC_Order_Item_Product ) {
                    $worth[ $item->get_id() ] = [ (float) $item->get_total(), (float) $item->get_total_tax() ];
                }
            }

            $refund->update_meta_data( self::META_LINE_WORTH, $worth );
            PendingPoints::save_meta( $refund );
        }
    }

    /**
     * Amount refunded per original line, across every refund. Refund lines
     * point at the original through `_refunded_item_id` and carry negative totals;
     * a refunded trade-in, a line below 0, carries a positive one and lowers what was refunded.
     *
     * @param \WC_Order_Refund[] $refunds
     * @param bool               $with_tax Whether the amount includes the line's refunded tax.
     * @return array<int, array{product: int, amount: float, parts: array<int, array{0: float, 1: float|null}>}> item id => its product, refunded amount, and each refund's amount with what the line was worth then, null when not recorded
     */
    private static function refunded_by_line( array $refunds, bool $with_tax ): array {
        $refunded = [];

        foreach ( $refunds as $refund ) {
            $worth = $refund->get_meta( self::META_LINE_WORTH );
            $worth = is_array( $worth ) ? $worth : [];

            foreach ( $refund->get_items() as $line ) {
                $item_id = (int) $line->get_meta( '_refunded_item_id' );
                $then    = isset( $worth[ $item_id ] ) ? $worth[ $item_id ][0] + ( $with_tax ? $worth[ $item_id ][1] : 0.0 ) : null;
                $amount  = - (float) $line->get_total() - ( $with_tax ? (float) $line->get_total_tax() : 0.0 );

                $refunded[ $item_id ] = [
                    // The stored id: the item answers 0 once its product is deleted. The original line may be gone too.
                    'product' => (int) wc_get_order_item_meta( $item_id, '_product_id' ) ?: (int) wc_get_order_item_meta( $line->get_id(), '_product_id' ), // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- both are read once.
                    'amount'  => ( $refunded[ $item_id ]['amount'] ?? 0.0 ) + $amount,
                    'parts'   => array_merge( $refunded[ $item_id ]['parts'] ?? [], [ [ $amount, $then ] ] ),
                ];
            }
        }

        return $refunded;
    }

    /**
     * The base an earn row was scored on and how much of it the order's refunds removed, cumulatively. The base is
     * what the award recorded (PendingPoints::award_basis()), whatever the order's lines are by now; without a record it is
     * every line. A refund of a line it didn't count takes nothing, unless a counted line of the same product
     * is gone from the order: an ERP sync removes lines and adds them again. A row scored after some refunds loses only
     * what the shopper no longer keeps of it, so one of those refunds deleted and entered again takes nothing.
     *
     * @param \WC_Order_Refund[] $refunds Every refund of the order.
     * @return float[] [ original, refunded ]
     */
    private static function bases( \WC_Order $order, array $refunds, LedgerEntry $earn ): array {
        $basis      = PendingPoints::award_basis( $order, (int) $earn->get_id() );
        $with_tax   = null !== $basis && $basis['with_tax'];
        $counted    = PendingPoints::counted_refunds( $order, (int) $earn->get_id() );
        $is_counted = static fn( \WC_Order_Refund $refund ): bool => null !== $counted && in_array( (int) $refund->get_id(), $counted['refunds'], true );

        // A refund the award came after, deleted since, gave its amount back to the lines.
        $is_given_back = [] !== array_diff( $counted['refunds'] ?? [], array_map( static fn( \WC_Order_Refund $refund ): int => (int) $refund->get_id(), $refunds ) );

        $now = array_map(
            static fn( array $line ): float => $line['total'] + ( $with_tax ? $line['tax'] : 0.0 ),
            KeptLines::after( $order, array_filter( $refunds, $is_counted ) )
        );

        $scored = null !== $basis ? array_map( static fn( array $line ): float => $line['amount'], $basis['counted'] ) : array_replace( $now, array_intersect_key( $counted['kept'] ?? [], $now ) );
        $gone   = []; // Product id => what its counted lines that left the order were scored on.

        foreach ( array_diff_key( $scored, $now ) as $item_id => $amount ) {
            $product_id          = $basis['counted'][ $item_id ]['product'];
            $gone[ $product_id ] = ( $gone[ $product_id ] ?? 0.0 ) + $amount;
        }

        // A line may be kept to fractions of a cent and its refund is entered in cents: less than a cent left is rounding.
        $cent      = pow( 10, -self::decimals( $order ) );
        $settle    = static fn( float $amount, float $worth ): float => round( abs( $worth - $amount ), 6 ) < $cent ? $worth : $amount;
        $refunded  = 0.0;
        $from_gone = [];

        foreach ( self::refunded_by_line( array_filter( $refunds, static fn( \WC_Order_Refund $refund ): bool => ! $is_counted( $refund ) ), $with_tax ) as $item_id => $line ) {
            if ( isset( $scored[ $item_id ], $now[ $item_id ] ) ) {
                $item        = $order->get_item( $item_id );
                $today       = (float) $item->get_total() + ( $with_tax ? (float) $item->get_total_tax() : 0.0 );
                $is_repriced = abs( $scored[ $item_id ] - $now[ $item_id ] ) > 0.000001;
                $share       = 0.0;

                foreach ( $line['parts'] as list( $amount, $then ) ) {
                    $change      = null === $then ? 0.0 : $then - $today;
                    $worth       = $now[ $item_id ] + $change;
                    $is_repriced = $is_repriced || abs( $change ) > 0.000001;
                    $share      += abs( $worth ) > 0 ? $amount / $worth : 0.0;
                }

                // A line repriced since the award: each refund's share of what it was worth then, taken of what it was scored on.
                $refunded += $is_repriced && null !== $basis && ! $is_given_back
                    ? $settle( $scored[ $item_id ] * min( 1.0, $share ), $scored[ $item_id ] )
                    : $settle( $line['amount'], $now[ $item_id ] );
            } else {
                $product_id               = $basis['counted'][ $item_id ]['product'] ?? $line['product'];
                $from_gone[ $product_id ] = $from_gone[ $product_id ] ?? 0.0;

                foreach ( $line['parts'] as list( $amount, $then ) ) {
                    // A counted line that left the order: its share, as above.
                    $from_gone[ $product_id ] += isset( $scored[ $item_id ] ) && null === $counted && abs( (float) $then ) > 0 ? $scored[ $item_id ] * $amount / $then : $amount;
                }
            }
        }

        foreach ( array_intersect_key( $from_gone, $gone ) as $product_id => $amount ) {
            $amount    = $settle( $amount, $gone[ $product_id ] );
            $refunded += $gone[ $product_id ] < 0 ? max( $amount, $gone[ $product_id ] ) : min( $amount, $gone[ $product_id ] );
        }

        foreach ( $is_given_back ? array_intersect_key( $scored, $now ) : [] as $item_id => $amount ) {
            $refunded -= max( 0.0, $now[ $item_id ] - $amount );
        }

        return [ array_sum( $scored ), max( 0.0, $refunded ) ];
    }
}
