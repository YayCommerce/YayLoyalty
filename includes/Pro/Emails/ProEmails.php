<?php
namespace YayLoyalty\Pro\Emails;

use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Redemption\CommitWriter;
use YayLoyalty\Repositories\LedgerRepository;

defined( 'ABSPATH' ) || exit;

/** Registers the Pro loyalty emails and their groups with WooCommerce. */
final class ProEmails {

    public const GROUP_REWARDS  = 'yayloyalty_rewards';
    public const GROUP_BIRTHDAY = 'yayloyalty_birthday';

    /**
     * The email action an order's redemption is relayed on, for the Reward claimed email. Its only argument is the
     * REDEEM ledger row id. Held here, not on the email: WooCommerce reads it on init, before WC_Email loads.
     */
    public const REWARD_CLAIMED_ACTION = 'yayloyalty_reward_claimed_email';

    /**
     * Adds the Pro loyalty emails to WooCommerce's mailer.
     *
     * @param array<string, \WC_Email> $classes
     * @return array<string, \WC_Email>
     */
    public static function add_classes( array $classes ): array {
        return Emails::add(
            $classes,
            new RewardClaimedEmail(),
            new BirthdayPointsEmail()
        );
    }

    /**
     * WooCommerce builds the mailer before it fires {action}_notification, so the email's listener exists.
     * No email class is named here: WooCommerce reads this list on init, before WC_Email loads.
     *
     * @param string[] $actions
     * @return string[]
     */
    public static function add_email_actions( array $actions ): array {
        $actions[] = self::REWARD_CLAIMED_ACTION;

        return $actions;
    }

    /** Notes on the order that its Reward claimed receipt is due: the payment comes after the debit, and may be declined. */
    public static function hold_receipt( Outcome $outcome, \WC_Order $order ): void {
        $entry_id = Emails::entry_id( $outcome );

        if ( null !== $entry_id ) {
            $order->update_meta_data( CommitWriter::META_CLAIM_ENTRY, $entry_id );
            $order->save_meta_data();
        }
    }

    /**
     * Passes a due receipt to the Reward claimed email once the order is paid, as its newest REDEEM row's id: only
     * scalars cross WooCommerce's deferred queue. Hooked from boot(), not by the email, because the mailer may not
     * exist yet when it fires.
     */
    public static function send_receipt( int $order_id, string $from, string $to, \WC_Order $order ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the hook's arguments.
        if ( ! in_array( $to, [ 'processing', 'completed' ], true ) || ! $order->meta_exists( CommitWriter::META_CLAIM_ENTRY ) ) {
            return;
        }

        $order->delete_meta_data( CommitWriter::META_CLAIM_ENTRY );
        $order->save_meta_data();

        // Not the noted row: a late payment debits again after it.
        $entry = ( new LedgerRepository() )->last_redeem_for_order( $order_id );

        if ( null === $entry ) {
            return;
        }

        /**
         * Fires once an order that spent points is paid, for the Reward claimed email. WooCommerce relays it to
         * {action}_notification, at once or at the end of the request.
         *
         * @param int $entry_id The order's last REDEEM ledger row.
         */
        do_action( self::REWARD_CLAIMED_ACTION, (int) $entry->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
    }

    /**
     * @param array<string, string> $groups
     * @return array<string, string>
     */
    public static function add_groups( array $groups ): array {
        $groups[ self::GROUP_REWARDS ]  = __( 'Loyalty: Rewards', 'yayloyalty' );
        $groups[ self::GROUP_BIRTHDAY ] = __( 'Loyalty: Birthday', 'yayloyalty' );

        return $groups;
    }
}
