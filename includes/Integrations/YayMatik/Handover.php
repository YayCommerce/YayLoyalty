<?php
namespace YayLoyalty\Integrations\YayMatik;

use YayLoyalty\Engine\Expiry\ExpiryPolicy;
use YayLoyalty\Helpers\EmailsHelper;
use YayLoyalty\Helpers\SettingsHelper;

defined( 'ABSPATH' ) || exit;

/** Lets a YayMatik workflow send the Points expiring soon email in YayLoyalty's place. */
final class Handover {

    public const FEATURE = 'yayloyalty_points_expiring_email';

    /** PointsExpiringSoonEmail::ID, named here so this class loads without WooCommerce's WC_Email. */
    public const EMAIL_ID = 'yayloyalty_points_expiring_soon';

    /** @var callable */
    private $find_email;

    /** @param callable|null $find_email fn(): ?\WC_Email. Default: the registered Points expiring soon email. */
    public function __construct( ?callable $find_email = null ) {
        $this->find_email = $find_email ?? static function () {
            return EmailsHelper::registered_emails()[ self::EMAIL_ID ] ?? null;
        };
    }

    public function register(): void {
        add_filter( 'woocommerce_email_enabled_' . self::EMAIL_ID, [ $this, 'is_email_enabled' ], 10, 2 );
        add_filter( 'yayloyalty_email_row', [ $this, 'add_email_state' ], 10, 2 );
    }

    /**
     * Shows on the Emails page who sends the email.
     *
     * @param mixed $row   The email's row.
     * @param mixed $email The email.
     * @return mixed
     */
    public function add_email_state( $row, $email ) {
        if ( ! is_array( $row ) || ! is_object( $email ) || self::EMAIL_ID !== ( $email->id ?? '' ) ) {
            return $row;
        }

        $state = self::state();

        if ( null !== $state ) {
            $row['handover'] = $state;
        }

        return $row;
    }

    /**
     * Skips the send while a workflow sends it instead. Only a send sets the email's object to the customer:
     * the claim and the Emails page read the merchant's switch, which this leaves alone.
     *
     * @param mixed $is_enabled
     * @param mixed $subject The email's object.
     * @return mixed
     */
    public function is_email_enabled( $is_enabled, $subject = null ) {
        if ( ! $is_enabled || ! $subject instanceof \WP_User ) {
            return $is_enabled;
        }

        return ! self::is_replaced();
    }

    /** False without YayMatik, or when it is unsure, so YayLoyalty sends. */
    public static function is_replaced(): bool {
        $check = [ 'YayMatik\\Extension\\YayMatik', 'is_replaced' ];

        try {
            return is_callable( $check ) && true === call_user_func( $check, self::FEATURE );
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
    public static function state(): ?array {
        $handover = [ 'YayMatik\\Extension\\YayMatik', 'handover' ];
        $upgrade  = [ 'YayMatik\\Extension\\YayMatik', 'upgrade_url' ];
        $trigger  = [ 'YayMatik\\Extension\\YayMatik', 'is_trigger_active' ];

        if ( ! is_callable( $handover ) || ! is_callable( $upgrade ) ) {
            return null;
        }

        try {
            $state   = (array) call_user_func( $handover, self::FEATURE );
            $upgrade = (string) call_user_func( $upgrade, self::FEATURE );
            $trigger = is_callable( $trigger ) && true === call_user_func( $trigger, 'yayloyalty_points_expiring' );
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
        $email = ( $this->find_email )();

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
                    'message' => self::message() . ( '' === trim( $additional ) ? '' : wpautop( $additional ) ),
                ],
            ],
        ];
    }

    /** The template's body as merge-tag sentences: greeting, what expires, how to keep it, the shop button. */
    private static function message(): string {
        /* translators: 1: number of points, 2: the store's points label, e.g. "Points". */
        $points_html = '<strong>' . sprintf( _x( '%1$s %2$s', 'points amount', 'yayloyalty' ), '{{ trigger.points }}', esc_html( SettingsHelper::points_label_plural() ) ) . '</strong>';
        $is_batch    = ExpiryPolicy::current()->is_batch();

        $expiring = $is_batch
            /* translators: 1: points with label, e.g. "120 Points"; 2: a merge tag for the days left; keep {{ … }} as it is. */
            ? sprintf( esc_html__( '%1$s will expire, starting in %2$s days.', 'yayloyalty' ), $points_html, '{{ trigger.days_left }}' )
            /* translators: 1: points with label, e.g. "120 Points"; 2: a merge tag for the days left; keep {{ … }} as it is. */
            : sprintf( esc_html__( '%1$s will expire in %2$s days.', 'yayloyalty' ), $points_html, '{{ trigger.days_left }}' ) . ' ' . esc_html__( 'Earn or redeem before then to keep them.', 'yayloyalty' );

        /* translators: %s: customer's first name. */
        $greeting = sprintf( esc_html__( 'Hi %s,', 'yayloyalty' ), '{{ customer.first_name | default: "there" }}' );

        return '<p>' . $greeting . '</p><p>' . $expiring . '</p><p>{{ site.shop_button }}</p>';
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
                /* translators: %s: a merge tag for the days left before points expire; keep {{ … }} as it is. */
                '{expiry_date}'  => sprintf( __( 'in %s days', 'yayloyalty' ), '{{ trigger.days_left }}' ),
            ]
        );
    }
}
