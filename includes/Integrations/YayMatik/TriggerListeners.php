<?php
namespace YayLoyalty\Integrations\YayMatik;

use YayLoyalty\Controllers\OrderPointsRestController;
use YayLoyalty\Engine\Earning\IdempotencyKey;
use YayLoyalty\Engine\Earning\Listeners\ListenerGuard;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Emails\Emails;
use YayLoyalty\Engine\Expiry\ExpiryReminders;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Enums\TierChangeReason;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/** Starts YayMatik's YayLoyalty triggers from YayLoyalty's own events. */
final class TriggerListeners {

    private const SOURCE = 'YayMatik';

    /**
     * Sources "points earned" leaves out, so it starts only where the Points earned email reports an action:
     * birthday and referral points have their own triggers, and a workflow's award is the workflow's own.
     */
    private const OWN_TRIGGER_SOURCES = [ LedgerSource::BIRTHDAY, LedgerSource::REFERRAL, LedgerSource::AUTOMATION ];

    /** The tier changes that start "tier reached". */
    private const TIER_REASONS = [ TierChangeReason::EARN, TierChangeReason::ADJUSTMENT, TierChangeReason::MANUAL ];

    /** @var callable */
    private $find_tiers;

    /** @var callable */
    private $milestone_points;

    /** @var callable */
    private $has_points_left;

    /** @var int The user of the last ledger row when it was an imported one, else 0. */
    private $imported_user_id = 0;

    /**
     * @param callable|null $find_tiers       fn( int[] $ids ): array<int, Tier>. Default: TierRepository::find_many().
     * @param callable|null $milestone_points fn( int $order_id, int $user_id ): int. Default: LedgerRepository::milestone_points_left().
     * @param callable|null $has_points_left  fn( LedgerEntry $entry ): bool. Default: LedgerRepository::has_points_left().
     */
    public function __construct( ?callable $find_tiers = null, ?callable $milestone_points = null, ?callable $has_points_left = null ) {
        $this->find_tiers       = $find_tiers ?? [ new TierRepository(), 'find_many' ];
        $this->milestone_points = $milestone_points ?? static function ( int $order_id, int $user_id ): int {
            return ( new LedgerRepository() )->milestone_points_left( $order_id, $user_id );
        };
        $this->has_points_left  = $has_points_left ?? static function ( LedgerEntry $entry ): bool {
            return ( new LedgerRepository() )->has_points_left( $entry );
        };
    }

    public function register(): void {
        // Before Pro's TierLedgerListener (20), whose tier change must find the import row remembered.
        add_action( 'yayloyalty_ledger_recorded', [ $this, 'on_ledger_recorded' ] );
        add_action( 'yayloyalty_tier_changed', [ $this, 'on_tier_changed' ], 10, 4 );
        add_action( Emails::POINTS_EXPIRING_SOON_ACTION, [ $this, 'on_points_expiring' ], 10, 3 );
        add_filter( ExpiryReminders::CLAIM_FILTER, [ $this, 'is_claiming_reminders' ] );
        add_action( 'yayloyalty_referral_created', [ $this, 'on_referral_created' ], 10, 3 );
        add_action( OrderPointsRestController::GRANTED_ACTION, [ $this, 'on_order_points_granted' ], 10, 2 );
        add_action( Emails::MILESTONES_AWARDED_ACTION, [ $this, 'on_milestones_awarded' ] );
    }

    /**
     * @param mixed $entry Expected to be a LedgerEntry; anything else is ignored.
     */
    public function on_ledger_recorded( $entry ): void {
        // An entry bonus is announced between the row that raised the tier and the tier change, so it keeps the memory.
        if ( ! $entry instanceof LedgerEntry || LedgerSource::TIER_BONUS === $entry->get_source() ) {
            return;
        }

        $this->imported_user_id = LedgerSource::IMPORT === $entry->get_source() ? $entry->get_user_id() : 0;

        // A staff grant waits for on_order_points_granted(), which knows whether its admin asked to notify.
        if ( ! self::is_award( $entry ) || null !== $entry->get_actor_id() ) {
            return;
        }

        // Past guest orders joining an account can be years of them: a workflow stays as quiet as the email it stands in for.
        if ( Emails::is_earned_muted() ) {
            return;
        }

        // A review approved again gets its points back; the customer was told when it first earned them.
        if ( IdempotencyKey::is_review_again( (string) $entry->get_idempotency_key() ) ) {
            return;
        }

        // An order's milestones start it once, from on_milestones_awarded(), as they get one email.
        if ( ! in_array( $entry->get_source(), self::OWN_TRIGGER_SOURCES, true ) && LedgerSource::MILESTONE !== $entry->get_source() ) {
            self::fire_points_earned( $entry, $entry->get_points() );
        }

        if ( LedgerSource::BIRTHDAY === $entry->get_source() ) {
            self::fire(
                'yayloyalty_birthday_points',
                $entry->get_user_id(),
                static function () use ( $entry ): array {
                    return [
                        'points'   => $entry->get_points(),
                        'event_id' => (string) $entry->get_id(),
                    ];
                }
            );
        }

        if ( LedgerSource::REFERRAL !== $entry->get_source() || ReferenceType::REFERRAL !== $entry->get_reference_type() || null === $entry->get_reference_id() ) {
            return;
        }

        self::fire(
            'yayloyalty_referral_points_rewarded',
            $entry->get_user_id(),
            static function () use ( $entry ): array {
                return [
                    'points'   => $entry->get_points(),
                    'event_id' => (string) $entry->get_id(),
                ];
            }
        );
    }

    /**
     * The friend never reaches the run: YayMatik allows no personal data in facts but an email.
     *
     * @param mixed $referral_id
     * @param mixed $friend_user_id
     * @param mixed $advocate_user_id
     */
    public function on_referral_created( $referral_id, $friend_user_id, $advocate_user_id = 0 ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- the action's arguments, in order.
        $advocate_user_id = (int) $advocate_user_id;

        // The emails promise points, so an advocate the program would not pay starts nothing.
        if ( $advocate_user_id < 1 || ! self::can_earn( $advocate_user_id ) || true === apply_filters( 'yayloyalty_referral_advocate_capped', false, $advocate_user_id ) ) {
            return;
        }

        self::fire(
            'yayloyalty_referred_friend_signed_up',
            $advocate_user_id,
            static function () use ( $referral_id ): array {
                return [ 'event_id' => (string) (int) $referral_id ];
            }
        );
    }

    /**
     * @param mixed $user_id
     * @param mixed $from_tier_id Null for no tier.
     * @param mixed $to_tier_id   Null for no tier.
     * @param mixed $reason       A TierChangeReason constant.
     */
    public function on_tier_changed( $user_id, $from_tier_id, $to_tier_id, $reason ): void {
        $user_id = (int) $user_id;

        if ( $user_id < 1 || ! in_array( $reason, self::TIER_REASONS, true ) ) {
            return;
        }

        if ( TierChangeReason::ADJUSTMENT === $reason && $user_id === $this->imported_user_id ) {
            return;
        }

        self::fire(
            'yayloyalty_tier_reached',
            $user_id,
            function () use ( $from_tier_id, $to_tier_id ): ?array {
                return $this->is_upward( (int) $from_tier_id, (int) $to_tier_id ) ? [ 'tier' => (string) $to_tier_id ] : null;
            }
        );
    }

    /**
     * @param mixed $user_id
     * @param mixed $points
     * @param mixed $expires_at UTC MySQL datetime.
     */
    public function on_points_expiring( $user_id, $points, $expires_at ): void {
        self::fire(
            'yayloyalty_points_expiring',
            (int) $user_id,
            static function () use ( $points, $expires_at ): array {
                $seconds = Dates::to_timestamp( (string) $expires_at ) - Dates::to_timestamp( Dates::now() );

                return [
                    'points'    => (int) $points,
                    'days_left' => max( 1, (int) ceil( $seconds / DAY_IN_SECONDS ) ),
                ];
            }
        );
    }

    /**
     * Claims for a workflow only when an active one uses the trigger, since a claimed reminder is spent. Never takes
     * back the claim of the WooCommerce email. A YayMatik without the check counts as in use.
     *
     * @param mixed $is_claiming Whether the Points expiring soon email is on.
     */
    public function is_claiming_reminders( $is_claiming ): bool {
        $check = [ 'YayMatik\\Extension\\YayMatik', 'is_trigger_active' ];

        return $is_claiming || ! is_callable( $check ) || call_user_func( $check, 'yayloyalty_points_expiring' );
    }

    /** By threshold, since a deleted tier's rank goes stale. No tier, or an id with no row, counts as 0 points, so nobody reaches a tier at 0. */
    private function is_upward( int $from_tier_id, int $to_tier_id ): bool {
        $tiers = ( $this->find_tiers )( [ $from_tier_id, $to_tier_id ] );
        $from  = $tiers[ $from_tier_id ] ?? null;
        $to    = $tiers[ $to_tier_id ] ?? null;

        return null !== $to && $to->get_threshold() > ( null === $from ? 0 : $from->get_threshold() );
    }

    /**
     * Starts "points earned" for a staff grant only when its admin asked to notify and the order's earlier refunds
     * left some of its points, as the Points earned email does.
     *
     * @param mixed $entry  Expected to be a LedgerEntry; anything else is ignored.
     * @param mixed $notify
     */
    public function on_order_points_granted( $entry, $notify ): void {
        if ( true === $notify && $entry instanceof LedgerEntry && self::is_award( $entry ) && ( $this->has_points_left )( $entry ) ) {
            self::fire_points_earned( $entry, $entry->get_points() );
        }
    }

    /**
     * Starts "points earned" once for an order's milestones, with every milestone point the order still holds.
     *
     * @param mixed $last The last milestone row; anything else is ignored.
     */
    public function on_milestones_awarded( $last ): void {
        if ( ! $last instanceof LedgerEntry || ! self::is_award( $last ) || null === $last->get_own_order_id() ) {
            return;
        }

        $points = (int) ( $this->milestone_points )( (int) $last->get_own_order_id(), $last->get_user_id() );

        if ( $points > 0 ) {
            self::fire_points_earned( $last, $points );
        }
    }

    /** Whether the program is on and $user_id is in it: not opted out, no excluded role. */
    private static function can_earn( int $user_id ): bool {
        $user = get_userdata( $user_id );

        return $user && ProgramGate::program_enabled() && null === ProgramGate::member_denial( $user_id, (array) $user->roles );
    }

    private static function is_award( LedgerEntry $entry ): bool {
        return LedgerType::EARN === $entry->get_type() && $entry->get_points() > 0 && $entry->get_user_id() > 0;
    }

    private static function fire_points_earned( LedgerEntry $entry, int $points ): void {
        self::fire(
            'yayloyalty_points_earned',
            $entry->get_user_id(),
            static function () use ( $entry, $points ): array {
                // Not a fact: YayMatik counts equal payloads in one request once, so two equal awards need different ids.
                return [
                    'points'   => $points,
                    'source'   => $entry->get_source(),
                    'event_id' => (string) $entry->get_id(),
                ];
            }
        );
    }

    /**
     * @param callable $facts fn(): ?array, the trigger's facts; null starts nothing.
     */
    private static function fire( string $trigger_id, int $user_id, callable $facts ): void {
        ListenerGuard::run(
            self::SOURCE,
            $trigger_id . ' failed for user #' . $user_id,
            static function () use ( $trigger_id, $user_id, $facts ): void {
                $values = $facts();

                if ( null !== $values ) {
                    do_action( 'yaymatik_fire', $trigger_id, [ 'user_id' => $user_id ] + $values ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YayMatik's hook.
                }
            }
        );
    }
}
