<?php
namespace YayLoyalty\Engine\Storefront;

defined( 'ABSPATH' ) || exit;

/**
 * The options of the placements, for their shortcodes, blocks and page builder elements.
 *
 * @since 1.1.1
 */
final class PlacementOptions {

    public const POINTS_BALANCE = 'points-balance';
    public const WAYS_TO_EARN   = 'ways-to-earn';
    public const WAYS_TO_REDEEM = 'ways-to-redeem';
    public const REDEEM_CARD    = 'redeem-card';
    public const REFERRAL_LINK  = 'referral-link';
    public const TIER_PROGRESS  = 'tier-progress';

    /** Filters the part options a placement offers: `( string[] $names, string $placement ): string[]`. Internal seam, not a public API. */
    public const OPTIONS_FILTER = 'yayloyalty_placement_options';

    private const PARTS = [
        self::POINTS_BALANCE => [ 'show_pending', 'show_worth', 'show_button', 'show_expiry', 'show_image' ],
        self::WAYS_TO_EARN   => [],
        self::WAYS_TO_REDEEM => [],
        self::REDEEM_CARD    => [ 'show_balance' ],
    ];

    /** Parts a placement knows but offers only through OPTIONS_FILTER. */
    private const EXTRA_PARTS = [
        self::WAYS_TO_EARN   => [ 'show_limit' ],
        self::WAYS_TO_REDEEM => [ 'show_discount', 'show_rewards' ],
    ];

    /**
     * The options a merchant can set, in display order: name => label. `title` is a text, the rest are yes/no.
     *
     * @param string $placement One of the class constants.
     * @return array<string, string>
     */
    public static function controls( string $placement ): array {
        $labels = [
            'show_title'    => __( 'Show title', 'yayloyalty' ),
            'title'         => __( 'Title', 'yayloyalty' ),
            'show_pending'  => __( 'Show pending points', 'yayloyalty' ),
            'show_worth'    => __( 'Show what the points are worth', 'yayloyalty' ),
            'show_button'   => __( 'Show button', 'yayloyalty' ),
            'show_expiry'   => __( 'Show expiry notice', 'yayloyalty' ),
            'show_image'    => __( 'Show illustration', 'yayloyalty' ),
            'show_limit'    => __( 'Show daily limit', 'yayloyalty' ),
            'show_discount' => __( 'Show points discount', 'yayloyalty' ),
            'show_rewards'  => __( 'Show rewards', 'yayloyalty' ),
            'show_balance'  => __( 'Show balance', 'yayloyalty' ),
        ];

        return array_intersect_key( $labels, array_flip( array_merge( [ 'show_title', 'title' ], self::offered( $placement ) ) ) );
    }

    /**
     * The placement's options as block attributes, the ones it doesn't offer included, so a block saved with them stays valid.
     *
     * @param string $placement One of the class constants.
     * @return array<string, array{type: string, default: mixed}>
     */
    public static function attributes( string $placement ): array {
        $attributes = [
            'title' => [
                'type'    => 'string',
                'default' => '',
            ],
        ];

        foreach ( self::known( $placement ) as $name ) {
            $attributes[ $name ] = [
                'type'    => 'boolean',
                'default' => true,
            ];
        }

        return $attributes;
    }

    /**
     * The placement's options from raw values: the title as plain text ('' for the placement's own) and a bool per
     * yes/no option. An option that isn't set, or isn't offered, shows its part.
     *
     * @param string $placement One of the class constants.
     * @param mixed  $raw       Shortcode or block attributes, or a builder's settings.
     * @return array<string, string|bool>
     */
    public static function read( string $placement, $raw ): array {
        $raw     = is_array( $raw ) ? $raw : [];
        $title   = $raw['title'] ?? '';
        $offered = array_merge( [ 'show_title' ], self::offered( $placement ) );
        $options = [ 'title' => is_string( $title ) ? sanitize_text_field( $title ) : '' ];

        foreach ( self::known( $placement ) as $name ) {
            $options[ $name ] = ! in_array( $name, $offered, true ) || ! self::is_no( $raw[ $name ] ?? null );
        }

        return $options;
    }

    /**
     * The heading a placement prints: its title option, else $fallback; '' while "Show title" is off.
     *
     * @param array|null $options read()'s answer; null outside a placement.
     */
    public static function heading( ?array $options, string $fallback ): string {
        if ( ! ( $options['show_title'] ?? true ) ) {
            return '';
        }

        $title = $options['title'] ?? '';

        return '' === $title ? $fallback : $title;
    }

    /** @param mixed $value */
    private static function is_no( $value ): bool {
        return false === $value || ( is_string( $value ) && in_array( strtolower( trim( $value ) ), [ 'no', 'false' ], true ) );
    }

    /** @return string[] */
    private static function known( string $placement ): array {
        return array_merge( [ 'show_title' ], self::PARTS[ $placement ] ?? [], self::EXTRA_PARTS[ $placement ] ?? [] );
    }

    /** @return string[] */
    private static function offered( string $placement ): array {
        /**
         * The part options a placement offers; Pro adds the ones for its rewards and its daily limit.
         *
         * @since 1.1.1
         *
         * @param string[] $names
         * @param string   $placement One of the class constants.
         */
        $names = apply_filters( self::OPTIONS_FILTER, self::PARTS[ $placement ] ?? [], $placement ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant holds the prefixed name; the sniff cannot read it.

        return array_values( array_intersect( self::known( $placement ), (array) $names ) );
    }
}
