<?php
namespace YayLoyalty\Pro\Licence;

use YayLoyalty\Engine\Earning\Gate;
use YayLoyalty\Engine\Emails\PointsAdjustedEmail;
use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Engine\Emails\PointsExpiredEmail;
use YayLoyalty\Engine\Emails\PointsExpiringSoonEmail;
use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Pro\Emails\BirthdayPointsEmail;
use YayLoyalty\Pro\Emails\RewardClaimedEmail;
use YayLoyalty\Utils\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * While Pro is paused nothing earns and no loyalty email is sent; queued emails are held for the resume.
 * After it, what started inside a pause still never earns.
 */
final class PauseGate implements Gate {

    public const REASON_LICENCE_PAUSED       = 'licence_paused';
    public const REASON_STARTED_WHILE_PAUSED = 'started_while_paused';

    public static function register(): void {
        add_filter( 'yayloyalty_earning_gates', [ self::class, 'add_gate' ] );
        add_filter( 'yayloyalty_hold_emails', [ self::class, 'hold_emails' ] );
        add_action( 'woocommerce_email', [ self::class, 'register_email_filters' ] );
        add_filter( 'yayloyalty_reason_label', [ self::class, 'reason_label' ], 10, 2 );
    }

    /**
     * @param mixed $label  An earlier subscriber's label.
     * @param mixed $reason The reason code.
     */
    public static function reason_label( $label, $reason ): string {
        $labels = [
            self::REASON_LICENCE_PAUSED       => __( 'Earned nothing while Pro had no active licence.', 'yayloyalty' ),
            self::REASON_STARTED_WHILE_PAUSED => __( 'Placed while Pro had no active licence, so it never earns.', 'yayloyalty' ),
        ];

        return $labels[ (string) $reason ] ?? (string) $label;
    }

    /** Hooked once WooCommerce builds its mailer: the ids live on WC_Email subclasses, which can't load before. */
    public static function register_email_filters(): void {
        $ids = [ PointsEarnedEmail::ID, PointsAdjustedEmail::ID, PointsExpiredEmail::ID, PointsExpiringSoonEmail::ID, BirthdayPointsEmail::ID, RewardClaimedEmail::ID ];

        foreach ( $ids as $id ) {
            add_filter( "woocommerce_email_enabled_{$id}", [ self::class, 'email_enabled' ] );
        }
    }

    /**
     * @param Gate[] $gates
     * @return Gate[]
     */
    public static function add_gate( array $gates ): array {
        $gates[] = new self();

        return $gates;
    }

    public static function hold_emails( bool $held ): bool {
        return $held || PauseLog::is_paused();
    }

    /** @param mixed $enabled Whatever earlier filters returned. */
    public static function email_enabled( $enabled ): bool {
        return (bool) $enabled && ! PauseLog::is_paused();
    }

    /** Whether the order was created inside a pause. */
    public static function placed_while_paused( \WC_Order $order ): bool {
        $created = $order->get_date_created();

        return null !== $created && PauseLog::covers( Dates::to_utc( \DateTimeImmutable::createFromMutable( $created ) ) );
    }

    /** The event starts at its order's creation, so a referral payout follows the friend's first order; else when it occurred. */
    public function check( string $trigger, Context $ctx ): ?string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the pause applies to every trigger.
        if ( PauseLog::is_paused() ) {
            return self::REASON_LICENCE_PAUSED;
        }

        $order_id = $ctx->get_order_id();
        $order    = null !== $order_id ? wc_get_order( $order_id ) : null;
        $started  = $order instanceof \WC_Order ? self::placed_while_paused( $order ) : PauseLog::covers( $ctx->get_occurred_at() );

        return $started ? self::REASON_STARTED_WHILE_PAUSED : null;
    }
}
