<?php
namespace YayLoyalty\Pro\Privacy;

use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Pro\Storefront\ReferralAccountText;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Pro's part of a privacy request: the referrals move with an erased record, and the export adds tier,
 * birthday, referral code and referrals. Referrals list status and date only, never the other person.
 */
final class PrivacyReferrals {

    /** @var ReferralRepository */
    private $referrals;

    /** @var CustomerRepository */
    private $customers;

    public function __construct( ReferralRepository $referrals, CustomerRepository $customers ) {
        $this->referrals = $referrals;
        $this->customers = $customers;
    }

    public function register(): void {
        add_action( 'yayloyalty_customer_detached', [ $this, 'on_detached' ], 10, 2 );
        add_filter( 'yayloyalty_privacy_export_fields', [ $this, 'export_fields' ], 10, 2 );
    }

    /**
     * Runs inside the erase's transaction: a failed write rolls the whole erase back.
     *
     * @param int $user_id
     * @param int $anonymous_id
     */
    public function on_detached( $user_id, $anonymous_id ): void {
        $this->referrals->detach_user( (int) $user_id, (int) $anonymous_id );
    }

    /**
     * @param array<string, string> $fields
     * @param int                   $user_id
     * @return array<string, string>
     */
    public function export_fields( $fields, $user_id ): array {
        $fields   = (array) $fields;
        $user_id  = (int) $user_id;
        $customer = $this->customers->find_by_user_id( $user_id );

        if ( null === $customer ) {
            return $fields;
        }

        $tier_id  = $customer->get_tier_id();
        $month    = $customer->get_birthday_month();
        $day      = $customer->get_birthday_day();
        $referred = [];

        foreach ( $this->referrals->for_advocate( $user_id ) as $referral ) {
            $referred[] = sprintf( '%s (%s)', ReferralAccountText::status( $referral->to_array() ), Dates::to_site_date( $referral->get_created_at() ) );
        }

        $fields[ __( 'VIP tier', 'yayloyalty' ) ]             = null === $tier_id ? '' : ( ( new TierRepository() )->names_by_id( [ $tier_id ] )[ $tier_id ] ?? '' );
        $fields[ __( 'Birthday', 'yayloyalty' ) ]             = null === $month || null === $day ? '' : sprintf( '%02d-%02d', $month, $day );
        $fields[ __( 'Referral code', 'yayloyalty' ) ]        = (string) $this->customers->find_referral_code( $user_id );
        $fields[ __( 'Friends referred', 'yayloyalty' ) ]     = implode( ', ', $referred );
        $fields[ __( 'Referred by a friend', 'yayloyalty' ) ] = null === $this->referrals->find_by_friend( $user_id ) ? __( 'No', 'yayloyalty' ) : __( 'Yes', 'yayloyalty' );

        return $fields;
    }
}
