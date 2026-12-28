<?php
namespace YayLoyalty\Integrations\YayMatik;

use YayLoyalty\Engine\Emails\EmailThrottle;
use YayLoyalty\Engine\Expiry\ExpiryPolicy;
use YayLoyalty\Helpers\EmailsHelper;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\ReferenceType;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\LedgerEntry;

defined( 'ABSPATH' ) || exit;

/** Lets a YayMatik workflow send the Points expiring soon, Points earned or Birthday points email in YayLoyalty's place. */
final class Handover {

    public const EXPIRING_FEATURE = 'yayloyalty_points_expiring_email';

    /** PointsExpiringSoonEmail::ID, named here so this class loads without WooCommerce's WC_Email. */
    public const EXPIRING_EMAIL_ID = 'yayloyalty_points_expiring_soon';

    public const EARNED_FEATURE = 'yayloyalty_points_earned_email';

    /** PointsEarnedEmail::ID, named here for the same reason. */
    public const EARNED_EMAIL_ID = 'yayloyalty_points_earned';

    /** The Points earned email for a referral payout only, taken over by a workflow on the referral trigger. */
    public const REFERRAL_FEATURE = 'yayloyalty_referral_reward_email';

    public const BIRTHDAY_FEATURE = 'yayloyalty_birthday_points_email';

    /** BirthdayPointsEmail::ID (PRO), named here so Lite never names a Pro class. */
    public const BIRTHDAY_EMAIL_ID = 'yayloyalty_birthday_points';

    /** Email id => the feature a workflow takes it over as. */
    private const FEATURES = [
        self::EXPIRING_EMAIL_ID => self::EXPIRING_FEATURE,
        self::EARNED_EMAIL_ID   => self::EARNED_FEATURE,
        self::BIRTHDAY_EMAIL_ID => self::BIRTHDAY_FEATURE,
    ];

    /** Feature => the trigger its workflows start from. */
    private const TRIGGERS = [
        self::EXPIRING_FEATURE => 'yayloyalty_points_expiring',
        self::EARNED_FEATURE   => 'yayloyalty_points_earned',
        self::REFERRAL_FEATURE => 'yayloyalty_referral_points_rewarded',
        self::BIRTHDAY_FEATURE => 'yayloyalty_birthday_points',
    ];

    /** @var callable */
    private $find_email;

    /** @param callable|null $find_email fn( string $email_id ): ?\WC_Email. Default: the registered email. */
    public function __construct( ?callable $find_email = null ) {
        $this->find_email = $find_email ?? static function ( string $email_id ) {
            return EmailsHelper::registered_emails()[ $email_id ] ?? null;
        };
    }

    public function register(): void {
        foreach ( array_keys( self::FEATURES ) as $email_id ) {
            add_filter( 'woocommerce_email_enabled_' . $email_id, [ $this, 'is_email_enabled' ], 10, 3 );
        }
        add_filter( 'yayloyalty_email_row', [ $this, 'add_email_state' ], 10, 2 );
        add_filter( 'yaymatik_email_hold', [ $this, 'hold_capped_send' ], 10, 2 );
        add_action( 'yaymatik_email_sent', [ $this, 'count_send' ] );
        add_filter( 'yayloyalty_localize_admin_data', [ $this, 'add_referral_workflows' ] );
        add_filter( 'yayloyalty_localize_admin_data', [ $this, 'add_tier_workflows' ] );
    }

    /**
     * For the Referral page's "Improve with YayMatik" dialog: who sends the referral payout email, whether a
     * workflow tells advocates about a friend's sign-up, and the templates to start from. Absent without a
     * YayMatik that can take an email over.
     *
     * @param mixed $data The admin SPA's localized data.
     * @return mixed
     */
    public function add_referral_workflows( $data ) {
        $reward = self::state( self::REFERRAL_FEATURE );

        if ( ! is_array( $data ) || null === $reward ) {
            return $data;
        }

        $email = ( $this->find_email )( self::EARNED_EMAIL_ID );

        $data['yaymatik_referral'] = [
            'reward'                     => $reward,
            'reward_email_enabled'       => ! is_object( $email ) || ! is_callable( [ $email, 'is_enabled' ] ) || true === (bool) $email->is_enabled(),
            'reward_template_url'        => self::template_url( 'yayloyalty_referral_reward' ),
            'friend_joined_active'       => self::is_trigger_active( 'yayloyalty_referred_friend_signed_up' ),
            'friend_joined_template_url' => self::template_url( 'yayloyalty_referral_friend_joined' ),
            'workflows_url'              => esc_url_raw( admin_url( 'admin.php?page=yaymatik#/workflows' ) ),
        ];

        return $data;
    }

    /**
     * For the Tiers page's "Improve with YayMatik" dialog: whether a workflow celebrates a new tier, and the
     * template to start from. YayLoyalty sends no tier email, so there is nothing to hand over. Absent
     * without a YayMatik that can tell whether a trigger is in use.
     *
     * @param mixed $data The admin SPA's localized data.
     * @return mixed
     */
    public function add_tier_workflows( $data ) {
        if ( ! is_array( $data ) || ! is_callable( [ 'YayMatik\\Extension\\YayMatik', 'is_trigger_active' ] ) ) {
            return $data;
        }

        $data['yaymatik_tier'] = [
            'reached_active' => self::is_trigger_active( 'yayloyalty_tier_reached' ),
            'template_url'   => self::template_url( 'yayloyalty_tier_coupon' ),
            'workflows_url'  => esc_url_raw( admin_url( 'admin.php?page=yaymatik#/workflows' ) ),
        ];

        return $data;
    }

    /**
     * YayMatik's preview of one of the templates this plugin declares.
     *
     * @param string $template_id
     */
    private static function template_url( string $template_id ): string {
        return esc_url_raw( admin_url( 'admin.php?page=yaymatik#/workflows/templates/' . rawurlencode( $template_id ) ) );
    }

    /**
     * Whether an active workflow starts from the trigger; false without a YayMatik that can tell, or when it fails.
     *
     * @param string $trigger_id
     */
    private static function is_trigger_active( string $trigger_id ): bool {
        $check = [ 'YayMatik\\Extension\\YayMatik', 'is_trigger_active' ];

        try {
            return is_callable( $check ) && true === call_user_func( $check, $trigger_id );
        } catch ( \Throwable $e ) {
            return false;
        }
    }

    /**
     * Holds back a workflow's email in place of a capped YayLoyalty email once the customer reached the weekly limit,
     * as YayLoyalty would.
     *
     * @param mixed $reason Why YayMatik holds it; '' sends it.
     * @param mixed $send   `to`, `audience`, `features` the workflow holds, and more.
     * @return mixed
     */
    public function hold_capped_send( $reason, $send ) {
        if ( '' !== $reason || ! is_array( $send ) ) {
            return $reason;
        }

        // The emails the limit stops; the expiry reminder is uncapped.
        $capped   = [ self::EARNED_FEATURE, self::REFERRAL_FEATURE, self::BIRTHDAY_FEATURE ];
        $features = (array) ( $send['features'] ?? [] );
        $user_id  = self::customer_id( $send );

        if ( [] === array_intersect( $capped, $features ) || null === $user_id || EmailThrottle::allows( $user_id ) ) {
            return $reason;
        }

        return __( 'The customer reached YayLoyalty’s weekly email limit.', 'yayloyalty' );
    }

    /**
     * Counts a workflow's email in place of a YayLoyalty email toward the customer's week, as YayLoyalty counts its own.
     *
     * @param mixed $send As in hold_capped_send().
     */
    public function count_send( $send ): void {
        $user_id = is_array( $send ) && [] !== self::held( $send ) ? self::customer_id( $send ) : null;

        if ( null !== $user_id ) {
            EmailThrottle::record( $user_id );
        }
    }

    /**
     * The YayLoyalty features among those the sending workflow holds.
     *
     * @param array $send
     * @return string[]
     */
    private static function held( array $send ): array {
        return array_values( array_intersect( array_keys( self::TRIGGERS ), (array) ( $send['features'] ?? [] ) ) );
    }

    /**
     * The customer a workflow's customer email goes to, or null for a staff email or an address with no account.
     * YayMatik emails the billing address, or the account's when there is none, so an account that has another
     * billing address is only the last guess.
     *
     * @param array $send
     */
    private static function customer_id( array $send ): ?int {
        if ( 'customer' !== ( $send['audience'] ?? '' ) || ! is_string( $send['to'] ?? null ) ) {
            return null;
        }

        $user       = get_user_by( 'email', $send['to'] );
        $account_id = $user instanceof \WP_User ? (int) $user->ID : null;
        $billing    = null === $account_id ? '' : (string) get_user_meta( $account_id, 'billing_email', true );

        if ( null !== $account_id && ( '' === $billing || 0 === strcasecmp( $billing, $send['to'] ) ) ) {
            return $account_id;
        }

        // Accounts sharing the address share its inbox: always the same one counts for it.
        $billed = get_users(
            [
                'meta_key'   => 'billing_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value' => $send['to'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'orderby'    => 'ID',
                'number'     => 1,
                'fields'     => 'ID',
            ]
        );

        return [] === $billed ? $account_id : (int) $billed[0];
    }

    /**
     * Shows on the Emails page who sends the email.
     *
     * @param mixed $row   The email's row.
     * @param mixed $email The email.
     * @return mixed
     */
    public function add_email_state( $row, $email ) {
        $feature = self::feature_of( $email );

        if ( ! is_array( $row ) || null === $feature ) {
            return $row;
        }

        $state = self::state( $feature );

        if ( null !== $state ) {
            $row['handover'] = $state;
        }

        return $row;
    }

    /**
     * Skips the send while a workflow sends it instead. Only a send sets the email's object, to the customer
     * or the awarded row: the claim and the Emails page read the merchant's switch, which this leaves alone.
     *
     * @param mixed $is_enabled
     * @param mixed $subject The email's object.
     * @param mixed $email   The email.
     * @return mixed
     */
    public function is_email_enabled( $is_enabled, $subject = null, $email = null ) {
        $feature = self::feature_of( $email );

        if ( ! $is_enabled || null === $feature || ! ( $subject instanceof \WP_User || $subject instanceof LedgerEntry ) ) {
            return $is_enabled;
        }

        // "Points earned" doesn't start for a referral payout, so only a workflow on the referral trigger sends its email.
        if ( self::EARNED_FEATURE === $feature && self::is_referral_payout( $subject ) ) {
            $feature = self::REFERRAL_FEATURE;
        }

        return ! self::is_replaced( $feature );
    }

    /**
     * A referral payout's row, the one "Referral points rewarded" starts from.
     *
     * @param mixed $subject
     */
    private static function is_referral_payout( $subject ): bool {
        return $subject instanceof LedgerEntry && LedgerSource::REFERRAL === $subject->get_source() && ReferenceType::REFERRAL === $subject->get_reference_type();
    }

    /**
     * The feature an email is taken over as, or null for any other email.
     *
     * @param mixed $email
     */
    private static function feature_of( $email ): ?string {
        return is_object( $email ) ? self::FEATURES[ (string) ( $email->id ?? '' ) ] ?? null : null;
    }

    /** False without YayMatik, or when it is unsure, so YayLoyalty sends. */
    public static function is_replaced( string $feature ): bool {
        $check = [ 'YayMatik\\Extension\\YayMatik', 'is_replaced' ];

        try {
            return is_callable( $check ) && true === call_user_func( $check, $feature );
        } catch ( \Throwable $e ) {
            return false;
        }
    }

    /**
     * Who sends the email, for the Emails page; null without a YayMatik that can take it over, or when it fails.
     *
     * `trigger_active`: an active workflow uses the trigger, handed over or not, so it may email customers too.
     *
     * @return array{replaced: bool, trigger_active: bool, workflows: array<int, array{name: string, url: string, active: bool}>, upgrade_url: string}|null
     */
    public static function state( string $feature ): ?array {
        $handover = [ 'YayMatik\\Extension\\YayMatik', 'handover' ];
        $upgrade  = [ 'YayMatik\\Extension\\YayMatik', 'upgrade_url' ];
        $trigger  = [ 'YayMatik\\Extension\\YayMatik', 'is_trigger_active' ];

        if ( ! is_callable( $handover ) || ! is_callable( $upgrade ) ) {
            return null;
        }

        try {
            $state   = (array) call_user_func( $handover, $feature );
            $upgrade = (string) call_user_func( $upgrade, $feature );
            $trigger = is_callable( $trigger ) && true === call_user_func( $trigger, self::TRIGGERS[ $feature ] ?? '' );
        } catch ( \Throwable $e ) {
            return null;
        }

        $workflows = [];

        foreach ( (array) ( $state['workflows'] ?? [] ) as $workflow ) {
            $workflows[] = [
                'name'   => (string) ( $workflow['name'] ?? '' ),
                'url'    => esc_url_raw( (string) ( $workflow['url'] ?? '' ) ),
                'active' => true === ( $workflow['active'] ?? false ),
            ];
        }

        return [
            'replaced'       => true === ( $state['replaced'] ?? false ),
            'trigger_active' => $trigger,
            'workflows'      => $workflows,
            'upgrade_url'    => esc_url_raw( $upgrade ),
        ];
    }

    /**
     * The email as a workflow, from its current settings: what "Create with YayMatik" opens. It has no
     * condition, so every customer the email reaches today gets it.
     *
     * @return array[] A template chain; [] when the email isn't registered.
     */
    public function points_expiring_draft(): array {
        $email = ( $this->find_email )( self::EXPIRING_EMAIL_ID );

        if ( ! $email ) {
            return [];
        }

        $additional = self::merge_tags( (string) $email->get_option( 'additional_content' ), $email );

        return [
            [
                'id'   => 'trigger',
                'step' => 'yayloyalty_points_expiring',
            ],
            [
                'id'     => 'email',
                'step'   => 'send_email',
                'config' => [
                    'to'      => '{{ customer.email }}',
                    'subject' => self::merge_tags( (string) $email->get_option( 'subject', $email->get_default_subject() ), $email ),
                    'heading' => self::merge_tags( (string) $email->get_option( 'heading', $email->get_default_heading() ), $email ),
                    'message' => self::expiring_message() . ( '' === trim( $additional ) ? '' : wpautop( $additional ) ),
                ],
            ],
        ];
    }

    /**
     * The Points earned email as a workflow, from its current settings: what "Create with YayMatik" opens.
     *
     * @return array[] A template chain; [] when the email isn't registered.
     */
    public function points_earned_draft(): array {
        $email = ( $this->find_email )( self::EARNED_EMAIL_ID );

        if ( ! $email ) {
            return [];
        }

        $additional = self::merge_tags( (string) $email->get_option( 'additional_content' ), $email );

        return [
            [
                'id'   => 'trigger',
                'step' => 'yayloyalty_points_earned',
            ],
            [
                'id'     => 'email',
                'step'   => 'send_email',
                'config' => [
                    'to'      => '{{ customer.email }}',
                    'subject' => self::merge_tags( (string) $email->get_option( 'subject', $email->get_default_subject() ), $email ),
                    'heading' => self::merge_tags( (string) $email->get_option( 'heading', $email->get_default_heading() ), $email ),
                    'message' => self::earned_message() . ( '' === trim( $additional ) ? '' : wpautop( $additional ) ),
                ],
            ],
        ];
    }

    /**
     * The Birthday points email as a workflow, from its current settings: what "Create with YayMatik" opens.
     *
     * @return array[] A template chain; [] when the email isn't registered (Lite).
     */
    public function points_birthday_draft(): array {
        $email = ( $this->find_email )( self::BIRTHDAY_EMAIL_ID );

        if ( ! $email ) {
            return [];
        }

        $additional = self::merge_tags( (string) $email->get_option( 'additional_content' ), $email );

        return [
            [
                'id'   => 'trigger',
                'step' => 'yayloyalty_birthday_points',
            ],
            [
                'id'     => 'email',
                'step'   => 'send_email',
                'config' => [
                    'to'      => '{{ customer.email }}',
                    'subject' => self::merge_tags( (string) $email->get_option( 'subject', $email->get_default_subject() ), $email ),
                    'heading' => self::merge_tags( (string) $email->get_option( 'heading', $email->get_default_heading() ), $email ),
                    'message' => self::birthday_message() . ( '' === trim( $additional ) ? '' : wpautop( $additional ) ),
                ],
            ],
        ];
    }

    /** The template's body as merge-tag sentences: greeting, the birthday gift, the balance, the shop button. */
    private static function birthday_message(): string {
        $label = esc_html( SettingsHelper::points_label_plural() );
        /* translators: 1: number of points, 2: the store's points label, e.g. "Points". */
        $gift = '<strong>' . sprintf( _x( '%1$s %2$s', 'points amount', 'yayloyalty' ), '{{ trigger.points }}', $label ) . '</strong>';

        /* translators: %s: points with label, e.g. "150 Points". */
        $sentence = sprintf( esc_html__( 'To celebrate your birthday, we added %s to your account.', 'yayloyalty' ), $gift );

        return '<p>' . self::greeting() . '</p><p>' . $sentence . '</p><p>' . self::balance_sentence( $label ) . '</p><p>{{ site.shop_button }}</p>';
    }

    /**
     * "Your balance is now …", with the balance as a merge tag.
     *
     * @param string $label The escaped plural points label.
     */
    private static function balance_sentence( string $label ): string {
        /* translators: 1: number of points, 2: the store's points label, e.g. "Points". */
        $balance = sprintf( _x( '%1$s %2$s', 'points amount', 'yayloyalty' ), '{{ customer.yayloyalty_points }}', $label );

        /* translators: %s: points with label, e.g. "120 Points". */
        return sprintf( esc_html__( 'Your balance is now %s.', 'yayloyalty' ), '<strong>' . $balance . '</strong>' );
    }

    /** The template's body as merge-tag sentences: greeting, what they earned, the balance, the shop button. */
    private static function earned_message(): string {
        $label = esc_html( SettingsHelper::points_label_plural() );
        /* translators: 1: number of points, 2: the store's points label, e.g. "Points". */
        $earned = '<strong>' . sprintf( _x( '%1$s %2$s', 'points amount', 'yayloyalty' ), '{{ trigger.points }}', $label ) . '</strong>';

        /* translators: %s: points with label, e.g. "50 Points". */
        $sentence = sprintf( esc_html__( 'You earned %s.', 'yayloyalty' ), $earned ) . ' ' . self::balance_sentence( $label );

        return '<p>' . self::greeting() . '</p><p>' . $sentence . '</p><p>{{ site.shop_button }}</p>';
    }

    private static function greeting(): string {
        /* translators: %s: customer's first name. */
        return sprintf( esc_html__( 'Hi %s,', 'yayloyalty' ), '{{ customer.first_name | default: "there" }}' );
    }

    /** The template's body as merge-tag sentences: greeting, what expires, how to keep it, the shop button. */
    private static function expiring_message(): string {
        /* translators: 1: number of points, 2: the store's points label, e.g. "Points". */
        $points_html = '<strong>' . sprintf( _x( '%1$s %2$s', 'points amount', 'yayloyalty' ), '{{ trigger.points }}', esc_html( SettingsHelper::points_label_plural() ) ) . '</strong>';
        $is_batch    = ExpiryPolicy::current()->is_batch();

        $expiring = $is_batch
            /* translators: 1: points with label, e.g. "120 Points"; 2: a merge tag for the days left; keep {{ … }} as it is. */
            ? sprintf( esc_html__( '%1$s will expire, starting in %2$s days.', 'yayloyalty' ), $points_html, '{{ trigger.days_left }}' )
            /* translators: 1: points with label, e.g. "120 Points"; 2: a merge tag for the days left; keep {{ … }} as it is. */
            : sprintf( esc_html__( '%1$s will expire in %2$s days.', 'yayloyalty' ), $points_html, '{{ trigger.days_left }}' ) . ' ' . esc_html__( 'Earn or redeem before then to keep them.', 'yayloyalty' );

        return '<p>' . self::greeting() . '</p><p>' . $expiring . '</p><p>{{ site.shop_button }}</p>';
    }

    /**
     * WooCommerce's placeholders as YayMatik merge tags. Those with no matching tag become their value as it is now:
     * {site_url} and {site_address} are the host alone, while {{ site.url }} is the full URL.
     *
     * @param \WC_Email $email
     */
    private static function merge_tags( string $text, $email ): string {
        $host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

        return strtr(
            $text,
            [
                '{site_title}'   => '{{ site.name }}',
                '{site_address}' => $host,
                '{site_url}'     => $host,
                '{store_email}'  => (string) $email->get_from_address(),
                '{points}'       => '{{ trigger.points }}',
                '{points_label}' => SettingsHelper::points_label_plural(),
                '{balance}'      => '{{ customer.yayloyalty_points }}',
                /* translators: %s: a merge tag for the days left before points expire; keep {{ … }} as it is. */
                '{expiry_date}'  => sprintf( __( 'in %s days', 'yayloyalty' ), '{{ trigger.days_left }}' ),
            ]
        );
    }
}
