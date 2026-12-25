<?php
namespace YayLoyalty\Engine\Earning;

use YayLoyalty\Database\Transaction;
use YayLoyalty\Engine\Points\BaseCalculator;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\ContextFactory;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Engine\Points\Result;
use YayLoyalty\Engine\Privacy\ErasedAccount;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\LedgerEntry;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Earns points: preview() evaluates and writes nothing, award() evaluates again and writes.
 * Both score at the Context's occurred_at (the order's creation date), so a campaign that
 * ended between purchase and fulfilment still pays.
 */
final class EarningService {

    /** Fired after commit, once per awarded row, with ( Outcome $awarded, Context $ctx ). */
    public const AWARDED_ACTION = 'yayloyalty_points_awarded';

    /** Filter applied once per award, between evaluation and write; it may only lower the points. */
    public const AWARD_POINTS_FILTER = 'yayloyalty_award_points';

    /** Skip reason when the award filter lowered the points to 0. */
    public const REASON_LIMIT_REACHED = 'earning_limit_reached';

    /** award_step()'s skip reason for a step the customer already holds. */
    public const REASON_ALREADY_PAID = 'already_paid';

    /** Fired once an earning limit's cut, partial or whole, is final, with ( Outcome $outcome, string $trigger, Context $ctx ). */
    public const LIMITED_ACTION = 'yayloyalty_award_limited';

    /** Filter for the points a customer may still earn today, with ( ?int $left, int $user_id ); null is no limit. */
    public const POINTS_LEFT_TODAY_FILTER = 'yayloyalty_points_left_today';

    private PointsEngine $engine;

    private LedgerService $ledger;

    private PendingPoints $pending;

    /** @var Gate[] In check order; the first reason wins. */
    private array $gates;

    /**
     * @param Gate[] $gates
     */
    public function __construct( PointsEngine $engine, LedgerService $ledger, PendingPoints $pending, array $gates ) {
        $this->engine  = $engine;
        $this->ledger  = $ledger;
        $this->pending = $pending;
        $this->gates   = array_values( $gates );
    }

    /**
     * Composition root and a listed LedgerService construction site.
     * The caller registers the listeners.
     */
    public static function build(): self {
        $campaigns = new CampaignRepository();
        $customers = new CustomerRepository();

        $engine = PointsEngine::build( $campaigns );
        $ledger = new LedgerService( new LedgerRepository(), $customers, $campaigns );

        return new self( $engine, $ledger, new PendingPoints( $customers ), self::gates() );
    }

    /**
     * The `yayloyalty_earning_gates` filter's result, ProgramGate always
     * first: Pro appends, it never replaces.
     *
     * @return Gate[]
     */
    private static function gates(): array {
        $default = [ new ProgramGate() ];

        /**
         * Gates appended after ProgramGate. Internal seam, not a public API.
         *
         * @param Gate[] $gates
         */
        $gates = apply_filters( 'yayloyalty_earning_gates', $default );

        if ( ! is_array( $gates ) ) {
            Log::warning( 'EarningService', 'yayloyalty_earning_gates returned a non-array; using the default gate list' );

            return $default;
        }

        $valid = array_values(
            array_filter(
                $gates,
                static function ( $gate ) {
                    if ( $gate instanceof Gate ) {
                        return true;
                    }

                    Log::warning( 'EarningService', 'yayloyalty_earning_gates returned a non-Gate value (' . ( is_object( $gate ) ? get_class( $gate ) : gettype( $gate ) ) . '); ignoring it' );

                    return false;
                }
            )
        );

        return empty( $valid ) ? $default : $valid;
    }

    /** The first reason the filtered gate chain gives, or null: whether this shopper may earn, without building the engine. */
    public static function gate_reason( string $trigger, Context $ctx ): ?string {
        return self::first_reason( self::gates(), $trigger, $ctx );
    }

    /** The points $user_id may still earn today, or null for no limit. Read by the storefront; award() caps through AWARD_POINTS_FILTER. */
    public static function points_left_today( int $user_id ): ?int {
        /**
         * The points a customer may still earn today; null is no limit. Internal seam, not a public API.
         *
         * @param int|null $left    Null until a subscriber sets a limit.
         * @param int      $user_id The customer.
         */
        $left = apply_filters( self::POINTS_LEFT_TODAY_FILTER, null, $user_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.

        return is_numeric( $left ) ? max( 0, (int) $left ) : null;
    }

    /**
     * Evaluates without writing. Not authoritative: award() evaluates again rather than trust a staged figure.
     *
     * @return Result Result::none( gate reason ) when a gate blocks, else the engine's answer.
     */
    public function preview( string $trigger, Context $ctx ): Result {
        $reason = $this->blocked_reason( $trigger, $ctx );

        if ( null !== $reason ) {
            return Result::none( $reason );
        }

        return $this->engine->evaluate( $trigger, $ctx );
    }

    /**
     * Evaluates again at the same occurred_at, then writes the ledger row, releases the pending
     * points and marks the order in one transaction. Build $ctx with ContextFactory, never from "now".
     * Returns skipped when a gate or the engine says no, and duplicate (nothing written, nothing thrown)
     * when the idempotency key exists. `yayloyalty_points_awarded` fires after commit, for awarded only.
     *
     * @throws \InvalidArgumentException When no handler owns the trigger.
     * @throws \YayLoyalty\Database\QueryException When a write other than a duplicate fails (rolled back).
     */
    public function award( string $trigger, Context $ctx ): Outcome {
        $result = $this->preview( $trigger, $ctx );

        if ( ! $result->is_awarded() ) {
            return Outcome::skipped( $result->get_reason(), $result );
        }

        return $this->write_award( $result, $ctx, $trigger, $trigger, null );
    }

    /**
     * Writes one step of an awarded Result from PointsEngine::evaluate_each(), keyed on $qualifier
     * (IdempotencyKey::milestone_qualifier()) instead of the trigger, so one order can pay several. The gates
     * and the award filter apply as in award(). Internal seam, not a public API.
     *
     * @param callable(): bool $is_paid Asked under the customer lock: true skips the step as REASON_ALREADY_PAID.
     * @throws \YayLoyalty\Database\QueryException When a write other than a duplicate fails (rolled back).
     */
    public function award_step( string $trigger, Result $result, Context $ctx, string $qualifier, callable $is_paid ): Outcome {
        if ( ! $result->is_awarded() ) {
            return Outcome::skipped( $result->get_reason(), $result );
        }

        $reason = $this->blocked_reason( $trigger, $ctx );

        if ( null !== $reason ) {
            return Outcome::skipped( $reason, $result );
        }

        return $this->write_award( $result, $ctx, $trigger, $qualifier, $is_paid );
    }

    /**
     * award()'s write: the row, the award filter under the lock, the order's pending points, and the after-commit announcements.
     *
     * @param callable(): bool|null $is_paid
     */
    private function write_award( Result $result, Context $ctx, string $trigger, string $qualifier, ?callable $is_paid ): Outcome {
        $order_id = $ctx->get_order_id();
        $was_paid = false;

        $outcome = Transaction::run(
            function () use ( $result, $ctx, $trigger, $qualifier, $is_paid, $order_id, &$was_paid ): Outcome {
                // The filter runs under the lock, after the duplicate check: a re-fired award never counts against its own row.
                $outcome = $this->ledger->earn(
                    $this->draft_from( $result, $ctx, $qualifier ),
                    function () use ( $result, $ctx, $trigger, $is_paid, &$was_paid ): int {
                        $was_paid = null !== $is_paid && $is_paid();

                        return $was_paid ? 0 : $this->filtered_points( $result, $trigger, $ctx );
                    },
                    self::REASON_LIMIT_REACHED
                );

                if ( null !== $order_id && Outcome::AWARDED === $outcome->get_status() ) {
                    $this->pending->release_on_award( $order_id );
                    $this->pending->mark_awarded( $order_id, $outcome->get_entry(), (array) $ctx->get_extra( Context::EXTRA_COUNTED_REFUNDS, [] ), BaseCalculator::basis( $result->get_campaign(), $ctx ) );
                }

                return $outcome;
            }
        );

        // A limit that refused the whole award is announced too, so support sees the refusal in the activity log.
        if ( Outcome::SKIPPED === $outcome->get_status() ) {
            $skipped = Outcome::skipped( $was_paid ? self::REASON_ALREADY_PAID : $outcome->get_reason(), $result );

            if ( self::REASON_LIMIT_REACHED === $skipped->get_reason() && $skipped->held_back() > 0 ) {
                self::announce_limited( $skipped, $trigger, $ctx );
            }

            return $skipped;
        }

        if ( Outcome::AWARDED !== $outcome->get_status() ) {
            return $outcome;
        }

        $awarded = Outcome::awarded( $outcome->get_entry(), $result );

        if ( $awarded->held_back() > 0 ) {
            self::announce_limited( $awarded, $trigger, $ctx );
        }

        Transaction::after_commit(
            static function () use ( $awarded, $ctx ): void {
                /**
                 * Fires after an award commits, once per ledger row written.
                 *
                 * @param Outcome $awarded Carries the row and the engine Result.
                 * @param Context $ctx
                 */
                do_action( self::AWARDED_ACTION, $awarded, $ctx ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
            }
        );

        return $awarded;
    }

    /** Whether the order is the kind that earns on completion: completed, with a registered customer. */
    public static function is_awardable_order( \WC_Order $order ): bool {
        return OrderStatus::AWARD === $order->get_status() && $order->get_customer_id() > 0;
    }

    /** Whether an awardable order has no earn row, so its points were never awarded; never for one whose refunds left nothing to earn on. */
    public static function is_missing_points( \WC_Order $order, LedgerRepository $ledger ): bool {
        $own_rows = array_filter( $ledger->earn_rows_for_order( (int) $order->get_id() ), static fn( LedgerEntry $row ): bool => null !== $row->get_own_order_id() );

        return self::is_awardable_order( $order ) && [] === $own_rows && ! ErasedAccount::predates_erase( $order ) && ! GuestOrders::never_earns( $order ) && ! Reversal::left_nothing_to_earn( $order );
    }

    /** The gate reason that stops the order's customer earning today (paused, opted out, excluded role), or null. */
    public static function grant_blocked_reason( \WC_Order $order ): ?string {
        return self::gate_reason( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order, Dates::now() ) );
    }

    /** What the order would earn under today's campaigns and settings, for an admin granting missed points: net of its refunds, as an award is. */
    public function suggest_for_order( \WC_Order $order ): Result {
        return $this->preview( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order, Dates::now() ) );
    }

    /** The points a guest's order would earn once an account claims it, gates and today's limit included; 0 when it would earn none. */
    public function estimate_for_guest( \WC_Order $order ): int {
        $result = $this->preview( CampaignTrigger::PURCHASE, ContextFactory::from_order( $order, null, true ) );

        if ( ! $result->is_awarded() ) {
            return 0;
        }

        // 0 is no customer, who has earned nothing: the whole limit is left.
        $left = self::points_left_today( 0 );

        return null === $left ? $result->get_points() : min( $result->get_points(), $left );
    }

    /**
     * Grants an admin-chosen number of points for an order that missed its award, as the order's own earn row:
     * same key as award(), so a second grant or a later award is a duplicate. The figure is what the customer keeps after
     * the refunds made so far; a later refund claws back its own share.
     * Today's gates apply; the award filter does not, and the row carries the admin as actor, which keeps it
     * out of the daily earning count. No campaign: the figure is the admin's, so a refund prorates over every line.
     *
     * @return Outcome awarded, duplicate, or skipped( gate reason ).
     * @throws \InvalidArgumentException When the order is not completed, has no customer, or $points < 1.
     */
    public function grant_for_order( \WC_Order $order, int $points, int $actor_id, string $note ): Outcome {
        $order_id = (int) $order->get_id();
        $user_id  = (int) $order->get_customer_id();

        if ( ! self::is_awardable_order( $order ) || $points < 1 ) {
            throw new \InvalidArgumentException( sprintf( 'YayLoyalty: order %d cannot be granted %d points.', (int) $order_id, (int) $points ) );
        }

        $ctx    = ContextFactory::from_order( $order, Dates::now() );
        $reason = $this->blocked_reason( CampaignTrigger::PURCHASE, $ctx );

        if ( null !== $reason ) {
            return Outcome::skipped( $reason );
        }

        $draft = new LedgerEntry(
            null,
            $user_id,
            $points,
            0,
            LedgerType::EARN,
            LedgerSource::ORDER,
            ReferenceType::ORDER,
            $order_id,
            null,
            null,
            $order_id,
            $note,
            $actor_id > 0 ? $actor_id : null,
            Dates::now(),
            IdempotencyKey::for_earn( $user_id, ReferenceType::ORDER, $order_id, CampaignTrigger::PURCHASE )
        );

        $outcome = Transaction::run(
            function () use ( $draft, $order_id, $ctx ): Outcome {
                $outcome = $this->ledger->earn( $draft );

                if ( Outcome::AWARDED === $outcome->get_status() ) {
                    $this->pending->release_on_award( $order_id );
                    $this->pending->mark_awarded( $order_id, $outcome->get_entry(), (array) $ctx->get_extra( Context::EXTRA_COUNTED_REFUNDS, [] ) );
                }

                return $outcome;
            }
        );

        if ( Outcome::AWARDED === $outcome->get_status() ) {
            $actor = get_userdata( $actor_id );
            $name  = $actor ? $actor->display_name : '-';

            Transaction::after_commit(
                static function () use ( $order, $points, $name, $note ): void {
                    /* translators: 1: points in the store's format, as "1.250 Points", 2: admin's display name, 3: the admin's reason */
                    $order->add_order_note( sprintf( __( '%1$s granted manually by %2$s: %3$s', 'yayloyalty' ), SettingsHelper::points_text( $points ), $name, $note ) );
                }
            );
        }

        return $outcome;
    }

    /**
     * Writes one campaign-less EARN row of $points for the context's user, keyed to the reference, with the context's
     * order id so a refund of that order claws it back. The gates apply; the award filter and pending points do not.
     * Internal seam, not a public API.
     *
     * @return Outcome awarded, duplicate, or skipped( gate reason ).
     * @throws \InvalidArgumentException When the context has no user or $points < 1.
     * @throws \YayLoyalty\Database\QueryException When a write other than a duplicate fails (rolled back).
     */
    public function award_flat( string $trigger, Context $ctx, int $points, string $source, string $reference_type, int $reference_id ): Outcome {
        $user_id = (int) $ctx->get_user_id();

        if ( $user_id < 1 || $points < 1 ) {
            throw new \InvalidArgumentException( sprintf( 'YayLoyalty: user %d cannot be awarded %d flat points.', (int) $user_id, (int) $points ) );
        }

        $reason = $this->blocked_reason( $trigger, $ctx );

        if ( null !== $reason ) {
            return Outcome::skipped( $reason );
        }

        $draft = new LedgerEntry(
            null,
            $user_id,
            $points,
            0,
            LedgerType::EARN,
            $source,
            $reference_type,
            $reference_id,
            null,
            null,
            $ctx->get_order_id(),
            null,
            null,
            Dates::now(),
            IdempotencyKey::for_earn( $user_id, $reference_type, $reference_id, $trigger )
        );

        return Transaction::run( fn(): Outcome => $this->ledger->earn( $draft ) );
    }

    /**
     * Awards the points of one automation step, once. The step's row is looked up before the gates, so a retry
     * answers with the first award even after the customer opted out or the program was paused.
     *
     * @param int $reference_id The step's id, the same on every retry and replay.
     * @return Outcome awarded, duplicate, or skipped( gate reason ).
     * @throws \InvalidArgumentException When the user or reference id is not positive, or $points < 1.
     * @throws \YayLoyalty\Database\QueryException When a write other than a duplicate fails (rolled back).
     */
    public function award_automation( int $user_id, int $points, int $reference_id ): Outcome {
        $existing = $this->ledger->find_by_key( IdempotencyKey::for_automation( $user_id, $reference_id ) );

        if ( null !== $existing ) {
            return Outcome::duplicate( $existing );
        }

        return $this->award_flat(
            IdempotencyKey::AUTOMATION,
            ContextFactory::from_user( $user_id, Dates::now() ),
            $points,
            LedgerSource::AUTOMATION,
            ReferenceType::AUTOMATION,
            $reference_id
        );
    }

    /** Announces, after commit, an award an earning limit cut: awarded below its evaluation, or skipped( REASON_LIMIT_REACHED ). */
    private static function announce_limited( Outcome $outcome, string $trigger, Context $ctx ): void {
        Transaction::after_commit(
            static function () use ( $outcome, $trigger, $ctx ): void {
                /**
                 * Fires once an earning limit's cut is final, for the activity log.
                 * Internal seam, not a public API.
                 *
                 * @param Outcome $outcome awarded with its entry below get_evaluation(), or skipped( REASON_LIMIT_REACHED ).
                 * @param string  $trigger CampaignTrigger value.
                 * @param Context $ctx
                 */
                do_action( self::LIMITED_ACTION, $outcome, $trigger, $ctx ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
            }
        );
    }

    /**
     * The points to write for an awarded Result: what `yayloyalty_award_points`
     * answers, clamped to [0, evaluated]. A subscriber may lower the award,
     * never raise it; a non-numeric or negative answer counts as 0. Called by
     * LedgerService::earn() under the customer's row lock.
     */
    private function filtered_points( Result $result, string $trigger, Context $ctx ): int {
        $evaluated = $result->get_points();

        /**
         * The points about to be written for one award. Internal seam, not a public API.
         * Return fewer to hold some back, 0 to skip the award; more is ignored.
         * Runs inside the award transaction under the customer's row lock: keep it fast, never write.
         *
         * @param int     $points  The evaluated points.
         * @param string  $trigger CampaignTrigger value being awarded.
         * @param Context $ctx
         */
        $filtered = apply_filters( self::AWARD_POINTS_FILTER, $evaluated, $trigger, $ctx ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.

        return max( 0, min( $evaluated, is_numeric( $filtered ) ? (int) $filtered : 0 ) );
    }

    /**
     * The EARN row an awarded Result becomes. Precondition: $result is
     * awarded and $ctx has a user. Postcondition: type EARN, points and
     * source/reference/campaign from the Result (earn() may lower the points), order_id from the Context,
     * balance_after 0 (computed under the lock), actor_id null (a customer
     * is not an actor), created_at = Dates::now() (the write time; the
     * event time lives on the Context and in the key's reference), and
     * idempotency_key = IdempotencyKey::for_earn( user_id,
     * reference_type, reference_id, $qualifier ), and tier_id/tier_multiplier from the Result's
     * multiplier, null when it is neutral.
     */
    private function draft_from( Result $result, Context $ctx, string $qualifier ): LedgerEntry {
        $user_id        = (int) $ctx->get_user_id();
        $reference_type = (string) $result->get_reference_type();
        $reference_id   = (int) $result->get_reference_id();
        $campaign       = $result->get_campaign();
        $multiplier     = $result->get_multiplier();
        $multiplied     = ! $multiplier->is_neutral();

        return new LedgerEntry(
            null,
            $user_id,
            $result->get_points(),
            0,
            LedgerType::EARN,
            (string) $result->get_source(),
            $reference_type,
            $reference_id,
            $campaign ? $campaign->get_id() : null,
            null,
            $ctx->get_order_id(),
            null,
            null,
            Dates::now(),
            IdempotencyKey::for_earn( $user_id, $reference_type, $reference_id, $qualifier ),
            null,
            $multiplied ? $multiplier->get_tier_id() : null,
            $multiplied ? $multiplier->get_factor() : null
        );
    }

    /** The gate chain: gates run in order and the first reason stops the rest. */
    private function blocked_reason( string $trigger, Context $ctx ): ?string {
        return self::first_reason( $this->gates, $trigger, $ctx );
    }

    /**
     * @param Gate[] $gates
     */
    private static function first_reason( array $gates, string $trigger, Context $ctx ): ?string {
        foreach ( $gates as $gate ) {
            $reason = $gate->check( $trigger, $ctx );

            if ( null !== $reason && '' !== $reason ) {
                return $reason;
            }
        }

        return null;
    }
}
