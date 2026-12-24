<?php
namespace YayLoyalty\Pro\Referrals;

use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Listeners\PreviewLog;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\PendingPoints;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Earning\Reversal;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Pro\Enums\ReferralRejectReason;
use YayLoyalty\Pro\Enums\ReferralStatus;
use YayLoyalty\Pro\Models\Referral;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/** Pays the advocate a held referral's points, once, whoever asks first: the daily job, a 0-day hold or the admin's Approve. */
final class ReferralPayout {

    /** Days a held referral waits past its hold for an advocate who can't earn before it is rejected. */
    public const GRACE_DAYS = 30;

    private ReferralRepository $referrals;

    public function __construct( ReferralRepository $referrals ) {
        $this->referrals = $referrals;
    }

    /**
     * When a held referral is rejected because its advocate can't be paid, or null while they can.
     * A deleted advocate's referral goes when its hold ends; an opted-out or excluded one gets GRACE_DAYS more.
     */
    public static function rejects_at( int $advocate_user_id, string $hold_until ): ?string {
        if ( ! get_userdata( $advocate_user_id ) ) {
            return $hold_until;
        }

        $reason = EarningService::gate_reason( CampaignTrigger::REFERRAL, ContextFactory::from_user( $advocate_user_id, Dates::now() ) );

        if ( ! in_array( $reason, [ ProgramGate::REASON_OPTED_OUT, ProgramGate::REASON_EXCLUDED_ROLE ], true ) ) {
            return null;
        }

        return Dates::offset( self::GRACE_DAYS * DAY_IN_SECONDS, $hold_until );
    }

    /**
     * Claims the held referral as rewarded and pays the advocate in one transaction, so a referral another writer
     * already moved is never paid. A gate that blocks the advocate, an advocate who no longer exists, or a first order
     * that is no longer completed leaves it on hold. An advocate at the reward limit, or refunds that left the order below the
     * minimum, get it rejected instead.
     *
     * @return string The referral's status afterwards.
     * @throws \YayLoyalty\Database\QueryException When a write fails (rolled back).
     */
    public function pay( Referral $referral ): string {
        $id = (int) $referral->get_id();

        $order = null === $referral->get_first_order_id() ? null : wc_get_order( $referral->get_first_order_id() );

        if ( ! get_userdata( $referral->get_advocate_user_id() ) || ! $order instanceof \WC_Order || ! EarningService::is_awardable_order( $order ) ) {
            Log::warning( 'ReferralPayout', sprintf( 'referral #%d stays on hold: the advocate or a completed first order is missing', $id ) );

            return $referral->get_status();
        }

        try {
            return Transaction::run(
                function () use ( $referral, $id, $order ): string {
                    // The referral, then its advocate: the order every payout locks in. The advocate's lock stops two
                    // payouts from both taking the last reward.
                    $this->referrals->find_for_update( $id );
                    ( new CustomerRepository() )->ensure_and_lock( $referral->get_advocate_user_id() );

                    // A refund saved just now, or one whose check failed, may not have rejected the referral yet.
                    if ( [] !== Reversal::refunds( (int) $order->get_id() ) && ! ReferralQualifier::still_qualifies( $order, $referral ) && $this->referrals->reject( $id, ReferralRejectReason::REFUNDED_DURING_HOLD, ReferralStatus::ON_HOLD ) ) {
                        return ReferralStatus::REJECTED;
                    }

                    if ( ReferralSettings::is_limit_reached( $this->referrals->count_rewarded( $referral->get_advocate_user_id() ) ) && $this->referrals->reject( $id, ReferralRejectReason::ADVOCATE_LIMIT, ReferralStatus::ON_HOLD ) ) {
                        return ReferralStatus::REJECTED;
                    }

                    if ( ! $this->referrals->mark_rewarded( $id ) ) {
                        $current = $this->referrals->find( $id );

                        throw new ReferralPayoutAborted( $current instanceof Referral ? $current->get_status() : $referral->get_status() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- carries a status back to pay(), never shown.
                    }

                    $outcome = EarningService::build()->award_flat(
                        CampaignTrigger::REFERRAL,
                        ContextFactory::from_user( $referral->get_advocate_user_id(), Dates::now(), [], $referral->get_first_order_id() ),
                        (int) ( $referral->get_terms()['advocate_points'] ?? 0 ),
                        LedgerSource::REFERRAL,
                        ReferenceType::REFERRAL,
                        $id
                    );

                    PreviewLog::write_outcome( 'ReferralPayout', 'referral #' . $id, $outcome );

                    if ( Outcome::SKIPPED === $outcome->get_status() ) {
                        throw new ReferralPayoutAborted( ReferralStatus::ON_HOLD ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- carries a status back to pay(), never shown.
                    }

                    if ( Outcome::AWARDED === $outcome->get_status() ) {
                        $entry   = $outcome->get_entry();
                        $counted = (array) ContextFactory::from_order( $order )->get_extra( Context::EXTRA_COUNTED_REFUNDS, [] );

                        // Paid in full whatever was refunded during the hold, so a later refund takes only its own share.
                        if ( [] !== $counted ) {
                            PendingPoints::set_counted_refunds( $order, (int) $entry->get_id(), $counted );
                            PendingPoints::save_meta( $order );
                        }

                        Transaction::after_commit(
                            static function () use ( $entry ): void {
                                Emails::relay_grant( $entry );
                            }
                        );
                    }

                    return ReferralStatus::REWARDED;
                }
            );
        } catch ( ReferralPayoutAborted $aborted ) {
            return $aborted->get_status();
        }
    }
}
