<?php
namespace YayLoyalty\Engine\Points;

use YayLoyalty\Engine\Earning\KeptLines;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\CurrencyRate;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Builds Contexts from WooCommerce objects. With CustomerFactsReader, the only engine classes that touch WooCommerce.
 * Amounts stay in the order's currency. to_base_factor carries the conversion and is the whole multi-currency seam.
 */
final class ContextFactory {

    public const ESTIMATE_PRICE_FILTER = 'yayloyalty_product_estimate_price';

    /**
     * occurred_at is the order's creation date, so the order scores the same at creation and at award,
     * whatever campaigns changed in between. A caller scoring an old order against today's rules passes $occurred_at.
     * The lines hold what the refunds made so far left of them; the subtotal, coupons and products stay as ordered,
     * so a minimum or a condition the order met still holds.
     *
     * @param string|null $occurred_at UTC MySQL datetime to score at; null for the order's creation date.
     * @param bool        $as_member   Scores a guest's order as a new account's: role customer, no history (history conditions miss).
     * @throws \InvalidArgumentException When the order carries no creation date; the caller decides, never now().
     */
    public static function from_order( \WC_Order $order, ?string $occurred_at = null, bool $as_member = false ): Context {
        $created = $order->get_date_created();

        if ( ! $created && null === $occurred_at ) {
            throw new \InvalidArgumentException(
                sprintf( 'YayLoyalty: order %d has no creation date to evaluate at.', (int) $order->get_id() )
            );
        }

        $user_id     = (int) $order->get_customer_id();
        $as_member   = $as_member && $user_id < 1;
        $occurred_at = $occurred_at ?? gmdate( Dates::MYSQL_FORMAT, $created->getTimestamp() );
        $order_id    = $order->get_id() > 0 ? (int) $order->get_id() : null;
        $refunds     = null !== $order_id ? Reversal::refunds( $order_id ) : [];
        $kept        = KeptLines::after( $order, $refunds );
        $line_items  = [];
        $ordered     = 0.0;

        foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
            if ( $item instanceof \WC_Order_Item_Product ) {
                $line_items[] = self::line_item( $item, $kept[ $item_id ] );
                $ordered     += (float) $item->get_total();
            }
        }

        return new Context(
            $user_id > 0 || $as_member ? $user_id : null,
            $occurred_at,
            (string) $order->get_currency(),
            self::to_base_factor( (string) $order->get_currency(), $order ),
            $line_items,
            (float) $order->get_subtotal(),
            (float) $order->get_total_discount(),
            (array) $order->get_coupon_codes(),
            $as_member ? [ 'customer' ] : self::user_roles( $user_id ),
            $order_id,
            null,
            [
                Context::EXTRA_PAYMENT_METHOD   => (string) $order->get_payment_method(),
                Context::EXTRA_BILLING_COUNTRY  => (string) $order->get_billing_country(),
                Context::EXTRA_SHIPPING_COUNTRY => (string) $order->get_shipping_country(),
                Context::EXTRA_COUNTED_REFUNDS  => self::counted_refunds( $refunds, $kept ),
                Context::EXTRA_KEPT_SHARE       => $ordered > 0 ? array_sum( array_column( $kept, 'total' ) ) / $ordered : 1.0,
            ],
            static fn() => self::customer_facts( $user_id, $occurred_at, $order_id )
        );
    }

    /**
     * A user event with no order or comment: a signup passes the registration time, so a signup campaign that
     * has since ended still applies to a late-processed registration; the birthday run passes now.
     *
     * @param string               $occurred_at The event's UTC MySQL datetime (wp_users.user_registered is already UTC).
     * @param array<string, mixed> $extra       Facts the trigger's handler reads, such as the birthday's year.
     * @param int|null             $order_id    The order the event belongs to, so a refund of it finds the row.
     */
    public static function from_user( int $user_id, string $occurred_at, array $extra = [], ?int $order_id = null ): Context {
        $currency = get_woocommerce_currency();

        return new Context(
            $user_id,
            $occurred_at,
            $currency,
            self::to_base_factor( $currency, null ),
            [],
            0.0,
            0.0,
            [],
            self::user_roles( $user_id ),
            $order_id,
            null,
            $extra,
            static fn() => self::customer_facts( $user_id, $occurred_at )
        );
    }

    /**
     * occurred_at is the comment's GMT date. The verified-purchase and already-earned flags are read
     * into `extra` here, so ReviewHandler decides purely. No lines: the reviewed product is not an order line.
     *
     * @throws \InvalidArgumentException When the comment has no GMT date (imported rows); never now().
     */
    public static function from_comment( \WP_Comment $comment ): Context {
        $user_id     = (int) $comment->user_id;
        $occurred_at = (string) $comment->comment_date_gmt;

        if ( ! Dates::is_valid( $occurred_at ) ) {
            throw new \InvalidArgumentException(
                sprintf( 'YayLoyalty: comment %d has no GMT date to evaluate at.', (int) $comment->comment_ID )
            );
        }

        $currency = get_woocommerce_currency();

        return new Context(
            $user_id > 0 ? $user_id : null,
            $occurred_at,
            $currency,
            self::to_base_factor( $currency, null ),
            [],
            0.0,
            0.0,
            [],
            self::user_roles( $user_id ),
            null,
            (int) $comment->comment_ID,
            [
                Triggers\ReviewHandler::EXTRA_VERIFIED_PURCHASE      => (bool) get_comment_meta( (int) $comment->comment_ID, 'verified', true ),
                Triggers\ReviewHandler::EXTRA_PRODUCT_ALREADY_EARNED => self::product_already_earned( $comment ),
            ],
            static fn() => self::customer_facts( $user_id, $occurred_at )
        );
    }

    /**
     * The refunds an award comes after, as PendingPoints::record_counted_refunds() stores them.
     *
     * @param \WC_Order_Refund[]                                $refunds
     * @param array<int|string, array{total: float, tax: float}> $kept    KeptLines::after() them.
     * @return array{refunds: int[], kept: array<int|string, float>, kept_tax: array<int|string, float>}|array{} Empty without a refund.
     */
    public static function counted_refunds( array $refunds, array $kept ): array {
        return [] === $refunds ? [] : [
            'refunds'  => array_map( static fn( \WC_Order_Refund $refund ): int => (int) $refund->get_id(), array_values( $refunds ) ),
            'kept'     => array_map( static fn( array $line ): float => $line['total'], $kept ),
            'kept_tax' => array_map( static fn( array $line ): float => $line['tax'], $kept ),
        ];
    }

    /**
     * One order line as the engine sees it; a refund line keeps its negative amounts.
     *
     * @param array{total: float, tax: float}|null $kept What refunds left of the line; null for the line as ordered.
     */
    public static function line_item( \WC_Order_Item_Product $item, ?array $kept = null ): ContextLineItem {
        return new ContextLineItem(
            (int) $item->get_product_id(),
            $item->get_variation_id() ? (int) $item->get_variation_id() : null,
            self::category_ids( (int) $item->get_product_id() ),
            (int) $item->get_quantity(),
            (float) $item->get_subtotal(),
            $kept['total'] ?? (float) $item->get_total(),
            $kept['tax'] ?? (float) $item->get_total_tax(),
            (int) $item->get_id()
        );
    }

    /**
     * Null for a guest. The from_*() factories pass it as a loader, so it runs only when a history
     * condition is evaluated, which never happens in Lite.
     */
    public static function customer_facts( ?int $user_id, string $as_of, ?int $exclude_order_id = null ): ?CustomerFacts {
        if ( null === $user_id || $user_id < 1 ) {
            return null;
        }

        return CustomerFactsReader::read( $user_id, $as_of, $exclude_order_id );
    }

    /**
     * Whether another approved top-level review by the same user on the same
     * product holds points it earned. A reversed review no longer
     * holds the product's slot. False for a guest.
     */
    private static function product_already_earned( \WP_Comment $comment ): bool {
        $user_id = (int) $comment->user_id;

        if ( $user_id < 1 ) {
            return false;
        }

        $others = get_comments(
            [
                'user_id'         => $user_id,
                'post_id'         => (int) $comment->comment_post_ID,
                'parent'          => 0,
                'status'          => 'approve',
                'fields'          => 'ids',
                'comment__not_in' => [ (int) $comment->comment_ID ],
            ]
        );
        $ledger = new LedgerRepository();

        foreach ( (array) $others as $other_id ) {
            $earn = $ledger->find_earn_for_reference( ReferenceType::COMMENT, (int) $other_id );

            if ( null !== $earn && $earn->get_points() > $ledger->sum_refunded_for( $earn, false ) ) {
                return true;
            }
        }

        return false;
    }

    /** For the product-page earn preview. */
    public static function from_product( \WC_Product $product, int $qty = 1, ?int $user_id = null ): Context {
        return self::from_lines( [ self::product_line( $product, max( 1, $qty ), $user_id ) ], $user_id );
    }

    /**
     * One of each product, bought together in one order: the birthday email's bonus.
     *
     * @param \WC_Product[] $products
     */
    public static function from_products( array $products, ?int $user_id = null ): Context {
        return self::from_lines(
            array_map(
                static function ( \WC_Product $product ) use ( $user_id ): ContextLineItem {
                    return self::product_line( $product, 1, $user_id );
                },
                $products
            ),
            $user_id
        );
    }

    /** A product that is not in a cart or an order yet, at its current price. */
    private static function product_line( \WC_Product $product, int $qty, ?int $user_id ): ContextLineItem {
        /**
         * Filters the unit price a product's points estimate is worked out from, for a plugin that sets its price only in the cart.
         *
         * @param float|string $price   '' (the default) reads the product's own price.
         * @param \WC_Product  $product
         * @param int          $user_id The buyer, who isn't the current user when an email is sent; 0 for a guest.
         */
        $price    = apply_filters( self::ESTIMATE_PRICE_FILTER, '', $product, $user_id ?? get_current_user_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
        $args     = [
            'qty'   => $qty,
            'price' => $price,
        ];
        $subtotal = (float) wc_get_price_excluding_tax( $product, $args );
        $tax      = (float) wc_get_price_including_tax( $product, $args ) - $subtotal;
        $parent   = $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();

        return new ContextLineItem(
            $parent,
            $product->get_parent_id() ? (int) $product->get_id() : null,
            self::category_ids( $parent ),
            $qty,
            $subtotal,
            $subtotal,
            max( 0.0, $tax )
        );
    }

    /** @param ContextLineItem[] $lines Products not ordered yet, scored now. */
    private static function from_lines( array $lines, ?int $user_id ): Context {
        $currency = get_woocommerce_currency();
        $subtotal = 0.0;

        foreach ( $lines as $line ) {
            $subtotal += $line->get_subtotal();
        }

        return new Context(
            $user_id,
            Dates::now(),
            $currency,
            self::to_base_factor( $currency, null ),
            $lines,
            $subtotal,
            0.0,
            [],
            self::user_roles( (int) $user_id )
        );
    }

    /** For the storefront launcher's "Ways to earn": any shopper, no event (PointsEngine::advertised()). */
    public static function for_advert( string $at ): Context {
        $currency = get_woocommerce_currency();

        return Context::advert( $at, $currency, self::to_base_factor( $currency, null ) );
    }

    /** For the cart/checkout earn preview. */
    public static function from_cart( \WC_Cart $cart, ?int $user_id = null ): Context {
        $line_items = [];

        foreach ( $cart->get_cart() as $cart_item ) {
            $product_id = (int) ( $cart_item['product_id'] ?? 0 );

            if ( $product_id < 1 ) {
                continue;
            }

            $line_items[] = new ContextLineItem(
                $product_id,
                ! empty( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : null,
                self::category_ids( $product_id ),
                (int) ( $cart_item['quantity'] ?? 1 ),
                (float) ( $cart_item['line_subtotal'] ?? 0 ),
                (float) ( $cart_item['line_total'] ?? 0 ),
                (float) ( $cart_item['line_tax'] ?? 0 )
            );
        }

        $coupon_codes = (array) $cart->get_applied_coupons();
        $currency     = get_woocommerce_currency();

        return new Context(
            $user_id,
            Dates::now(),
            $currency,
            self::to_base_factor( $currency, null ),
            $line_items,
            (float) $cart->get_subtotal(),
            (float) $cart->get_discount_total(),
            $coupon_codes,
            self::user_roles( (int) $user_id )
        );
    }

    /**
     * Of the parent: variations carry no categories.
     *
     * @return int[]
     */
    private static function category_ids( int $product_id ): array {
        $terms = wp_get_post_terms( $product_id, 'product_cat', [ 'fields' => 'ids' ] );

        return is_array( $terms ) ? array_map( 'intval', $terms ) : [];
    }

    /**
     * @return string[]
     */
    public static function user_roles( int $user_id ): array {
        if ( $user_id < 1 ) {
            return [];
        }

        $user = get_userdata( $user_id );

        return $user ? array_values( (array) $user->roles ) : [];
    }

    private static function to_base_factor( string $currency, ?\WC_Order $order ): float {
        /**
         * Event currency → store base currency. Defaults to the inverse of CurrencyRate::rate(), which is
         * 1.0 unless a multi-currency integration answers yayloyalty_currency_rate.
         *
         * @param float          $rate
         * @param string         $currency
         * @param \WC_Order|null $order
         */
        $rate = (float) apply_filters( 'yayloyalty_context_to_base_factor', CurrencyRate::to_base( 1.0, $currency, $order ), $currency, $order );

        return $rate > 0 ? $rate : 1.0;
    }
}
