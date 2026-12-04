<?php
namespace YayLoyalty\Engine\Privacy;

use YayLoyalty\Database\QueryException;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerMetaRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Services\Dashboard\DashboardCache;
use YayLoyalty\Services\LedgerService;
use YayLoyalty\Utils\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Tools › Erase Personal Data: detaches the loyalty record of the account with that email, and of any
 * deleted account whose snapshot kept it. One page: every move is a set-based UPDATE.
 */
final class PersonalDataEraser {

    private const ID = 'yayloyalty';

    /**
     * @param array<string, array<string, mixed>> $erasers
     * @return array<string, array<string, mixed>>
     */
    public static function add( $erasers ): array {
        $erasers             = (array) $erasers;
        $erasers[ self::ID ] = [
            'eraser_friendly_name' => __( 'Loyalty points', 'yayloyalty' ),
            'callback'             => [ self::class, 'erase' ],
        ];

        return $erasers;
    }

    /**
     * @param string $email_address
     * @param int    $page
     * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
     */
    public static function erase( $email_address, $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page; one page erases everything.
        $removed  = false;
        $messages = [];

        $service = new LedgerService( new LedgerRepository(), new CustomerRepository(), new CampaignRepository() );

        foreach ( self::user_ids_for( (string) $email_address ) as $user_id ) {
            try {
                if ( null === self::detach( $service, $user_id ) ) {
                    continue;
                }
            } catch ( \Throwable $e ) {
                Log::error( 'PersonalDataEraser', 'user #' . $user_id . ': ' . $e->getMessage() );
                $messages[] = __( 'Some loyalty data could not be erased. Please try again.', 'yayloyalty' );
                continue;
            }

            $removed = true;

            if ( false !== get_userdata( $user_id ) ) {
                ErasedAccount::mark( $user_id );
            }
        }

        if ( $removed ) {
            DashboardCache::flush();
        }

        return [
            'items_removed'  => $removed,
            'items_retained' => [] !== $messages,
            'messages'       => $messages,
            'done'           => true,
        ];
    }

    /**
     * Retries once: two concurrent first erases both read no anonymous id, and InnoDB rolls one back as a deadlock.
     *
     * @throws QueryException When the second attempt fails too.
     */
    private static function detach( LedgerService $service, int $user_id ): ?int {
        try {
            return $service->detach_customer( $user_id );
        } catch ( QueryException $e ) {
            return $service->detach_customer( $user_id );
        }
    }

    /**
     * The account with this email, then every deleted account whose snapshot kept it.
     *
     * @return int[]
     */
    public static function user_ids_for( string $email ): array {
        $user     = '' !== $email ? get_user_by( 'email', $email ) : false;
        $user_ids = $user ? [ (int) $user->ID ] : [];

        return array_values( array_unique( array_merge( $user_ids, ( new CustomerMetaRepository() )->user_ids_by_deleted_email( $email ) ) ) );
    }
}
