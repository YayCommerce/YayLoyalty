<?php
namespace YayLoyalty\Engine\Storefront;

use YayLoyalty\Engine\Earning\ProgramGate;
use YayLoyalty\Engine\Register\ScriptName;
use YayLoyalty\Helpers\DesignHelper;
use YayLoyalty\Utils\Kses;

defined( 'ABSPATH' ) || exit;

/**
 * What a merchant places on a page: the points card, "Ways to earn", "Ways to redeem" and, with Pro, the referral link
 * and the tier card, as shortcodes and blocks. They print My Account's own partials, so the theme styles them once.
 */
final class Placements {

    public const BALANCE_SHORTCODE = 'yayloyalty_balance';

    public const WAYS_TO_EARN_SHORTCODE = 'yayloyalty_ways_to_earn';

    public const WAYS_TO_REDEEM_SHORTCODE = 'yayloyalty_ways_to_redeem';

    public const REFERRAL_LINK_SHORTCODE = 'yayloyalty_referral_link';

    public const TIER_PROGRESS_SHORTCODE = 'yayloyalty_tier_progress';

    /** Filters the member's referral link: `( ?string $link, int $user_id ): ?string`, null to show none. Internal seam for Pro, not a public API. */
    public const REFERRAL_LINK_FILTER = 'yayloyalty_member_referral_link';

    /** Filters the blocks this edition adds: `( array<string, string> $blocks ): array`, block.json folder by placement. Internal seam for Pro, not a public API. */
    public const BLOCKS_FILTER = 'yayloyalty_placement_blocks';

    public const BLOCK_CATEGORY = 'yayloyalty';

    /** The blocks BLOCKS_FILTER may add, with their render callbacks. */
    private const ADDED_BLOCKS = [
        PlacementOptions::REFERRAL_LINK => 'referral_link_block',
        PlacementOptions::TIER_PROGRESS => 'tier_progress_block',
    ];

    private const EDITOR_SCRIPT_PATH = 'assets/dist/blocks/editor.js';

    /** Hooked on every request: the block editor previews through REST, which is neither admin nor front end. */
    public static function register(): void {
        add_shortcode( self::BALANCE_SHORTCODE, [ self::class, 'balance' ] );
        add_shortcode( self::WAYS_TO_EARN_SHORTCODE, [ self::class, 'ways_to_earn' ] );
        add_shortcode( self::WAYS_TO_REDEEM_SHORTCODE, [ self::class, 'ways_to_redeem' ] );
        add_shortcode( self::REFERRAL_LINK_SHORTCODE, [ self::class, 'referral_link' ] );
        add_shortcode( self::TIER_PROGRESS_SHORTCODE, [ self::class, 'tier_progress' ] );
        add_action( 'init', [ self::class, 'register_blocks' ] );
        add_filter( 'block_categories_all', [ self::class, 'add_block_category' ] );
    }

    public static function register_blocks(): void {
        $added = array_intersect_key(
            (array) apply_filters( self::BLOCKS_FILTER, [] ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.
            self::ADDED_BLOCKS
        );

        wp_register_script(
            ScriptName::BLOCKS_EDITOR_SCRIPT,
            YAYLOYALTY_PLUGIN_URL . self::EDITOR_SCRIPT_PATH,
            [ 'react', 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ],
            Launcher::asset_version( self::EDITOR_SCRIPT_PATH ),
            true
        );
        wp_set_script_translations( ScriptName::BLOCKS_EDITOR_SCRIPT, 'yayloyalty', YAYLOYALTY_PLUGIN_DIR . 'languages' );
        wp_add_inline_script( ScriptName::BLOCKS_EDITOR_SCRIPT, 'window.yayloyaltyBlockOptions = ' . wp_json_encode( self::block_options( array_keys( $added ) ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );

        self::register_block( PlacementOptions::POINTS_BALANCE, [ self::class, 'balance_block' ] );
        self::register_block( PlacementOptions::WAYS_TO_EARN, [ self::class, 'ways_to_earn_block' ] );
        self::register_block( PlacementOptions::WAYS_TO_REDEEM, [ self::class, 'ways_to_redeem_block' ] );

        foreach ( $added as $placement => $folder ) {
            self::register_block( $placement, [ self::class, self::ADDED_BLOCKS[ $placement ] ], $folder );
        }
    }

    /**
     * @param string[] $added The placements BLOCKS_FILTER adds.
     * @return array<string, array<string, string>> Block name => PlacementOptions::controls().
     */
    private static function block_options( array $added ): array {
        $options = [];

        foreach ( array_merge( [ PlacementOptions::POINTS_BALANCE, PlacementOptions::WAYS_TO_EARN, PlacementOptions::WAYS_TO_REDEEM, PlacementOptions::REDEEM_CARD ], $added ) as $placement ) {
            $options[ 'yayloyalty/' . $placement ] = PlacementOptions::controls( $placement );
        }

        return $options;
    }

    /**
     * Registers a placement's block, its options as the block's attributes.
     *
     * @param string   $placement A PlacementOptions placement, which is also the block's folder.
     * @param callable $render
     * @param string   $folder    The folder of its block.json; '' for this directory's blocks/.
     */
    public static function register_block( string $placement, callable $render, string $folder = '' ): void {
        register_block_type(
            '' === $folder ? __DIR__ . '/blocks/' . $placement : $folder,
            [
                'attributes'      => PlacementOptions::attributes( $placement ),
                'render_callback' => $render,
            ]
        );
    }

    /**
     * @param array<int, array{slug: string, title: string}> $categories
     * @return array<int, array{slug: string, title: string}>
     */
    public static function add_block_category( array $categories ): array {
        if ( in_array( self::BLOCK_CATEGORY, array_column( $categories, 'slug' ), true ) ) {
            return $categories;
        }

        return array_merge(
            [
                [
                    'slug'  => self::BLOCK_CATEGORY,
                    'title' => 'YayLoyalty',
                ],
            ],
            $categories
        );
    }

    /**
     * [yayloyalty_balance]: the points card, or a sign-in link for a guest.
     *
     * @param mixed $atts The shortcode's or block's attributes.
     */
    public static function balance( $atts = [] ): string {
        $yayloyalty_options = PlacementOptions::read( PlacementOptions::POINTS_BALANCE, $atts );

        return self::render(
            static function () use ( $yayloyalty_options ): void {
                $yayloyalty_card = AccountMyPoints::card_view( get_current_user_id() );

                if ( null !== $yayloyalty_card['payload']['member'] ) {
                    if ( ! $yayloyalty_options['show_pending'] ) {
                        $yayloyalty_card['payload']['member']['pending'] = 0;
                    }

                    if ( ! $yayloyalty_options['show_expiry'] ) {
                        $yayloyalty_card['payload']['member']['expires_at'] = null;
                    }
                }

                require __DIR__ . '/templates/points-card.php';
            }
        );
    }

    /**
     * [yayloyalty_ways_to_earn]: the earning rules this viewer can use.
     *
     * @param mixed $atts The shortcode's or block's attributes.
     */
    public static function ways_to_earn( $atts = [] ): string {
        $yayloyalty_options = PlacementOptions::read( PlacementOptions::WAYS_TO_EARN, $atts );

        return self::render(
            static function () use ( $yayloyalty_options ): void {
                $user_id         = get_current_user_id();
                $yayloyalty_earn = LauncherEarnRules::for_viewer( LauncherPayload::for_user( DesignHelper::get_design(), $user_id ), $user_id );

                // An account outside the program gets nothing, not a card that blames the store.
                if ( LauncherEarnRules::is_empty( $yayloyalty_earn ) ) {
                    if ( Launcher::viewer_can_earn( $user_id ) ) {
                        $yayloyalty_no_ways = 'earn';
                        require __DIR__ . '/templates/no-ways-card.php';
                    }

                    return;
                }

                // Without rows the limit line is the whole list.
                if ( ! $yayloyalty_options['show_limit'] && [] !== $yayloyalty_earn['rows'] ) {
                    $yayloyalty_earn['limit_line'] = '';
                }

                require __DIR__ . '/templates/ways-to-earn.php';
            }
        );
    }

    /**
     * [yayloyalty_ways_to_redeem]: the points discount and the offers, as My Account lists them (the Design tab's
     * reward-catalog switch hides offers in the launcher only). Nothing for a shopper checkout would refuse.
     *
     * @param mixed $atts The shortcode's or block's attributes.
     */
    public static function ways_to_redeem( $atts = [] ): string {
        $yayloyalty_options = PlacementOptions::read( PlacementOptions::WAYS_TO_REDEEM, $atts );

        return self::render(
            static function () use ( $yayloyalty_options ): void {
                $user_id            = get_current_user_id();
                $yayloyalty_payload = LauncherPayload::for_user( DesignHelper::get_design(), $user_id );

                // As in ways_to_earn(): an account outside the program gets nothing.
                if ( LauncherPayload::redeem_is_empty( $yayloyalty_payload ) ) {
                    if ( Launcher::viewer_can_earn( $user_id ) ) {
                        $yayloyalty_no_ways = 'redeem';
                        require __DIR__ . '/templates/no-ways-card.php';
                    }

                    return;
                }

                if ( ! $yayloyalty_options['show_discount'] ) {
                    $yayloyalty_payload['redeem'] = null;
                }

                if ( ! $yayloyalty_options['show_rewards'] ) {
                    $yayloyalty_payload['offers'] = [];
                }

                require __DIR__ . '/templates/ways-to-redeem.php';
            }
        );
    }

    /**
     * [yayloyalty_referral_link]: the member's referral link with Copy link. Nothing in Lite, which has no referral program.
     *
     * @param mixed $atts The shortcode's or block's attributes.
     */
    public static function referral_link( $atts = [] ): string {
        $yayloyalty_options = PlacementOptions::read( PlacementOptions::REFERRAL_LINK, $atts );

        return self::render(
            static function () use ( $yayloyalty_options ): void {
                $yayloyalty_referral_link = apply_filters( self::REFERRAL_LINK_FILTER, null, get_current_user_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.

                if ( ! is_string( $yayloyalty_referral_link ) || '' === $yayloyalty_referral_link ) {
                    return;
                }

                require __DIR__ . '/templates/placed-referral-link.php';
            }
        );
    }

    /**
     * [yayloyalty_tier_progress]: the member's tier, its multiplier and progress to the next tier. Nothing for a guest,
     * an account outside the program or a member with no tier, nor in Lite, which has no tiers.
     *
     * @param mixed $atts The shortcode's or block's attributes.
     */
    public static function tier_progress( $atts = [] ): string {
        $yayloyalty_options = PlacementOptions::read( PlacementOptions::TIER_PROGRESS, $atts );

        return self::render(
            static function () use ( $yayloyalty_options ): void {
                $user_id = get_current_user_id();

                if ( $user_id < 1 || ! Launcher::viewer_can_earn( $user_id ) ) {
                    return;
                }

                $yayloyalty_tier = AccountMyPoints::member_tier( $user_id );

                if ( null === $yayloyalty_tier || null === $yayloyalty_tier['name'] ) {
                    return;
                }

                require __DIR__ . '/templates/placed-tier-progress.php';
            }
        );
    }

    /**
     * The "Points balance" block: [yayloyalty_balance] in the block's wrapper.
     *
     * @param mixed $attributes
     */
    public static function balance_block( $attributes = [] ): string {
        return self::in_block_wrapper( self::balance( $attributes ) );
    }

    /**
     * The "Ways to earn" block: [yayloyalty_ways_to_earn] in the block's wrapper.
     *
     * @param mixed $attributes
     */
    public static function ways_to_earn_block( $attributes = [] ): string {
        return self::in_block_wrapper( self::ways_to_earn( $attributes ) );
    }

    /**
     * The "Ways to redeem" block: [yayloyalty_ways_to_redeem] in the block's wrapper.
     *
     * @param mixed $attributes
     */
    public static function ways_to_redeem_block( $attributes = [] ): string {
        return self::in_block_wrapper( self::ways_to_redeem( $attributes ) );
    }

    /**
     * The "Referral link" block: [yayloyalty_referral_link] in the block's wrapper.
     *
     * @param mixed $attributes
     */
    public static function referral_link_block( $attributes = [] ): string {
        return self::in_block_wrapper( self::referral_link( $attributes ) );
    }

    /**
     * The "Tier progress" block: [yayloyalty_tier_progress] in the block's wrapper.
     *
     * @param mixed $attributes
     */
    public static function tier_progress_block( $attributes = [] ): string {
        return self::in_block_wrapper( self::tier_progress( $attributes ) );
    }

    public static function in_block_wrapper( string $html ): string {
        return '' === $html ? '' : sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
    }

    /**
     * A placement's HTML in the tab's wrapper; '' while the program is off, when there is nothing to show,
     * or when it fails, which costs only this placement.
     *
     * @param callable $output Prints the partial.
     */
    private static function render( callable $output ): string {
        if ( ! ProgramGate::storefront_enabled() ) {
            return '';
        }

        $html = trim( (string) OutputCapture::capture( $output, 'Placements' ) );

        if ( '' === $html ) {
            return '';
        }

        wp_enqueue_style( ScriptName::ACCOUNT_STYLE );

        return '<div class="yayloyalty-account yayloyalty-placement">' . wp_kses( $html, Kses::storefront() ) . '</div>';
    }
}
