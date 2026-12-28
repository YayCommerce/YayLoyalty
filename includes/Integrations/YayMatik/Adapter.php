<?php
namespace YayLoyalty\Integrations\YayMatik;

use YayLoyalty\Engine\Admin\OrderMissingPoints;
use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\Outcome;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Customer;
use YayLoyalty\Repositories\CustomerReader;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Utils\Dates;
use YayLoyalty\Utils\Log;
use YayLoyalty\YayLoyalty;

defined( 'ABSPATH' ) || exit;

/** Answers YayMatik's callbacks from YayLoyalty's own data. */
final class Adapter {

    /** @var CustomerReader */
    private $customers;

    /** @var callable */
    private $award;

    /** @var bool */
    private $is_pro;

    /** @var callable */
    private $birthday_live;

    /**
     * @param CustomerReader|null $customers     Default: the customers table.
     * @param callable|null       $award         fn( int $user_id, int $points, int $reference_id ): Outcome. Default: EarningService::award_automation().
     * @param bool|null           $is_pro        Default: this build's edition.
     * @param callable|null       $birthday_live fn(): bool, whether a birthday campaign is live now. Default: the campaigns table.
     */
    public function __construct( ?CustomerReader $customers = null, ?callable $award = null, ?bool $is_pro = null, ?callable $birthday_live = null ) {
        $this->customers     = $customers ?? new CustomerRepository();
        $this->is_pro        = $is_pro ?? YayLoyalty::is_pro();
        $this->birthday_live = $birthday_live ?? static function (): bool {
            return [] !== ( new CampaignRepository() )->live_for_trigger( CampaignTrigger::BIRTHDAY, Dates::now() );
        };
        // Built when a step runs: build() applies the earning gates, which Pro attaches after this is constructed.
        $this->award = $award ?? static function ( int $user_id, int $points, int $reference_id ): Outcome {
            return EarningService::build()->award_automation( $user_id, $points, $reference_id );
        };
    }

    /** @return array<int|string, string> Live tier id => name, lowest first. */
    public function tier_options(): array {
        $options = [];

        foreach ( ( new TierRepository() )->live() as $tier ) {
            $options[ (string) $tier->get_id() ] = $tier->get_name();
        }

        return $options;
    }

    /**
     * @param \YayMatik\Extension\CustomerView $customer
     */
    public function customer_points( $customer ): int {
        $row = $this->row( $customer );

        return null === $row ? 0 : $row->get_balance();
    }

    /**
     * @param \YayMatik\Extension\CustomerView $customer
     * @return string The tier's id, or '' for none.
     */
    public function customer_tier( $customer ): string {
        if ( ! $this->is_pro || ! self::tiers_enabled() ) {
            return '';
        }

        $row = $this->row( $customer );

        return null === $row ? '' : (string) $row->get_tier_id();
    }

    /** Why the tier trigger can't run on this site, or ''. */
    public function tier_setup_issue(): string {
        if ( ! $this->is_pro ) {
            return __( 'Needs YayLoyalty PRO with tiers turned on.', 'yayloyalty' );
        }

        return self::tiers_enabled() ? '' : __( 'Turn on tiers in YayLoyalty to use this trigger.', 'yayloyalty' );
    }

    /** Why "Customer got birthday points" can't run, or '' when it can: birthday points are a PRO campaign. */
    public function birthday_setup_issue(): string {
        if ( ! $this->is_pro ) {
            return __( 'Needs YayLoyalty PRO with a birthday points campaign.', 'yayloyalty' );
        }

        if ( ! ProgramGate::program_enabled() ) {
            return __( 'Turn on the loyalty program in YayLoyalty to use this trigger.', 'yayloyalty' );
        }

        return ( $this->birthday_live )() ? '' : __( 'Turn on a birthday points campaign in YayLoyalty to use this trigger.', 'yayloyalty' );
    }

    /** Whether this build is PRO, for what only PRO sends. */
    public function is_pro(): bool {
        return $this->is_pro;
    }

    /** @return array<string, string> The sources that start "Customer earned points" => what the merchant reads; birthday, referral and a workflow's award start their own. */
    public function source_options(): array {
        return [
            LedgerSource::ORDER     => __( 'Order', 'yayloyalty' ),
            LedgerSource::SIGNUP    => __( 'Sign-up', 'yayloyalty' ),
            LedgerSource::REVIEW    => __( 'Product review', 'yayloyalty' ),
            LedgerSource::SOCIAL    => __( 'Social action', 'yayloyalty' ),
            LedgerSource::MILESTONE => __( 'Milestone', 'yayloyalty' ),
            LedgerSource::RENEWAL   => __( 'Subscription renewal', 'yayloyalty' ),
        ];
    }

    /** Why the referral triggers can't run on this site, or ''. */
    public function referral_setup_issue(): string {
        if ( ! $this->is_pro ) {
            return __( 'Needs YayLoyalty PRO with the referral program turned on.', 'yayloyalty' );
        }

        if ( ! ProgramGate::program_enabled() ) {
            return __( 'Turn on the loyalty program in YayLoyalty to use this trigger.', 'yayloyalty' );
        }

        return true === apply_filters( 'yayloyalty_referral_program_live', false ) ? '' : __( 'Turn on the referral program in YayLoyalty to use this trigger.', 'yayloyalty' );
    }

    /**
     * @param array                    $config
     * @param \YayMatik\Extension\Step $step
     * @return mixed What the step's done(), skip() or fail() returned.
     */
    public function award_points( array $config, $step ) {
        $user = $step->user();

        if ( ! $user ) {
            return $step->skip( __( 'Guests can’t collect points.', 'yayloyalty' ) );
        }

        if ( $step->is_test() ) {
            return $step->skip( __( 'A test gives no points.', 'yayloyalty' ) );
        }

        $key = $step->key();

        if ( '' === $key ) {
            return $step->skip( __( 'Points are awarded only inside a workflow run.', 'yayloyalty' ) );
        }

        try {
            $outcome = ( $this->award )( (int) $user->ID, (int) ( $config['points'] ?? 0 ), self::reference_id( $key ) );
        } catch ( \Throwable $e ) {
            Log::error( 'YayMatik', sprintf( 'award failed for user #%d: %s', $user->ID, $e->getMessage() ) );

            return $step->fail( __( 'The points couldn’t be awarded. See the WooCommerce logs.', 'yayloyalty' ) );
        }

        $entry = $outcome->get_entry();

        if ( null === $entry ) {
            return $step->skip( self::skip_text( $outcome->get_reason() ) );
        }

        return $step->done(
            [
                'points_added' => $entry->get_points(),
                'balance'      => $entry->get_balance_after(),
            ]
        );
    }

    /** A positive 53-bit id for a step key, so it is exact in the admin's JavaScript too. */
    private static function reference_id( string $key ): int {
        return max( 1, hexdec( substr( hash( 'sha256', $key ), 0, 14 ) ) >> 3 );
    }

    private static function skip_text( string $reason ): string {
        $label = OrderMissingPoints::reason_label( $reason );

        return $label === $reason ? __( 'The customer can’t earn points right now.', 'yayloyalty' ) : $label;
    }

    private static function tiers_enabled(): bool {
        return true === ( SettingsHelper::get_settings()['tiers_enabled'] ?? false );
    }

    /**
     * @param \YayMatik\Extension\CustomerView $customer
     */
    private function row( $customer ): ?Customer {
        $user_id = (int) $customer->user_id();

        return $user_id > 0 ? $this->customers->find_by_user_id( $user_id ) : null;
    }
}
