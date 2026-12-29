<?php
namespace YayLoyalty\Engine\Earning;

use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerType;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Enums\RewardType;

defined( 'ABSPATH' ) || exit;

/**
 * The string behind the ledger's UNIQUE guard, shared by earning and redemption, e.g.
 * "earn:7:order:1234:purchase" or "redeem:7:redemption:88:flexible_discount".
 * It holds the user, because a referral order pays two people. It holds a qualifier, because one
 * reference may move points once per trigger (earn), or once per reward type or per reward (redeem:
 * "redeem:7:order:1234:reward_5"), or once per import file ("adjust:7:import:<import id>:import"). Nothing else goes in,
 * so a second hook, a status bounce or a retry composes the same key and collides on the index.
 */
final class IdempotencyKey {

    /** Matches ledger.idempotency_key varchar(96): the longest, a reward qualifier with three BIGINT ids, is 94. */
    public const MAX_LENGTH = 96;

    /** The qualifier of a tier's one-time entry bonus: an earn row referencing that tier. Not a CampaignTrigger. */
    public const TIER_BONUS = 'tier_bonus';

    /** The qualifier of a workflow's award: an earn row referencing that automation step. Not a CampaignTrigger. */
    public const AUTOMATION = 'automation';

    private const SEPARATOR = ':';

    private const IMPORT_QUALIFIER = 'import';

    /** A milestone step's earn qualifier: `ms_{campaign id}_{step}`. */
    private const MILESTONE_PATTERN = '/^ms_([1-9][0-9]*)_([1-9][0-9]*)$/D';

    /** The number a later row's qualifier ends with: `_{n}`, from 2. */
    private const AGAIN = '_([2-9]|[1-9][0-9]+)';

    /** A review's earn qualifier after its first: `review_{n}`. */
    private const REVIEW_AGAIN_PATTERN = '/^review' . self::AGAIN . '$/D';

    /**
     * @param string $type           A LedgerType constant.
     * @param int    $user_id        Whose balance moves.
     * @param string $reference_type A ReferenceType constant.
     * @param int    $reference_id   The id in that namespace (order id, comment id, user id, year, redemption id).
     * @param string $qualifier      A CampaignTrigger for earn/refund_earn rows, TIER_BONUS for an earn row referencing a tier, a milestone_qualifier(), a next_review_qualifier(), or AUTOMATION for an earn row referencing an automation step; a RewardType, or `reward_{id}` for one reward's row, for redeem/refund_redeem rows, either numbered by nth_redeem_qualifier(); the UTC `Ymd` run day for expire rows; and `import` for an imported row's adjust key. Any build's, so a Pro value still composes after a downgrade.
     * @throws \InvalidArgumentException When any part is outside its vocabulary or an id is not positive.
     */
    public static function compose( string $type, int $user_id, string $reference_type, int $reference_id, string $qualifier ): string {
        LedgerType::assert( $type );

        if ( $user_id < 1 ) {
            throw new \InvalidArgumentException( 'YayLoyalty: an idempotency key needs a positive user id.' );
        }

        if ( null === ReferenceType::assert( $reference_type ) ) {
            throw new \InvalidArgumentException( 'YayLoyalty: an idempotency key needs a reference type.' );
        }

        if ( $reference_id < 1 ) {
            throw new \InvalidArgumentException( 'YayLoyalty: an idempotency key needs a positive reference id.' );
        }

        if ( ReferenceType::AUTOMATION === $reference_type && ( LedgerType::EARN !== $type || self::AUTOMATION !== $qualifier ) ) {
            throw new \InvalidArgumentException( esc_html( sprintf( 'YayLoyalty: an automation reference needs an earn key with the "%s" qualifier.', self::AUTOMATION ) ) );
        }

        $is_redeem = in_array( $type, [ LedgerType::REDEEM, LedgerType::REFUND_REDEEM ], true );

        if ( LedgerType::ADJUST === $type && ReferenceType::IMPORT === $reference_type ) {
            if ( self::IMPORT_QUALIFIER !== $qualifier ) {
                throw new \InvalidArgumentException( esc_html( sprintf( 'YayLoyalty: an import key needs the "%s" qualifier, not "%s".', self::IMPORT_QUALIFIER, $qualifier ) ) );
            }
        } elseif ( LedgerType::EXPIRE === $type ) {
            if ( 1 !== preg_match( '/^\d{8}$/', $qualifier ) ) {
                throw new \InvalidArgumentException( esc_html( sprintf( 'YayLoyalty: an expire key needs a Ymd day, not "%s".', $qualifier ) ) );
            }
        } elseif ( $is_redeem ? ! self::is_redeem_qualifier( $qualifier ) : ! self::is_earn_qualifier( $type, $reference_type, $qualifier ) ) {
            throw new \InvalidArgumentException( esc_html( sprintf( 'YayLoyalty: unknown %s "%s".', $is_redeem ? 'reward type' : 'campaign trigger', $qualifier ) ) );
        }

        $key = implode( self::SEPARATOR, [ $type, (string) $user_id, $reference_type, (string) $reference_id, $qualifier ] );

        if ( strlen( $key ) > self::MAX_LENGTH ) {
            throw new \InvalidArgumentException( 'YayLoyalty: idempotency key exceeds the column width.' );
        }

        return $key;
    }

    /** A CampaignTrigger, a milestone_qualifier(), a next_review_qualifier(), TIER_BONUS on an earn row referencing a tier, or AUTOMATION on one referencing an automation step. */
    private static function is_earn_qualifier( string $type, string $reference_type, string $qualifier ): bool {
        if ( self::TIER_BONUS === $qualifier ) {
            return LedgerType::EARN === $type && ReferenceType::TIER === $reference_type;
        }

        if ( self::AUTOMATION === $qualifier ) {
            return LedgerType::EARN === $type && ReferenceType::AUTOMATION === $reference_type;
        }

        if ( null !== self::parse_milestone( $qualifier ) || 1 === preg_match( self::REVIEW_AGAIN_PATTERN, $qualifier ) ) {
            return true;
        }

        return CampaignTrigger::is_known( $qualifier );
    }

    /** A RewardType, or `reward_` followed by a positive reward id; either numbered by nth_redeem_qualifier(). */
    private static function is_redeem_qualifier( string $qualifier ): bool {
        return RewardType::is_known( (string) preg_replace( '/' . self::AGAIN . '$/D', '', $qualifier ) )
            || 1 === preg_match( '/^reward_[1-9][0-9]*(' . self::AGAIN . ')?$/D', $qualifier );
    }

    /** The redeem qualifier of a redemption's $n-th row of one type, once its plain keys are taken: `reward_5_2`, from 2. */
    public static function nth_redeem_qualifier( string $qualifier, int $n ): string {
        return $qualifier . '_' . max( 2, $n );
    }

    /**
     * An award's key: one per user, reference and trigger.
     *
     * @throws \InvalidArgumentException As compose().
     */
    public static function for_earn( int $user_id, string $reference_type, int $reference_id, string $trigger ): string {
        return self::compose( LedgerType::EARN, $user_id, $reference_type, $reference_id, $trigger );
    }

    /** One milestone campaign step's earn qualifier, so an order can pay several steps and campaigns of one trigger. */
    public static function milestone_qualifier( int $campaign_id, int $step ): string {
        return 'ms_' . $campaign_id . '_' . $step;
    }

    /** The earn qualifier of a review approved again: `review_2` after `review`, then `review_3`. */
    public static function next_review_qualifier( string $qualifier ): string {
        return CampaignTrigger::REVIEW . '_' . ( max( 1, (int) substr( $qualifier, strlen( CampaignTrigger::REVIEW ) + 1 ) ) + 1 );
    }

    /** Whether $key is of a review approved again, whose row gives back points it already earned. */
    public static function is_review_again( string $key ): bool {
        return 1 === preg_match( self::REVIEW_AGAIN_PATTERN, explode( self::SEPARATOR, $key )[4] ?? '' );
    }

    /**
     * The campaign and step a milestone qualifier names, or null for any other qualifier.
     *
     * @return array{campaign_id: int, step: int}|null
     */
    public static function parse_milestone( string $qualifier ): ?array {
        if ( 1 !== preg_match( self::MILESTONE_PATTERN, $qualifier, $matches ) ) {
            return null;
        }

        return [
            'campaign_id' => (int) $matches[1],
            'step'        => (int) $matches[2],
        ];
    }

    /**
     * A workflow award's key: one per user per automation step.
     *
     * @throws \InvalidArgumentException As compose().
     */
    public static function for_automation( int $user_id, int $reference_id ): string {
        return self::for_earn( $user_id, ReferenceType::AUTOMATION, $reference_id, self::AUTOMATION );
    }

    /**
     * An imported row's key: one per user per import file.
     *
     * @throws \InvalidArgumentException As compose().
     */
    public static function for_import( int $user_id, int $import_id ): string {
        return self::compose( LedgerType::ADJUST, $user_id, ReferenceType::IMPORT, $import_id, self::IMPORT_QUALIFIER );
    }

    /**
     * A bulk run's adjustment key: one per user per run.
     *
     * @throws \InvalidArgumentException When an id is not positive.
     */
    public static function for_adjust_run( int $user_id, int $run_id ): string {
        if ( $user_id < 1 || $run_id < 1 ) {
            throw new \InvalidArgumentException( 'YayLoyalty: a bulk run key needs a positive user id and run id.' );
        }

        // `adjust` even for a balance-only row, so a retry with another lifetime choice still collides.
        return implode( self::SEPARATOR, [ LedgerType::ADJUST, (string) $user_id, 'run', (string) $run_id, 'bulk' ] );
    }

    /**
     * What an order's earn key claims without its customer, as "order:1234:purchase", for the ledger's order_claim column.
     * Null for any other key.
     */
    public static function order_claim_of( ?string $key ): ?string {
        $parts = explode( self::SEPARATOR, (string) $key );

        if ( 5 !== count( $parts ) || LedgerType::EARN !== $parts[0] || ReferenceType::ORDER !== $parts[2] ) {
            return null;
        }

        return implode( self::SEPARATOR, array_slice( $parts, 2 ) );
    }

    /**
     * The qualifier compose() put last: the trigger of an earn key, so a
     * reversal of that earn composes its own key with the same qualifier.
     *
     * @throws \InvalidArgumentException When $key does not have compose()'s five parts.
     */
    public static function qualifier_of( string $key ): string {
        $parts = explode( self::SEPARATOR, $key );

        if ( 5 !== count( $parts ) || '' === $parts[4] ) {
            throw new \InvalidArgumentException( esc_html( sprintf( 'YayLoyalty: "%s" is not an idempotency key.', $key ) ) );
        }

        return $parts[4];
    }
}
