<?php
namespace YayTests\Integration\Engine\Redemption;

/** A payment gateway that answers what the test tells it to, and records what the shopper's order looked like when it ran. */
final class ScriptedGateway extends \WC_Payment_Gateway {

    /** Marks the order Failed. */
    public const DECLINE = 'decline';

    /** Errors without a status, as a gateway that never says Failed. */
    public const LEAVE_PENDING = 'leave pending';

    public const APPROVE = 'approve';

    /** @var string */
    public static $answer = self::APPROVE;

    /** @var array<int, array{total: float, balance: int, status: string}> One entry per charge attempt. */
    public static $attempts = [];

    /** @var callable(): int */
    public static $balance;

    public function __construct() {
        $this->id      = 'yayloyalty_scripted';
        $this->title   = 'Scripted';
        $this->enabled = 'yes';
    }

    public function process_payment( $order_id ) {
        $order            = wc_get_order( $order_id );
        self::$attempts[] = [
            'total'   => (float) $order->get_total(),
            'balance' => ( self::$balance )(),
            'status'  => $order->get_status(),
        ];

        // Some gateways recalculate the cart while they pay.
        WC()->cart->calculate_totals();

        if ( self::APPROVE === self::$answer ) {
            $order->payment_complete();
            WC()->cart->empty_cart();

            return [
                'result'   => 'success',
                'redirect' => $order->get_checkout_order_received_url(),
            ];
        }

        if ( self::DECLINE === self::$answer ) {
            $order->update_status( 'failed' );
        }

        wc_add_notice( 'Card declined.', 'error' );

        return [ 'result' => 'failure' ];
    }
}
