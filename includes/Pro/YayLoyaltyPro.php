<?php
namespace YayLoyalty\Pro;

use YayLoyalty\Engine\Earning\EarningService;
use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Points\PointsEngine;
use YayLoyalty\Engine\Points\Triggers\Registry as TriggerRegistry;
use YayLoyalty\Engine\Rewards\Handlers\Registry;
use YayLoyalty\Enums\CampaignTrigger;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Pro\Birthday\BirthdayEarnRow;
use YayLoyalty\Pro\Birthday\BirthdayFields;
use YayLoyalty\Pro\Birthday\BirthdayHandler;
use YayLoyalty\Pro\Birthday\BirthdayRunner;
use YayLoyalty\Pro\Controllers\CampaignPerformanceRestController;
use YayLoyalty\Pro\Controllers\CampaignPreviewRestController;
use YayLoyalty\Pro\Controllers\CustomerReferralsRestController;
use YayLoyalty\Pro\Controllers\CustomerTierRestController;
use YayLoyalty\Pro\Controllers\CustomerSegmentsRestController;
use YayLoyalty\Pro\Controllers\DashboardProRestController;
use YayLoyalty\Pro\Controllers\ReferralSettingsRestController;
use YayLoyalty\Pro\Controllers\ReferralsRestController;
use YayLoyalty\Pro\Controllers\StoreLedgerRestController;
use YayLoyalty\Pro\Controllers\TiersRestController;
use YayLoyalty\Pro\Database\ProInstaller;
use YayLoyalty\Pro\Emails\ProEmails;
use YayLoyalty\Pro\Helpers\CustomerSegmentsHelper;
use YayLoyalty\Pro\Integrations\YayMail\ProYayMail;
use YayLoyalty\Pro\Licence\PauseGate;
use YayLoyalty\Pro\Licence\PauseLog;
use YayLoyalty\Pro\Licence\PauseNotice;
use YayLoyalty\Pro\Licence\ResumeJob;
use YayLoyalty\Pro\Milestones\MilestoneAwards;
use YayLoyalty\Pro\Milestones\MilestoneEarnRow;
use YayLoyalty\Pro\Milestones\MilestoneHandler;
use YayLoyalty\Pro\Milestones\MilestoneReconcile;
use YayLoyalty\Pro\Privacy\PrivacyReferrals;
use YayLoyalty\Pro\Referrals\ReferralAttribution;
use YayLoyalty\Pro\Referrals\ReferralCartSync;
use YayLoyalty\Pro\Referrals\ReferralCodeAssigner;
use YayLoyalty\Pro\Referrals\ReferralCoupon;
use YayLoyalty\Pro\Referrals\ReferralEarnRow;
use YayLoyalty\Pro\Referrals\ReferralLifecycle;
use YayLoyalty\Pro\Referrals\ReferralPayGuard;
use YayLoyalty\Pro\Referrals\ReferralPayout;
use YayLoyalty\Pro\Referrals\ReferralRunner;
use YayLoyalty\Pro\Referrals\ReferralUnpaidNotice;
use YayLoyalty\Pro\Renewals\RenewalHandler;
use YayLoyalty\Pro\Renewals\RenewalTriggers;
use YayLoyalty\Pro\Repositories\CampaignPerformanceRepository;
use YayLoyalty\Pro\Repositories\CampaignPointsRepository;
use YayLoyalty\Pro\Repositories\ReferralListRepository;
use YayLoyalty\Pro\Repositories\ReferralRepository;
use YayLoyalty\Pro\Repositories\StoreLedgerRepository;
use YayLoyalty\Pro\Services\ConditionsEvaluator;
use YayLoyalty\Pro\Services\DailyEarningLimit;
use YayLoyalty\Pro\Services\DiscountRewardHandler;
use YayLoyalty\Pro\Services\FreeProductRewardHandler;
use YayLoyalty\Pro\Services\FreeShippingRewardHandler;
use YayLoyalty\Pro\Services\OrderTierSnapshot;
use YayLoyalty\Pro\Services\RewardConditionsEvaluator;
use YayLoyalty\Pro\Services\RewardTierCondition;
use YayLoyalty\Pro\Services\TierLedgerListener;
use YayLoyalty\Pro\Services\TierMultiplier;
use YayLoyalty\Pro\Services\TierRunner;
use YayLoyalty\Pro\Social\SocialClaim;
use YayLoyalty\Pro\Social\SocialEarnRow;
use YayLoyalty\Pro\Social\SocialHandler;
use YayLoyalty\Pro\Storefront\AccountReferrals;
use YayLoyalty\Pro\Storefront\AccountTier;
use YayLoyalty\Pro\Storefront\CustomCss;
use YayLoyalty\Pro\Storefront\RewardsPanel;
use YayLoyalty\Pro\Storefront\TierProgress;
use YayLoyalty\Repositories\CampaignRepository;
use YayLoyalty\Repositories\CustomerRepository;
use YayLoyalty\Repositories\LedgerRepository;
use YayLoyalty\Repositories\DashboardRepository;
use YayLoyalty\Repositories\RewardRepository;
use YayLoyalty\Repositories\TierRepository;
use YayLoyalty\Services\Dashboard\DashboardCache;
use YayLoyaltyScoped\YayCommerce\AdminShell\License\LicenseState;

defined( 'ABSPATH' ) || exit;

/**
 * Pro entry point: wiring only. The Lite build deletes includes/Pro/, and the only reference from outside
 * is the guarded boot() call in YayLoyalty. Pro reaches Lite only through the filters boot() attaches:
 * add a seam, never a strip marker.
 */
final class YayLoyaltyPro {

    /** Guards against boot() running twice. */
    private static $booted = false;

    /** @var ConditionsEvaluator|null */
    private static $evaluator = null;

    /**
     * Triggers Pro always offers. referral is recognised but not fireable, so offering it
     * would sell a switch that does nothing; renewal is offered only with WooCommerce Subscriptions.
     *
     * @var string[]
     */
    private const ADDED_TRIGGERS = [
        CampaignTrigger::BIRTHDAY,
        CampaignTrigger::FIRST_ORDER,
        CampaignTrigger::ORDER_COUNT,
        CampaignTrigger::SPEND_MILESTONE,
        CampaignTrigger::SOCIAL,
    ];

    /** @var string[] */
    private const ADDED_REWARD_TYPES = [
        RewardType::FIXED_COUPON,
        RewardType::PERCENT_COUPON,
        RewardType::FREE_SHIPPING,
        RewardType::FREE_PRODUCT,
    ];

    /**
     * Attaches Pro to Lite's seams. Runs on plugins_loaded, before
     * rest_api_init, so the trigger and schema filters precede route registration.
     */
    public static function boot(): void {
        if ( self::$booted ) {
            return;
        }

        self::$booted = true;

        ProInstaller::register();
        PauseLog::register();
        PauseGate::register();
        ResumeJob::register();
        PauseNotice::register();

        add_filter( ProgramGate::STOREFRONT_FILTER, [ self::class, 'storefront_allowed' ] );

        add_filter( 'yayloyalty_campaign_triggers', [ self::class, 'add_triggers' ] );
        add_filter( 'yayloyalty_campaign_config_whitelist', [ self::class, 'add_config_keys' ] );
        add_filter( 'yayloyalty_campaign_config_schema', [ self::class, 'add_campaign_config_schema' ] );
        add_action( 'yayloyalty_register_trigger_handlers', [ self::class, 'register_trigger_handlers' ] );
        add_filter( 'yayloyalty_reward_types', [ self::class, 'add_reward_types' ] );
        add_filter( 'yayloyalty_expiry_modes', [ self::class, 'add_expiry_modes' ] );
        add_filter( 'yayloyalty_reward_config_schema', [ self::class, 'add_reward_config_schema' ] );
        add_action( 'yayloyalty_register_reward_handlers', [ self::class, 'register_reward_handlers' ] );
        add_filter( PointsEngine::CONDITIONS_EVALUATOR_FILTER, [ self::class, 'conditions_evaluator' ] );
        add_filter( 'yayloyalty_reward_conditions_match', [ new RewardConditionsEvaluator(), 'matches' ], 10, 3 );
        add_filter( 'yayloyalty_rest_controllers', [ self::class, 'add_controllers' ] );
        add_filter( 'yayloyalty_rest_item_schema', [ self::class, 'describe_pro_config' ], 10, 2 );
        add_filter( 'yayloyalty_localize_admin_data', [ self::class, 'add_segments' ] );
        add_filter( 'yayloyalty_localize_admin_data', [ self::class, 'add_has_subscriptions' ] );
        add_filter( 'yayloyalty_plugin_name', [ self::class, 'plugin_name' ] );
        add_filter( 'woocommerce_email_classes', [ ProEmails::class, 'add_classes' ] );
        add_filter( 'woocommerce_email_groups', [ ProEmails::class, 'add_groups' ] );
        add_filter( 'woocommerce_email_actions', [ ProEmails::class, 'add_email_actions' ] );
        add_action( 'yayloyalty_points_redeemed', [ ProEmails::class, 'hold_receipt' ], 10, 2 );
        // After OrderListener (10): an order paid late is debited again first.
        add_action( 'woocommerce_order_status_changed', [ ProEmails::class, 'send_receipt' ], 20, 4 );
        add_action( 'yayloyalty_yaymail_register_emails', [ ProYayMail::class, 'register_emails' ] );
        add_action( 'yayloyalty_yaymail_register_shortcodes', [ ProYayMail::class, 'register_shortcodes' ] );
        add_action( 'yayloyalty_yaymail_register_library', [ ProYayMail::class, 'register_library' ] );

        $daily_limit = new DailyEarningLimit( new LedgerRepository() );
        add_filter( EarningService::AWARD_POINTS_FILTER, [ $daily_limit, 'clamp' ], 10, 3 );
        add_filter( EarningService::POINTS_LEFT_TODAY_FILTER, [ $daily_limit, 'left_today' ], 10, 2 );

        ( new RewardsPanel() )->register();
        ( new CustomCss() )->register();
        ( new TierProgress() )->register();
        ( new AccountTier() )->register();
        ( new BirthdayRunner() )->register();
        ( new BirthdayFields() )->register();
        ( new BirthdayEarnRow() )->register();
        ( new TierLedgerListener() )->register();
        ( new TierMultiplier() )->register();
        ( new OrderTierSnapshot() )->register();
        ( new RewardTierCondition() )->register();
        ( new TierRunner() )->register();
        $customers = new CustomerRepository();
        $referrals = new ReferralRepository();
        ( new ReferralAttribution( $customers, $referrals ) )->register();
        ( new PrivacyReferrals( $referrals, $customers ) )->register();
        AccountReferrals::register();
        ( new ReferralCodeAssigner( $customers ) )->register();
        ( new ReferralEarnRow() )->register();
        $referral_coupon = new ReferralCoupon( $referrals );
        $referral_coupon->register();
        $referral_cart_sync = new ReferralCartSync( $referrals, $referral_coupon );
        $referral_cart_sync->register();
        ( new ReferralUnpaidNotice( $referral_cart_sync ) )->register();
        ( new ReferralPayGuard() )->register();
        $referral_payout    = new ReferralPayout( $referrals );
        $referral_lifecycle = new ReferralLifecycle( $referrals, $referral_payout );
        $referral_lifecycle->register();
        ( new ReferralRunner( $referrals, $referral_payout, $referral_lifecycle ) )->register();
        ( new RenewalTriggers() )->register();
        ( new SocialEarnRow() )->register();
        MilestoneAwards::build()->register();
        MilestoneReconcile::build()->register();
        ( new MilestoneEarnRow() )->register();
        add_action( 'template_redirect', [ SocialClaim::class, 'maybe_claim' ] );

        /** Fires once Pro has attached its hooks. Pro-internal; absent from Lite. */
        do_action( 'yayloyalty_pro_booted' );
    }

    /**
     * Suffixes the product name for the licence screens. Appends to what Lite passes,
     * so the base name stays in one place.
     *
     * @param string $name
     * @return string
     */
    public static function plugin_name( string $name ): string {
        return $name . ' Pro';
    }

    /** Unlicensed, the storefront shows nothing of YayLoyalty: a key activated on this site and not revoked. */
    public static function storefront_allowed( bool $allowed ): bool {
        return $allowed && LicenseState::allows_features( 'yayloyalty' );
    }

    /** Whether boot() has run; YayLoyalty::is_pro() only asks whether the code is present. */
    public static function is_booted(): bool {
        return self::$booted;
    }

    /**
     * Adds batch expiry to the modes this build runs. A downgraded site keeps the stored mode and runs inactivity.
     *
     * @param string[] $modes
     * @return string[]
     */
    public static function add_expiry_modes( array $modes ): array {
        return array_values( array_unique( array_merge( $modes, [ \YayLoyalty\Enums\ExpiryMode::BATCH ] ) ) );
    }

    /**
     * Widens the triggers this build offers; all_known() is unfiltered so a downgraded site still recognises them.
     *
     * @param string[] $triggers
     * @return string[]
     */
    public static function add_triggers( array $triggers ): array {
        $added = self::has_subscriptions() ? array_merge( self::ADDED_TRIGGERS, [ CampaignTrigger::RENEWAL ] ) : self::ADDED_TRIGGERS;

        return array_values( array_unique( array_merge( $triggers, $added ) ) );
    }

    /** Whether WooCommerce Subscriptions is active, so renewal campaigns can fire. Asked late: it may load after Pro boots. */
    public static function has_subscriptions(): bool {
        return function_exists( 'wcs_order_contains_renewal' );
    }

    /**
     * Config keys for the triggers Pro adds. The purchase capping keys are
     * not here: Lite whitelists them so a downgraded site keeps them.
     *
     * @param array<string, string[]> $whitelist
     * @return array<string, string[]>
     */
    public static function add_config_keys( array $whitelist ): array {
        $whitelist[ CampaignTrigger::FIRST_ORDER ] = [
            'points',
            'min_subtotal',
        ];

        $whitelist[ CampaignTrigger::ORDER_COUNT ] = [
            'points',
            'order_count',
            'repeat',
        ];

        $whitelist[ CampaignTrigger::SPEND_MILESTONE ] = [
            'points',
            'spend_amount',
            'repeat',
        ];

        return $whitelist;
    }

    /**
     * Widens the reward types this build offers; all_known() is unfiltered so a downgraded site still recognises them.
     *
     * @param string[] $types
     * @return string[]
     */
    public static function add_reward_types( array $types ): array {
        return array_values( array_unique( array_merge( $types, self::ADDED_REWARD_TYPES ) ) );
    }

    /**
     * Typed config specs for the campaign triggers Pro adds. Birthday's, social's and renewal's keys are the only ones their configs may hold;
     * add_config_keys() lists the milestones' keys.
     *
     * @param array<string, array<string, array<string, mixed>>> $schema
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function add_campaign_config_schema( array $schema ): array {
        $points = [
            'type' => 'int',
            'min'  => 0,
        ];

        $repeat = [ 'type' => 'bool' ];

        $schema[ CampaignTrigger::FIRST_ORDER ] = [
            'points'       => $points,
            'min_subtotal' => [
                'type' => 'number',
                'min'  => 0,
            ],
        ];

        $schema[ CampaignTrigger::ORDER_COUNT ] = [
            'points'      => $points,
            'order_count' => [
                'type' => 'int',
                'min'  => 1,
            ],
            'repeat'      => $repeat,
        ];

        $schema[ CampaignTrigger::SPEND_MILESTONE ] = [
            'points'       => $points,
            'spend_amount' => [
                'type' => 'number',
                'min'  => 0.01,
            ],
            'repeat'       => $repeat,
        ];

        $schema[ CampaignTrigger::BIRTHDAY ] = [
            'points'      => $points,
            'days_before' => [
                'type' => 'int',
                'min'  => 0,
                'max'  => 30,
            ],
        ];

        $schema[ CampaignTrigger::SOCIAL ] = [
            'network' => [
                'type'   => 'enum',
                'values' => array_keys( SocialHandler::NETWORKS ),
            ],
            'action'  => [
                'type'   => 'enum',
                'values' => SocialHandler::ACTIONS,
            ],
            'url'     => [ 'type' => 'url' ],
            'points'  => $points,
        ];

        $schema[ CampaignTrigger::RENEWAL ] = [
            'points'           => $points,
            'replace_purchase' => [ 'type' => 'bool' ],
        ];

        return $schema;
    }

    /** The handlers for the campaign triggers Pro can fire. */
    public static function register_trigger_handlers( TriggerRegistry $registry ): void {
        $registry->register( new BirthdayHandler() );
        $registry->register( new SocialHandler() );
        // Unconditional: the registry is built at boot, and the handler checks for WooCommerce Subscriptions itself.
        $registry->register( new RenewalHandler() );

        foreach ( MilestoneHandler::TRIGGERS as $trigger ) {
            $registry->register( new MilestoneHandler( $trigger ) );
        }
    }

    /** The handlers that spend Pro's reward types as virtual coupons on the cart: two discounts, free shipping and a free product. */
    public static function register_reward_handlers( Registry $registry ): void {
        $registry->register( new DiscountRewardHandler( RewardType::FIXED_COUPON ) );
        $registry->register( new DiscountRewardHandler( RewardType::PERCENT_COUPON ) );
        $registry->register( new FreeShippingRewardHandler() );
        $registry->register( new FreeProductRewardHandler() );
    }

    /**
     * Typed config specs for the reward types Pro adds; their keys are the
     * only ones a config may hold.
     *
     * @param array<string, array<string, array<string, mixed>>> $schema
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function add_reward_config_schema( array $schema ): array {
        $currency     = [
            'type'     => 'currency',
            'required' => true,
        ];
        $money        = [
            'type' => 'nullable_number',
            'min'  => 0,
        ];
        $exclude_sale = [ 'type' => 'bool' ];

        // A cap, not a threshold: null is no cap, and a set cap is above 0.
        $money_cap = [
            'type'          => 'nullable_number',
            'exclusive_min' => 0,
        ];

        $schema[ RewardType::FIXED_COUPON ] = [
            'currency'           => $currency,
            'amount'             => [
                'type'     => 'number',
                'min'      => 0.01,
                'required' => true,
            ],
            'min_order'          => $money,
            'exclude_sale_items' => $exclude_sale,
        ];

        $schema[ RewardType::PERCENT_COUPON ] = [
            'percent'            => [
                'type'     => 'number',
                'min'      => 1,
                'max'      => 100,
                'required' => true,
            ],
            'max_discount'       => $money_cap,
            'currency'           => $currency,
            'min_order'          => $money,
            'exclude_sale_items' => $exclude_sale,
        ];

        $schema[ RewardType::FREE_SHIPPING ] = [
            'min_order' => $money,
            'currency'  => $currency,
        ];

        $schema[ RewardType::FREE_PRODUCT ] = [
            'product_id'   => [
                'type'     => 'product',
                'required' => true,
            ],
            'variation_id' => [
                'type' => 'nullable_int',
                'min'  => 1,
            ],
            'qty'          => [
                'type'     => 'int',
                'min'      => 1,
                'required' => true,
            ],
        ];

        return $schema;
    }

    /**
     * Supplies the conditions evaluator Lite asks for.
     *
     * @param object|null $evaluator
     * @return object
     */
    public static function conditions_evaluator( $evaluator ) {
        // An evaluator a lower-priority subscriber supplied is left alone.
        return null === $evaluator ? self::evaluator() : $evaluator;
    }

    /** The one evaluator instance for this request. */
    private static function evaluator(): ConditionsEvaluator {
        if ( null === self::$evaluator ) {
            self::$evaluator = new ConditionsEvaluator();
        }

        return self::$evaluator;
    }

    /** Registers Pro's REST controllers. */
    public static function add_controllers( array $controllers ): array {
        $controllers[] = new CampaignPreviewRestController(
            new CampaignRepository(),
            self::evaluator()
        );

        $controllers[] = new CustomerSegmentsRestController();
        $controllers[] = new DashboardProRestController(
            new CampaignPointsRepository(),
            new CampaignRepository(),
            new DashboardCache( new DashboardRepository() )
        );
        $controllers[] = new CampaignPerformanceRestController(
            new DashboardRepository(),
            new CampaignRepository(),
            new CampaignPerformanceRepository(),
            new CampaignPointsRepository(),
            new LedgerRepository()
        );
        $controllers[] = new ReferralSettingsRestController();
        $controllers[] = new CustomerReferralsRestController( new ReferralListRepository(), new CustomerRepository() );
        $controllers[] = new ReferralsRestController( new ReferralListRepository(), new ReferralRepository(), new ReferralPayout( new ReferralRepository() ) );
        $controllers[] = new StoreLedgerRestController(
            new StoreLedgerRepository( new LedgerRepository() ),
            new LedgerRepository()
        );
        $controllers[] = new TiersRestController(
            new TierRepository(),
            new RewardRepository(),
            new CustomerRepository()
        );
        $controllers[] = new CustomerTierRestController(
            new CustomerRepository(),
            new TierRepository(),
            new LedgerRepository()
        );

        return $controllers;
    }

    /**
     * Adds the saved Customers-page segments to the admin bootstrap payload.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function add_segments( array $data ): array {
        $data['segments'] = CustomerSegmentsHelper::get_segments();

        return $data;
    }

    /**
     * Tells the admin whether to offer the renewal campaign.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function add_has_subscriptions( array $data ): array {
        $data['has_subscriptions'] = self::has_subscriptions();

        return $data;
    }

    /**
     * Documents max_points_per_order in the campaign REST schema
     * so the UI can introspect them. Matched on the schema title, not
     * $rest_base: the preview controller shares the `campaigns` base.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    public static function describe_pro_config( array $schema, string $rest_base ): array {
        if ( 'campaigns' !== $rest_base || 'yayloyalty_campaign' !== ( $schema['title'] ?? '' ) ) {
            return $schema;
        }

        if ( ! isset( $schema['properties']['config'] ) ) {
            return $schema;
        }

        $schema['properties']['config']['properties'] = [
            'max_points_per_order' => [
                'description' => __( 'Cap on points awarded by a single order. null means no cap.', 'yayloyalty' ),
                'type'        => [ 'integer', 'null' ],
                'minimum'     => 1,
            ],
        ];

        // Closing the object would reject every trigger-dependent key.
        $schema['properties']['config']['additionalProperties'] = true;

        return $schema;
    }
}
