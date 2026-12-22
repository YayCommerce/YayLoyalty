<?php
namespace YayLoyalty\Engine\Storefront;

use YayLoyalty\Engine\Earning\ProgramGate as EarnProgramGate;
use YayLoyalty\Engine\Points\Context as EarnContext;
use YayLoyalty\Engine\Redemption\Adapters\StoreApiAdapter;
use YayLoyalty\Engine\Redemption\CouponProvider;
use YayLoyalty\Engine\Redemption\ProgramGate;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Redemption\SessionIntent;
use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Engine\Rewards\Clamp;
use YayLoyalty\Engine\Rewards\Result;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\CustomerReader;
use YayLoyalty\Utils\CurrencyRate;
use YayLoyalty\Utils\Log;
use YayLoyalty\Utils\Text;
use YayLoyalty\Utils\Kses;

defined( 'ABSPATH' ) || exit;

/**
 * The points card: one checkbox list, the Points discount row (which opens into its amount) then the rows
 * ROWS_FILTER adds (Pro's rewards), in one template for every place it shows. The shortcode and the action
 * print it anywhere; the classic adapter prints it in the totals tables and the Store API adapter carries the
 * same markup to the Cart and Checkout blocks. It decides nothing: every number is RedemptionService's answer,
 * and its `wc-ajax` endpoint only sets SessionIntent. It has its own plain stylesheet and reads only the
 * Design tab's cart and checkout switches.
 * The balance and a nonce are printed into the page, so the launcher's page-cache caveat applies here too.
 */
final class RedeemCard {

    public const SHORTCODE = 'yayloyalty_redeem';
    public const ACTION    = 'yayloyalty_redeem_card';

    /** Filters the rows listed after the Points discount row: `( string[] $rows, array $context ): string[]`. */
    public const ROWS_FILTER = 'yayloyalty_redeem_card_rows';

    /** The `wc-ajax` endpoint the card's ticks and points field post to on pages without the blocks, and the nonce action it checks. */
    private const AJAX_ENDPOINT = 'yayloyalty_redeem';
    private const NONCE_ACTION  = 'yayloyalty-redeem';

    /** The read-only `wc-ajax` endpoint placed cards redraw from, and how many cards it answers at most. */
    private const REFRESH_ENDPOINT = 'yayloyalty_redeem_cards';
    private const MAX_CARDS        = 20;

    /** The clamp bounds the card explains: every one, since a typed amount can be lowered by any of them. */
    private const EXPLAINED_BOUNDS = [ Clamp::BOUND_BALANCE, Clamp::BOUND_REWARD_MAX, Clamp::BOUND_CART, Clamp::BOUND_STEP, Clamp::BOUND_REWARD_MIN ];

    private RedemptionService $service;

    private SessionIntent $intent;

    private CustomerReader $customers;

    /** @var string[]|null This request's dropped rewards, taken from the session at the first render; null before. */
    private ?array $dropped = null;

    public function __construct( RedemptionService $service, SessionIntent $intent, CustomerReader $customers ) {
        $this->service   = $service;
        $this->intent    = $intent;
        $this->customers = $customers;
    }

    /** Called once at boot by the plugin. */
    public function register(): void {
        add_shortcode( self::SHORTCODE, [ $this, 'shortcode' ] );
        add_action( self::ACTION, [ $this, 'render' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_on_cart_pages' ] );
        add_action( 'wc_ajax_' . self::AJAX_ENDPOINT, [ $this, 'on_apply' ] );
        add_action( 'wc_ajax_' . self::REFRESH_ENDPOINT, [ $this, 'on_refresh' ] );
        add_action( 'init', [ $this, 'register_block' ] );
    }

    /** The "Redeem card" block, which shows wherever it is placed, whatever Design › Visibility says. */
    public function register_block(): void {
        Placements::register_block( PlacementOptions::REDEEM_CARD, [ $this, 'block' ] );
    }

    /**
     * The "Redeem card" block: [yayloyalty_redeem] in the block's wrapper; '' when the card renders nothing.
     *
     * @param mixed $attributes
     */
    public function block( $attributes = [] ): string {
        return Placements::in_block_wrapper( $this->shortcode( $attributes ) );
    }

    /**
     * The card's changes on pages without the blocks: POST `security` and `rewards`, comma-separated reward ids
     * (present and empty clears them), `points` (0 removes), or both. Postcondition: SessionIntent::apply() with
     * whichever is present, then one totals run, so the coupon provider puts the coupons on or takes them off,
     * and the card's new HTML and version are answered, with a placed card's `options` when posted. Never clamps
     * and never touches a coupon.
     */
    public function on_apply(): void {
        check_ajax_referer( self::NONCE_ACTION, 'security' );

        $cart = RedemptionService::cart();

        if ( null === $cart ) {
            wp_send_json_error();
        }

        $this->intent->apply(
            isset( $_POST['rewards'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['rewards'] ) ) ) ) : null,
            isset( $_POST['points'] ) ? absint( wp_unslash( $_POST['points'] ) ) : null
        );

        $cart->calculate_totals();

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; PlacementOptions::read() sanitizes it.
        wp_send_json_success( $this->answer( isset( $_POST['options'] ) ? wp_unslash( $_POST['options'] ) : '' ) );
    }

    /**
     * Every placed card as it is now: POST `security` and `cards`, each card's options as JSON, answered in order
     * ('' HTML for a card that shows nothing).
     */
    public function on_refresh(): void {
        check_ajax_referer( self::NONCE_ACTION, 'security' );

        // dropped_once() would take the removed rewards out of the session; they wait for the page's own next render.
        $this->dropped = [];
        $cart          = RedemptionService::cart();

        if ( null !== $cart ) {
            // Saving writes the whole session, which could undo an apply running beside this.
            remove_action( 'shutdown', [ WC()->session, 'save_data' ], 20 );
            // Pricing plugins set a product's price only during a totals run.
            $cart->calculate_totals();
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; PlacementOptions::read() sanitizes it.
        $cards = isset( $_POST['cards'] ) && is_array( $_POST['cards'] ) ? array_slice( wp_unslash( $_POST['cards'] ), 0, self::MAX_CARDS ) : [];

        wp_send_json_success( [ 'cards' => array_map( [ $this, 'answer' ], array_values( $cards ) ) ] );
    }

    /**
     * A card as both endpoints answer it.
     *
     * @param mixed $options The card's options as posted JSON; anything else shows everything.
     * @return array{html: string, version: string}
     */
    private function answer( $options ): array {
        $html = $this->html( PlacementOptions::read( PlacementOptions::REDEEM_CARD, is_string( $options ) ? json_decode( $options, true ) : null ) );

        return [
            'html'    => $html,
            'version' => self::version( $html ),
        ];
    }

    /** The `yayloyalty_redeem_card` action: prints the card where a theme or a page builder calls it. */
    public function render(): void {
        echo wp_kses( $this->shortcode(), Kses::storefront() );
    }

    /**
     * The [yayloyalty_redeem] shortcode: the card, escaped, in a wrapper carrying its options, version() and where it refreshes from.
     * On an empty cart the wrapper prints empty, so redeem.js can fill it when a product is added.
     *
     * @param mixed $atts The shortcode's or block's attributes.
     */
    public function shortcode( $atts = [] ): string {
        $options = PlacementOptions::read( PlacementOptions::REDEEM_CARD, $atts );
        $html    = $this->html( $options );

        if ( '' === $html ) {
            $cart = RedemptionService::cart();

            if ( null === $cart || ! $cart->is_empty() || ! EarnProgramGate::storefront_enabled() ) {
                return '';
            }

            self::enqueue_assets();
        }

        return sprintf(
            '<div data-yl-redeem-placed data-options="%1$s" data-version="%2$s" data-refresh-endpoint="%3$s" data-refresh-nonce="%4$s">%5$s</div>',
            esc_attr( (string) wp_json_encode( $options, JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_APOS ) ),
            esc_attr( self::version( $html ) ),
            esc_url( \WC_AJAX::get_endpoint( self::REFRESH_ENDPOINT ) ),
            esc_attr( wp_create_nonce( self::NONCE_ACTION ) ),
            $html
        );
    }

    /**
     * The card alone, escaped.
     *
     * @param array $options PlacementOptions::read()'s answer; [] shows everything.
     */
    public function html( array $options = [] ): string {
        return wp_kses( $this->markup( $options ), Kses::storefront() );
    }

    /** A hash of the card's HTML without the id wp_unique_id() gave it. */
    private static function version( string $html ): string {
        return md5( (string) preg_replace( '/yayloyalty-redeem-\d+-list/', '', $html ) );
    }

    /**
     * Cart and checkout always carry the card, so its assets load in the head there rather than late from markup().
     * Not on the checkout's order-pay and order-received endpoints, which never draw it.
     */
    public function enqueue_on_cart_pages(): void {
        if ( ! function_exists( 'is_cart' ) || ! EarnProgramGate::storefront_enabled() ) {
            return;
        }

        $visibility = DesignHelper::get_design()['visibility'];

        if ( is_cart() ? ! empty( $visibility['show_redeem_cart'] ) : ( is_checkout() && ! empty( $visibility['show_redeem_checkout'] ) && ! is_wc_endpoint_url( 'order-pay' ) && ! is_wc_endpoint_url( 'order-received' ) ) ) {
            self::enqueue_assets();
        }
    }

    /**
     * For a page drawing the Cart or Checkout block: the card's assets and the slot fill that shows it
     * (redeem-blocks.js). The script is handed the Store API names it reads and posts to, the coupon's code and
     * the label its totals row reads on the blocks, so none of them is written a second time in JS.
     *
     * @param Reward|null $reward The live flexible reward, whose code and name the totals row reads; null for the fallback.
     * @param bool        $show   Whether the slot fill draws the card: the page's Design › Visibility switch.
     */
    public static function enqueue_block_assets( ?Reward $reward = null, bool $show = true ): void {
        if ( ! EarnProgramGate::storefront_enabled() ) {
            return;
        }

        self::enqueue_assets();

        wp_enqueue_script(
            ScriptName::STOREFRONT_REDEEM_BLOCKS_SCRIPT,
            YAYLOYALTY_PLUGIN_URL . 'assets/storefront/redeem-blocks.js',
            [ 'wp-element', 'wp-plugins', 'wp-data', 'wc-blocks-checkout' ],
            Launcher::asset_version( 'assets/storefront/redeem-blocks.js' ),
            [ 'in_footer' => true ]
        );
        wp_add_inline_script(
            ScriptName::STOREFRONT_REDEEM_BLOCKS_SCRIPT,
            'window.yayloyaltyRedeemBlocks = ' . wp_json_encode(
                [
                    'namespace' => StoreApiAdapter::EXT_NAMESPACE,
                    'callback'  => StoreApiAdapter::CALLBACK,
                    'code'      => null === $reward ? '' : $reward->get_coupon_code(),
                    'label'     => CouponProvider::display_label( $reward ),
                    'show'      => $show,
                    'prefix'    => EarnContext::COUPON_CODE_PREFIX,
                ],
                JSON_HEX_TAG | JSON_HEX_AMP
            ) . ';',
            'before'
        );
    }

    /** The card's stylesheet and script, both plain files with no build step. Safe to call more than once. */
    public static function enqueue_assets(): void {
        wp_enqueue_style(
            ScriptName::STOREFRONT_REDEEM_STYLE,
            YAYLOYALTY_PLUGIN_URL . 'assets/storefront/redeem.css',
            [],
            Launcher::asset_version( 'assets/storefront/redeem.css' )
        );
        wp_enqueue_script(
            ScriptName::STOREFRONT_REDEEM_SCRIPT,
            YAYLOYALTY_PLUGIN_URL . 'assets/storefront/redeem.js',
            [],
            Launcher::asset_version( 'assets/storefront/redeem.js' ),
            [
                'in_footer' => true,
                'strategy'  => 'defer',
            ]
        );
    }

    /**
     * The card's HTML for the current shopper and cart, with its assets enqueued. A guest gets the sign-in card
     * alone, and nothing while the program is paused. A customer gets the header, then the list: the Points discount row from view(), then the rows
     * ROWS_FILTER adds. '' when nothing renders: no cart, an empty cart, neither a flexible discount nor a row to show
     * (a customer the gates refuse, a missing reward), or a failure.
     *
     * @param array $options PlacementOptions::read()'s answer; [] shows everything.
     */
    public function markup( array $options = [] ): string {
        if ( ! EarnProgramGate::storefront_allowed() ) {
            return '';
        }

        $level = ob_get_level();

        try {
            $cart = RedemptionService::cart();

            if ( null === $cart || $cart->is_empty() ) {
                return '';
            }

            $user_id = RedemptionService::shopper_id();

            if ( null === $user_id ) {
                if ( ! EarnProgramGate::program_enabled() ) {
                    return '';
                }

                // A guest gets the sign-in card whatever the cart holds, so nothing is quoted and no row is asked for.
                $guest = Result::denied( ProgramGate::REASON_NO_CUSTOMER );

                self::enqueue_assets();

                return self::template( self::view( null, $guest, $guest, 0, wc_get_price_decimals() ) + [ 'options' => $options ] + self::chrome() );
            }

            $balance = (int) $this->balance_of( $user_id );
            $quote   = $this->service->quote( $cart, $user_id );
            $view    = self::view( $balance, $quote, $this->service->ceiling( $cart, $user_id ), $this->intent->get(), wc_get_price_decimals(), CurrencyRate::rate( CurrencyRate::current() ) );
            $rows    = $this->rows( $cart, $user_id, $balance );

            if ( 'hidden' === $view['state'] && [] === $rows ) {
                $this->notice_dropped_elsewhere();

                return '';
            }

            self::enqueue_assets();

            $reward = $this->service->live_flexible_reward();
            $worth  = null === $reward || $balance <= 0 ? null : LauncherPayload::worth( $reward, $balance );

            return self::template(
                $view + [
                    'heading_balance' => $balance,
                    'worth'           => $worth,
                    'rows'            => $rows,
                    'summary'         => $this->summary( $cart, $user_id, $quote ),
                    'dropped'         => $this->dropped_once(),
                    'options'         => $options,
                ] + self::chrome()
            );
        } catch ( \Throwable $e ) {
            // The cart outranks the card: a failure here hides it, never the page.
            Log::warning( 'RedeemCard', 'not rendered: ' . $e->getMessage() );

            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }

            return '';
        }
    }

    /**
     * What the template prints for the Points discount row, from the two quotes. Pure: no WordPress or
     * WooCommerce call.
     *
     * @param int|null $balance   The shopper's balance; null for a guest.
     * @param Result   $quote     RedemptionService::quote(): what the session's request gets, net of the rewards.
     * @param Result   $ceiling   RedemptionService::ceiling(): what asking for everything gets, net of the rewards.
     * @param int      $requested SessionIntent::get(): the points the shopper asked for; 0 while the row is unticked.
     * @param int      $decimals  The charged currency's decimals.
     * @param float    $currency_rate Units of the charged currency per 1 base unit, as ContextFactory::from_cart() passes.
     * @return array{state: string} `guest` and `hidden` carry nothing else. `flexible` adds name (the reward's),
     *                              mode (auto_max or free_input), requested, points and value (applied; 0 when the quote is
     *                              refused), balance, min, effective_step (Clamp::effective_step()), max (the ceiling's
     *                              points), max_value, rate, is_disabled and bound_by.
     */
    public static function view( ?int $balance, Result $quote, Result $ceiling, int $requested, int $decimals, float $currency_rate = 1.0 ): array {
        if ( null === $balance ) {
            return [ 'state' => 'guest' ];
        }

        $reward = $ceiling->get_reward();

        if ( ! $ceiling->is_allowed() || null === $reward ) {
            return [ 'state' => 'hidden' ];
        }

        $is_auto_max = Clamp::is_auto_max( $reward );
        // An auto-max quote always asks for more than it gets, so only a typed request is ever lowered.
        $is_lowered = ! $is_auto_max
            && $quote->is_allowed()
            && $quote->get_points_requested() > $quote->get_points()
            && in_array( $quote->get_bound_by(), self::EXPLAINED_BOUNDS, true );

        $step = Clamp::effective_step( $reward, $decimals, $currency_rate );
        // Amounts move in steps from 0, so the smallest is the first step at or above the reward's minimum.
        $min = max( $step, (int) ceil( Clamp::min_of( $reward ) / $step ) * $step );
        $max = $ceiling->get_points();

        return [
            'state'          => 'flexible',
            'name'           => $reward->get_name(),
            'mode'           => $is_auto_max ? Reward::REDEMPTION_MODE_AUTO_MAX : Reward::REDEMPTION_MODE_FREE_INPUT,
            'requested'      => $requested,
            'points'         => $quote->is_allowed() ? $quote->get_points() : 0,
            'value'          => $quote->is_allowed() ? $quote->get_value() : 0.0,
            'balance'        => $balance,
            'min'            => $min,
            'effective_step' => $step,
            'max'            => $max,
            'max_value'      => $ceiling->get_value(),
            'rate'           => $ceiling->get_rate_snapshot(),
            // A ticked row stays tickable when the rewards leave it nothing, so it can be unticked; only an unticked one is shut.
            'is_disabled'    => $max < $min && $requested <= 0,
            'bound_by'       => $is_lowered ? $quote->get_bound_by() : '',
        ];
    }

    /**
     * The heading's inner HTML, escaped. A customer gets the title "Points & rewards" and a pill with the balance
     * as "9,850 Points" and, when $worth is non-null, "⇄ $98.50". The worth is the only money the heading prints,
     * and only while `cart-discount` is live. A guest (null) gets "Your rewards" alone. $options replaces or hides
     * the title and hides the pill; '' with neither.
     *
     * @param array $options PlacementOptions::read()'s answer; [] shows everything.
     */
    public static function heading( ?int $balance, ?float $worth, array $options = [] ): string {
        $title = PlacementOptions::heading(
            $options,
            null === $balance
                ? __( 'Your rewards', 'yayloyalty' )
                /* translators: %s: the store's points label, as "Points". */
                : sprintf( __( '%s & rewards', 'yayloyalty' ), SettingsHelper::points_label_plural() )
        );
        $html = '' === $title ? '' : '<span class="yayloyalty-redeem__title">' . esc_html( $title ) . '</span>';

        if ( null === $balance || ! ( $options['show_balance'] ?? true ) ) {
            return $html;
        }

        $html .= '<span class="yayloyalty-redeem__pill">';

        // points_text()'s format, with the number and the label wrapped apart so the label can sit smaller.
        $html .= '<span class="yayloyalty-redeem__balance">' . sprintf(
            /* translators: 1: number of points, 2: the store's points label, e.g. "Points". */
            esc_html( _x( '%1$s %2$s', 'points amount', 'yayloyalty' ) ),
            esc_html( SettingsHelper::format_number( $balance ) ),
            '<span class="yayloyalty-redeem__unit">' . esc_html( SettingsHelper::points_label( $balance ) ) . '</span>'
        ) . '</span>';

        if ( null !== $worth ) {
            $html .= '<span class="yayloyalty-redeem__worth"><span aria-hidden="true">⇄</span> ' . esc_html( LauncherCopy::money( $worth ) ) . '</span>';
        }

        $html .= '</span>';

        return $html;
    }

    /**
     * The rows other code lists after the Points discount row, in the order added; anything but a string is dropped.
     *
     * @return string[]
     */
    private function rows( \WC_Cart $cart, int $user_id, int $balance ): array {
        /**
         * Rows the card lists after its Points discount row; Pro adds its rewards.
         * Internal seam for Pro, not a public API. Each string is printed inside the card's list through
         * wp_kses() with Kses::storefront(), so a tag or attribute missing there is stripped.
         *
         * @param string[] $rows
         * @param array{service: RedemptionService, cart: \WC_Cart, user_id: int, balance: int} $context
         */
        $rows = apply_filters(
            self::ROWS_FILTER, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
            [],
            [
                'service' => $this->service,
                'cart'    => $cart,
                'user_id' => $user_id,
                'balance' => $balance,
            ]
        );

        return array_values( array_filter( is_array( $rows ) ? $rows : [], 'is_string' ) );
    }

    /**
     * What the card has applied, for the checkout's summary line: `points` the flexible discount's applied points plus each
     * applied reward's cost, `count` how many are applied, the flexible discount counting as one. Both 0 when nothing is.
     *
     * @return array{points: int, count: int}
     */
    private function summary( \WC_Cart $cart, int $user_id, Result $quote ): array {
        $flexible_points = $quote->is_allowed() ? $quote->get_points() : 0;
        $rewards         = $this->service->applied_reward_costs( $cart, $user_id );

        return [
            'points' => $flexible_points + array_sum( $rewards ),
            'count'  => ( $flexible_points > 0 ? 1 : 0 ) + count( $rewards ),
        ];
    }

    /**
     * The card's notice line for a picked reward the store took away; $name '' is a deleted reward, which has none.
     */
    public static function dropped_line( string $name ): string {
        if ( '' === $name ) {
            return __( 'A reward you picked is no longer available and was removed.', 'yayloyalty' );
        }

        /* translators: %s: the reward's name, as "$5 off". */
        return sprintf( __( '%s is no longer available and was removed.', 'yayloyalty' ), $name );
    }

    /**
     * The picked rewards the store took away, shown once, as WooCommerce shows its notices: the first render of a
     * request takes them out of the session, and every render of that request reuses them, so the next page load
     * has none. redeem.js keeps the notice on screen while the page refreshes the card.
     *
     * @return string[]
     */
    private function dropped_once(): array {
        if ( null === $this->dropped ) {
            $this->dropped = $this->intent->dropped();

            if ( [] !== $this->dropped ) {
                $this->intent->clear_dropped();
            }
        }

        return $this->dropped;
    }

    /** With no card to show them in, the dropped rewards' lines go to WooCommerce's notices instead, once as well. */
    public function notice_dropped_elsewhere(): void {
        foreach ( $this->dropped_once() as $name ) {
            CouponProvider::add_notice( self::dropped_line( $name ) );
        }

        // Told through WooCommerce now; a card rendered later in this request does not repeat it.
        $this->dropped = [];
    }

    /** The balance the quotes spend from, the points an unpaid order of this cart holds included. 0 for a customer with no row yet, null for a guest. */
    private function balance_of( ?int $user_id ): ?int {
        if ( null === $user_id ) {
            return null;
        }

        $customer = $this->customers->find_by_user_id( $user_id );

        return ( null === $customer ? 0 : $customer->get_balance() ) + $this->service->held_points( $user_id );
    }

    /**
     * What the template prints besides the numbers: where the card posts, and the store's money format for
     * redeem.js, which previews the discount as the points field changes.
     */
    private static function chrome(): array {
        return [
            'endpoint'    => \WC_AJAX::get_endpoint( self::AJAX_ENDPOINT ),
            'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
            'account_url' => (string) wc_get_page_permalink( 'myaccount' ),
            'money'       => [
                'decimals'     => wc_get_price_decimals(),
                'decimal_sep'  => wc_get_price_decimal_separator(),
                'thousand_sep' => wc_get_price_thousand_separator(),
                'format'       => Text::plain( get_woocommerce_price_format() ),
                'symbol'       => Text::plain( get_woocommerce_currency_symbol() ),
            ],
        ];
    }

    private static function template( array $view ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the included template reads $view.
        ob_start();
        include __DIR__ . '/templates/redeem-card.php';

        return (string) ob_get_clean();
    }
}
