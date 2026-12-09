<?php
namespace YayLoyalty\Pro\Licence;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Listeners\OrderListener;
use YayLoyalty\Engine\Emails\EmailQueue;
use YayLoyalty\Engine\Expiry\ExpiryRunner;
use YayLoyalty\Enums\OrderStatus;
use YayLoyalty\Pro\Referrals\ReferralRunner;
use YayLoyalty\Pro\Services\TierRunner;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Finishes, once a pause closes, what started before it: orders placed before the pause that completed during it
 * earn, then tier reviews, expiry reminders, due referral payouts and held emails run.
 */
final class ResumeJob {

    /** Args: the pause's start (UTC MySQL datetime) and the page of orders to award. */
    public const RUN_ACTION = 'yayloyalty_pro_resume_run';

    /** Each catch-up's next page, keyed by its pause's start, until its last page: deactivation unschedules the group, and init queues them again. */
    public const PENDING_OPTION = 'yayloyalty_pro_resume_pending';

    public static function register(): void {
        add_action( PauseLog::RESUMED_ACTION, [ self::class, 'queue' ] );
        add_action( self::RUN_ACTION, [ self::class, 'run' ], 10, 2 );
        add_action( 'init', [ self::class, 'requeue' ] );
    }

    public static function queue( string $from ): void {
        self::queue_page( $from, 1 );
    }

    /** Queues each pending run again when nothing has it queued. */
    public static function requeue(): void {
        if ( ! function_exists( 'as_has_scheduled_action' ) ) {
            return;
        }

        foreach ( self::pending() as $from => $page ) {
            $args = [ (string) $from, (int) $page ];

            if ( ! as_has_scheduled_action( self::RUN_ACTION, $args ) ) {
                as_enqueue_async_action( self::RUN_ACTION, $args, ExpiryRunner::GROUP );
            }
        }
    }

    /**
     * Awards one page of the orders created before $from and completed since, then queues the next page, or
     * the follow-up runs after the last. Paging holds because an award doesn't change an order's completion date.
     *
     * @param mixed $from Stored argument.
     * @param mixed $page Stored argument.
     */
    public static function run( $from, $page = 1 ): void {
        $start  = (string) $from;
        $from   = Dates::to_timestamp( $start );
        $page   = max( 1, (int) $page );
        $ledger = new LedgerRepository();
        $orders = (array) wc_get_orders(
            [
                'status'         => [ OrderStatus::AWARD ],
                'date_created'   => '<' . $from,
                'date_completed' => '>=' . $from,
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'limit'          => ExpiryRunner::BATCH_SIZE,
                'paged'          => $page,
            ]
        );

        foreach ( $orders as $order ) {
            if ( $order instanceof \WC_Order && EarningService::is_missing_points( $order, $ledger ) ) {
                /** Documented on OrderListener::AWARD_ACTION. */
                do_action( OrderListener::AWARD_ACTION, $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
            }
        }

        if ( count( $orders ) === ExpiryRunner::BATCH_SIZE ) {
            self::queue_page( $start, $page + 1 );

            return;
        }

        $pending = self::pending();
        unset( $pending[ $start ] );
        self::save_pending( $pending );
        TierRunner::queue_now();
        ExpiryRunner::queue_now();
        as_enqueue_async_action( ReferralRunner::RUN_ACTION, [], ExpiryRunner::GROUP );
        EmailQueue::release();
    }

    private static function queue_page( string $from, int $page ): void {
        $pending          = self::pending();
        $pending[ $from ] = $page;
        self::save_pending( $pending );

        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( self::RUN_ACTION, [ $from, $page ], ExpiryRunner::GROUP );
        }
    }

    /** @return array<string, int> */
    private static function pending(): array {
        $stored  = get_option( self::PENDING_OPTION, [] );
        $pending = [];

        foreach ( is_array( $stored ) ? $stored : [] as $from => $page ) {
            if ( Dates::is_valid( (string) $from ) ) {
                $pending[ (string) $from ] = max( 1, (int) $page );
            }
        }

        return $pending;
    }

    /** @param array<string, int> $pending */
    private static function save_pending( array $pending ): void {
        if ( [] === $pending ) {
            delete_option( self::PENDING_OPTION );

            return;
        }

        update_option( self::PENDING_OPTION, $pending, false );
    }
}
