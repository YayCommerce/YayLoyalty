<?php
namespace YayLoyalty\Engine\Emails;

use YayLoyalty\Engine\Storefront\AccountClaimOrder;
use YayLoyalty\Engine\Storefront\AccountMyPoints;
use YayLoyalty\Engine\Storefront\GuestOrderClaimRequest;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the buyer of a guest order to confirm a claim made from My Points. Always on, as the claim form can't work without it,
 * and outside the weekly cap both ways: counted, a few claims would silence the emails about points.
 * It greets nobody: the name would be the claiming account's, which may be a stranger's.
 */
class GuestOrderConfirmEmail extends LoyaltyEmail {

    public const ID = 'yayloyalty_guest_order_confirm';

    protected $is_capped = false;

    protected $is_counted = false;

    /** @var array<string, string> The template values of the request being sent or previewed; [] until one is prepared. */
    private $values = [];

    public function __construct() {
        $this->id           = self::ID;
        $this->title        = __( 'Confirm a guest order', 'yayloyalty' );
        $this->description  = __( 'Sent when a customer claims the points of a guest order, so its buyer can confirm it.', 'yayloyalty' );
        $this->email_group  = Emails::GROUP_POINTS;
        $this->manual       = true;
        $this->placeholders = [ '{order_number}' => '' ];

        add_action( Emails::GUEST_ORDER_CONFIRM_ACTION . '_notification', [ $this, 'trigger' ] );

        parent::__construct();
    }

    public function init_form_fields() {
        parent::init_form_fields();

        unset( $this->form_fields['enabled'] );
    }

    /** Always on. Keeps WooCommerce's filter. */
    public function is_enabled() {
        return apply_filters( 'woocommerce_email_enabled_' . $this->id, true, $this->object, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
    }

    public function get_default_subject() {
        return __( 'Add your order #{order_number} to your rewards', 'yayloyalty' );
    }

    public function get_default_heading() {
        return __( 'Add your order #{order_number} to your rewards', 'yayloyalty' );
    }

    /** Mails the link for the order's waiting request. The key is made here, so a queued email never holds a working one. */
    public function trigger( int $order_id ): void {
        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $user = GuestOrderClaimRequest::waiting_user( $order );

        if ( null === $user ) {
            // The account's email changed, or it was deleted, while the email waited: the request is not spent.
            GuestOrderClaimRequest::cancel( $order );

            return;
        }

        $key  = wp_generate_password( 20, false );
        $sent = false;

        try {
            // About the customer, not the order: YayMail takes an order it is handed for its own sample.
            $sent = $this->send_prepared(
                $user->ID,
                $user,
                function () use ( $order, $key ): void {
                    $this->prepare( (string) $order->get_order_number(), AccountClaimOrder::confirm_link( $order, $key ) );
                }
            );
        } finally {
            // Also when the mailer throws: a failed send must not cost the shopper their request.
            if ( $sent ) {
                GuestOrderClaimRequest::activate( $order, $key );
            } else {
                GuestOrderClaimRequest::cancel( $order );
            }
        }
    }

    public function prepare_preview(): void {
        $this->prepare( '1234', AccountMyPoints::url() );
    }

    private function prepare( string $order_number, string $url ): void {
        $this->placeholders['{order_number}'] = $order_number;

        $color = (string) get_option( 'woocommerce_email_base_color', '#720eec' );

        $this->values = [
            'order_number'   => $order_number,
            /* translators: %s: the store's name. */
            'message_text'   => sprintf( __( 'Someone signed in to %s asked to add this order to their rewards account. If that was you, click below within 24 hours. If not, ignore this email.', 'yayloyalty' ), $this->get_blogname() ),
            'cta_text'       => __( 'Add my order', 'yayloyalty' ),
            'cta_url'        => $url,
            'cta_color'      => $color,
            'cta_text_color' => wc_light_or_dark( $color, '#202020', '#ffffff' ),
        ];
    }

    /** @return array<string, string> [] until a request is prepared, so the templates show no button. */
    protected function extra_template_args(): array {
        return $this->values;
    }
}
