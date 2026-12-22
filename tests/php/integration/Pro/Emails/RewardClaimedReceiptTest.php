<?php
namespace YayTests\Integration\Pro\Emails;

use YayLoyalty\Engine\Redemption\CommitWriter;
use YayLoyalty\Integrations\Subscriptions\SubscriptionsIntegration;
use YayLoyalty\Pro\Emails\ProEmails;
use YayLoyalty\Pro\Emails\RewardClaimedEmail;
use YayLoyalty\Repositories\LedgerRepository;
use YayTests\Integration\Engine\Redemption\DeclinedPaymentTestCase;

require_once dirname( __DIR__, 2 ) . '/Engine/Redemption/DeclinedPaymentTestCase.php';

/**
 * "Reward claimed" goes out once, when the order is paid.
 *
 * @group P-26
 */
final class RewardClaimedReceiptTest extends DeclinedPaymentTestCase {

    /** @var string[] Subjects of the receipts sent. */
    private $subjects = [];

    /** @var \WC_Order */
    private $order;

    public function set_up() {
        parent::set_up();
        add_filter( 'woocommerce_email_enabled_' . $this->receipt()->id, '__return_true' );
        add_filter(
            'pre_wp_mail',
            function ( $sent, array $mail ) {
                if ( false !== strpos( $mail['subject'], 'You used' ) ) {
                    $this->subjects[] = $mail['subject'];
                }

                return true;
            },
            10,
            2
        );
        // WooCommerce defers the relay to the end of the request; the email's own trigger runs at once here.
        add_action( ProEmails::REWARD_CLAIMED_ACTION, [ $this->receipt(), 'trigger' ] );
        $this->order = $this->discounted_order( [ $this->flexible()->get_coupon_code() => 5.0 ] );
        $this->attempt( $this->order );
    }

    /** @return array<string, array{0: string[], 1: int}> Statuses the order goes through, and the receipts sent by the end. */
    public function journeys(): array {
        return [
            'not paid yet'              => [ [], 0 ],
            'on hold'                   => [ [ 'on-hold' ], 0 ],
            'declined'                  => [ [ 'failed' ], 0 ],
            'cancelled'                 => [ [ 'cancelled' ], 0 ],
            'paid, then completed'      => [ [ 'processing', 'completed' ], 1 ],
            'completed at once'         => [ [ 'completed' ], 1 ],
            'on hold, then paid'        => [ [ 'on-hold', 'processing' ], 1 ],
            'declined, then paid late'  => [ [ 'failed', 'processing' ], 1 ],
            'paid, cancelled, restored' => [ [ 'processing', 'cancelled', 'processing' ], 1 ],
        ];
    }

    /** @dataProvider journeys */
    public function test_the_receipt_goes_out_once_when_the_order_is_paid( array $statuses, int $receipts ) {
        foreach ( $statuses as $status ) {
            $this->move( $this->order, $status );
        }

        $this->assertCount( $receipts, $this->subjects, implode( "\n", $this->subjects ) );

        foreach ( $this->subjects as $subject ) {
            $this->assertStringContainsString( 'You used 500 points on order #' . $this->order->get_id(), $subject );
        }

        $this->assertSame( 0 === $receipts, wc_get_order( $this->order->get_id() )->meta_exists( CommitWriter::META_CLAIM_ENTRY ) );
    }

    public function test_an_order_paid_before_the_update_gets_none() {
        $order = wc_get_order( $this->order->get_id() );
        $order->delete_meta_data( CommitWriter::META_CLAIM_ENTRY );
        $order->save();

        $this->move( $this->order, 'processing' );
        $this->move( $this->order, 'completed' );

        $this->assertSame( [], $this->subjects );
    }

    public function test_a_retried_order_gets_one_with_the_last_debits_balance() {
        $this->move( $this->order, 'failed' );
        $this->spend_elsewhere( 100 );
        $this->attempt( $this->order );

        $this->move( $this->order, 'processing' );

        $this->assertCount( 1, $this->subjects );
        $this->assertSame( 400, ( new LedgerRepository() )->last_redeem_for_order( $this->order->get_id() )->get_balance_after() );
    }

    public function test_a_renewal_does_not_copy_the_due_receipt() {
        $copied = [
            CommitWriter::META_CLAIM_ENTRY => 5,
            '_other'                       => 1,
        ];

        $this->assertSame( [ '_other' => 1 ], SubscriptionsIntegration::without_order_points( $copied ) );
    }

    private function receipt(): RewardClaimedEmail {
        foreach ( WC()->mailer()->get_emails() as $email ) {
            if ( $email instanceof RewardClaimedEmail ) {
                return $email;
            }
        }

        $this->fail( 'The Reward claimed email is not registered.' );
    }
}
