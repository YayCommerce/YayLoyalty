<?php
namespace YayLoyalty\Integrations\YayMatik;

defined( 'ABSPATH' ) || exit;

/** Registers YayLoyalty's module on `yaymatik_register`. */
final class Declarations {

    /** @var Adapter */
    private $adapter;

    public function __construct( Adapter $adapter ) {
        $this->adapter = $adapter;
    }

    /**
     * @param \YayMatik\Extension\Registrar $registrar
     */
    public function register( $registrar ): void {
        $module = $registrar->module(
            [
                'id'           => 'yayloyalty',
                'label'        => 'YayLoyalty',
                'description'  => __( 'Reward points and tiers.', 'yayloyalty' ),
                'logo'         => YAYLOYALTY_PLUGIN_URL . 'assets/images/logo/yayloyalty-mark.svg',
                'requires_api' => '1.1',
            ]
        );
        if ( ! $module->ok() ) {
            return;
        }

        ( new TriggerListeners() )->register();
        $handover = new Handover();
        $handover->register();

        if ( method_exists( $module, 'feature' ) ) {
            $module->feature(
                Handover::EXPIRING_FEATURE,
                [
                    'label'        => __( 'Points expiring soon email', 'yayloyalty' ),
                    'triggers'     => [ 'yayloyalty_points_expiring' ],
                    'settings_url' => admin_url( 'admin.php?page=yayloyalty#/settings/emails' ),
                    'draft'        => [ $handover, 'points_expiring_draft' ],
                    'ideas'        => [
                        __( 'Add a coupon when many points are about to expire', 'yayloyalty' ),
                        __( 'Send a second reminder 2 days before they expire', 'yayloyalty' ),
                        __( 'Give your top tier a different message', 'yayloyalty' ),
                    ],
                ]
            );
            // The referral payout and Birthday points emails exist only in PRO.
            if ( $this->adapter->is_pro() ) {
                $module->feature(
                    Handover::REFERRAL_FEATURE,
                    [
                        'label'        => __( 'Points earned email for referral rewards', 'yayloyalty' ),
                        'triggers'     => [ 'yayloyalty_referral_points_rewarded' ],
                        'settings_url' => admin_url( 'admin.php?page=yayloyalty#/referral/settings' ),
                        'ideas'        => [
                            __( 'Add a coupon to thank them for the referral', 'yayloyalty' ),
                            __( 'Invite them to refer another friend', 'yayloyalty' ),
                        ],
                    ]
                );
                $module->feature(
                    Handover::BIRTHDAY_FEATURE,
                    [
                        'label'        => __( 'Birthday points email', 'yayloyalty' ),
                        'triggers'     => [ 'yayloyalty_birthday_points' ],
                        'settings_url' => admin_url( 'admin.php?page=yayloyalty#/settings/emails' ),
                        'draft'        => [ $handover, 'points_birthday_draft' ],
                        'ideas'        => [
                            __( 'Add a birthday coupon to the points', 'yayloyalty' ),
                            __( 'Give your top tier a bigger birthday gift', 'yayloyalty' ),
                        ],
                    ]
                );
            }
            $module->feature(
                Handover::EARNED_FEATURE,
                [
                    'label'        => __( 'Points earned email', 'yayloyalty' ),
                    'triggers'     => [ 'yayloyalty_points_earned' ],
                    'settings_url' => admin_url( 'admin.php?page=yayloyalty#/settings/emails' ),
                    'draft'        => [ $handover, 'points_earned_draft' ],
                    'ideas'        => [
                        __( 'Thank customers differently for an order, a review or signing up', 'yayloyalty' ),
                        __( 'Add a coupon when they earn many points at once', 'yayloyalty' ),
                        __( 'Give your top tier a different message', 'yayloyalty' ),
                    ],
                ]
            );
        }

        $module->data_fields(
            'customer',
            [
                'yayloyalty_points' => [
                    'label'  => __( 'Points balance', 'yayloyalty' ),
                    'type'   => 'number',
                    'value'  => [ $this->adapter, 'customer_points' ],
                    'sample' => 340,
                ],
                'yayloyalty_tier'   => [
                    'label'   => __( 'Loyalty tier', 'yayloyalty' ),
                    'type'    => 'enum',
                    'options' => [ $this->adapter, 'tier_options' ],
                    'value'   => [ $this->adapter, 'customer_tier' ],
                    'sample'  => 'silver',
                ],
            ]
        );

        $module->trigger(
            'yayloyalty_points_earned',
            [
                'label'        => __( 'Customer earned points', 'yayloyalty' ),
                'description'  => __( 'Starts when a customer earns points for an action: an order, a review, signing up, sharing, a milestone or a renewal. Birthday and referral points have their own triggers.', 'yayloyalty' ),
                'category'     => 'customer',
                'icon'         => 'coins',
                'provides'     => [ 'customer' ],
                'facts'        => [
                    'points' => [
                        'label' => __( 'Points earned', 'yayloyalty' ),
                        'type'  => 'number',
                    ],
                    'source' => [
                        'label'   => __( 'Earned for', 'yayloyalty' ),
                        'type'    => 'enum',
                        'options' => [ $this->adapter, 'source_options' ],
                    ],
                ],
                'sample_facts' => [
                    'points' => 25,
                    'source' => 'order',
                ],
            ]
        );
        $module->trigger(
            'yayloyalty_tier_reached',
            [
                'label'        => __( 'Customer reached a tier', 'yayloyalty' ),
                'description'  => __( 'Starts when a customer moves up to a loyalty tier. (YayLoyalty PRO)', 'yayloyalty' ),
                'category'     => 'customer',
                'icon'         => 'star',
                'provides'     => [ 'customer' ],
                'facts'        => [
                    'tier' => [
                        'label'   => __( 'Tier reached', 'yayloyalty' ),
                        'type'    => 'enum',
                        'options' => [ $this->adapter, 'tier_options' ],
                    ],
                ],
                'sample_facts' => [ 'tier' => 'silver' ],
                'setup_issue'  => [ $this->adapter, 'tier_setup_issue' ],
            ]
        );
        $module->trigger(
            'yayloyalty_points_expiring',
            [
                'label'        => __( 'Points expiring soon', 'yayloyalty' ),
                'description'  => __( 'Starts when some of a customer’s points will expire soon.', 'yayloyalty' ),
                'category'     => 'customer',
                'icon'         => 'hourglass',
                'provides'     => [ 'customer' ],
                'facts'        => [
                    'points'    => [
                        'label' => __( 'Points expiring', 'yayloyalty' ),
                        'type'  => 'number',
                    ],
                    'days_left' => [
                        'label' => __( 'Days left', 'yayloyalty' ),
                        'type'  => 'number',
                    ],
                ],
                'sample_facts' => [
                    'points'    => 150,
                    'days_left' => 7,
                ],
            ]
        );

        $module->trigger(
            'yayloyalty_birthday_points',
            [
                'label'        => __( 'Customer got birthday points', 'yayloyalty' ),
                'description'  => __( 'Starts when a customer gets their birthday points from a birthday campaign. (YayLoyalty PRO)', 'yayloyalty' ),
                'category'     => 'customer',
                'icon'         => 'calendar',
                'provides'     => [ 'customer' ],
                'facts'        => [
                    'points' => [
                        'label' => __( 'Birthday points', 'yayloyalty' ),
                        'type'  => 'number',
                    ],
                ],
                'sample_facts' => [ 'points' => 100 ],
                'setup_issue'  => [ $this->adapter, 'birthday_setup_issue' ],
            ]
        );

        $module->trigger(
            'yayloyalty_referred_friend_signed_up',
            [
                'label'       => __( 'Referred friend signed up', 'yayloyalty' ),
                'description' => __( 'Starts when someone creates an account from a customer’s referral link. The customer is the one who referred them. (YayLoyalty PRO)', 'yayloyalty' ),
                'category'    => 'customer',
                'icon'        => 'user-plus',
                'provides'    => [ 'customer' ],
                'setup_issue' => [ $this->adapter, 'referral_setup_issue' ],
            ]
        );
        $module->trigger(
            'yayloyalty_referral_points_rewarded',
            [
                'label'        => __( 'Referral points rewarded', 'yayloyalty' ),
                'description'  => __( 'Starts when a customer gets points for a friend they referred. (YayLoyalty PRO)', 'yayloyalty' ),
                'category'     => 'customer',
                'icon'         => 'gift',
                'provides'     => [ 'customer' ],
                'facts'        => [
                    'points' => [
                        'label' => __( 'Points rewarded', 'yayloyalty' ),
                        'type'  => 'number',
                    ],
                ],
                'sample_facts' => [ 'points' => 1000 ],
                'setup_issue'  => [ $this->adapter, 'referral_setup_issue' ],
            ]
        );

        $module->action(
            'yayloyalty_award_points',
            [
                'label'       => __( 'Award points', 'yayloyalty' ),
                'description' => __( 'Gives the customer reward points.', 'yayloyalty' ),
                'category'    => 'customer',
                'icon'        => 'coins',
                'needs'       => [ 'customer' ],
                'settings'    => [
                    'points' => [
                        'type'     => 'number',
                        'label'    => __( 'Points', 'yayloyalty' ),
                        'min'      => 1,
                        'required' => true,
                    ],
                ],
                /* translators: {{ config.points }}: a number; keep {{ … }} as it is. */
                'summary'     => __( 'Award {{ config.points }} points', 'yayloyalty' ),
                'outputs'     => [
                    'points_added' => [
                        'label' => __( 'Points added', 'yayloyalty' ),
                        'type'  => 'number',
                    ],
                    'balance'      => [
                        'label' => __( 'New balance', 'yayloyalty' ),
                        'type'  => 'number',
                    ],
                ],
                /* translators: {{ output.points_added }}, {{ output.balance }}: numbers; keep {{ … }} as it is. */
                'result'      => __( 'Added {{ output.points_added }} points; balance {{ output.balance }}', 'yayloyalty' ),
                'handle'      => [ $this->adapter, 'award_points' ],
            ]
        );

        $module->template(
            'yayloyalty_points_balance',
            [
                'label'            => __( 'Points balance email', 'yayloyalty' ),
                'description'      => __( 'When customers earn points, tell them what they earned and their new balance.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-11-27',
                'steps'            => [
                    [
                        'id'   => 'trigger',
                        'step' => 'yayloyalty_points_earned',
                    ],
                    self::email(
                        'email',
                        __( 'You earned {{ trigger.points }} points', 'yayloyalty' ),
                        __( 'More points for you', 'yayloyalty' ),
                        __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>You just earned {{ trigger.points }} points. Your balance is now {{ customer.yayloyalty_points }} points.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' )
                    ),
                ],
            ]
        );

        $module->template(
            'yayloyalty_tier_coupon',
            [
                'label'            => __( 'Tier reward coupon', 'yayloyalty' ),
                'description'      => __( 'When customers reach a loyalty tier, celebrate with a coupon only they can use.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-11-27',
                'steps'            => [
                    [
                        'id'   => 'trigger',
                        'step' => 'yayloyalty_tier_reached',
                    ],
                    [
                        'id'     => 'coupon',
                        'step'   => 'generate_coupon',
                        'config' => [
                            'discount_type'     => 'percent',
                            'amount'            => 15,
                            'expiry_days'       => 30,
                            'limit_to_customer' => true,
                            'code_prefix'       => 'TIER',
                        ],
                    ],
                    [
                        'id'     => 'email',
                        'step'   => 'send_email',
                        'config' => [
                            'to'      => '{{ customer.email }}',
                            'subject' => __( 'Welcome to {{ trigger.tier }}: a gift inside', 'yayloyalty' ),
                            'heading' => __( 'You reached a new tier', 'yayloyalty' ),
                            'message' => __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>You reached {{ trigger.tier }}. To celebrate, here’s a coupon just for you:</p><p>{{ steps.coupon.box }}</p>', 'yayloyalty' ),
                        ],
                    ],
                ],
            ]
        );

        $module->template(
            'yayloyalty_points_expiring',
            [
                'label'            => __( 'Points expiring reminder', 'yayloyalty' ),
                'description'      => __( 'Remind customers to use their points before they expire.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-11-27',
                'steps'            => [
                    [
                        'id'   => 'trigger',
                        'step' => 'yayloyalty_points_expiring',
                    ],
                    [
                        'id'     => 'email',
                        'step'   => 'send_email',
                        'config' => [
                            'to'      => '{{ customer.email }}',
                            'subject' => __( '{{ trigger.points }} of your points expire in {{ trigger.days_left }} days', 'yayloyalty' ),
                            'heading' => __( 'Use them before they’re gone', 'yayloyalty' ),
                            'message' => __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>{{ trigger.points }} of your points expire in {{ trigger.days_left }} days. Spend them on your next order.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' ),
                        ],
                    ],
                ],
            ]
        );

        $module->template(
            'yayloyalty_points_waiting',
            [
                'label'            => __( 'Points waiting win-back', 'yayloyalty' ),
                'description'      => __( 'Invite back customers who haven’t ordered in 90 days and still have points.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-11-27',
                'steps'            => [
                    [
                        'id'     => 'trigger',
                        'step'   => 'customer_inactive',
                        'config' => [ 'days' => 90 ],
                    ],
                    [
                        'id'     => 'check',
                        'step'   => 'condition',
                        'config' => [
                            'match' => 'all',
                            'rules' => [
                                [
                                    'field'    => 'customer.yayloyalty_points',
                                    'operator' => 'greater_than',
                                    'value'    => '0',
                                ],
                            ],
                        ],
                        'then'   => [
                            [
                                'id'     => 'email',
                                'step'   => 'send_email',
                                'config' => [
                                    'to'      => '{{ customer.email }}',
                                    'subject' => __( 'Your {{ customer.yayloyalty_points }} points are waiting', 'yayloyalty' ),
                                    'heading' => __( 'We kept your points', 'yayloyalty' ),
                                    'message' => __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>You still have {{ customer.yayloyalty_points }} points. Come back and spend them on your next order.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' ),
                                ],
                            ],
                        ],
                    ],
                ],
            ]
        );

        $module->template(
            'yayloyalty_points_for_action',
            [
                'label'            => __( 'Points earned for an action', 'yayloyalty' ),
                'description'      => __( 'Thank customers in their own words for each way they earn points: an order, a review, signing up or sharing.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-12-25',
                'steps'            => [
                    [
                        'id'   => 'trigger',
                        'step' => 'yayloyalty_points_earned',
                    ],
                    self::source_branch(
                        'order',
                        'order',
                        __( 'You earned {{ trigger.points }} points for your order', 'yayloyalty' ),
                        __( 'Thanks for your order', 'yayloyalty' ),
                        __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>Your order just earned you {{ trigger.points }} points. Your balance is now {{ customer.yayloyalty_points }} points.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' ),
                        [
                            self::source_branch(
                                'review',
                                'review',
                                __( 'Thanks for your review: {{ trigger.points }} points', 'yayloyalty' ),
                                __( 'Thanks for your review', 'yayloyalty' ),
                                __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>Thanks for reviewing a product. You earned {{ trigger.points }} points, and your balance is now {{ customer.yayloyalty_points }} points.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' ),
                                [
                                    self::source_branch(
                                        'signup',
                                        'signup',
                                        __( 'Welcome: {{ trigger.points }} points to start', 'yayloyalty' ),
                                        __( 'Welcome aboard', 'yayloyalty' ),
                                        __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>Thanks for creating an account. Here are {{ trigger.points }} points to start with. Spend them on your first order.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' ),
                                        [
                                            self::source_branch(
                                                'social',
                                                'social',
                                                __( 'Thanks for sharing: {{ trigger.points }} points', 'yayloyalty' ),
                                                __( 'Thanks for sharing', 'yayloyalty' ),
                                                __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>Thanks for sharing our store. You earned {{ trigger.points }} points, and your balance is now {{ customer.yayloyalty_points }} points.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' ),
                                                [
                                                    self::email(
                                                        'other_email',
                                                        __( 'You earned {{ trigger.points }} points', 'yayloyalty' ),
                                                        __( 'More points for you', 'yayloyalty' ),
                                                        __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>You just earned {{ trigger.points }} points. Your balance is now {{ customer.yayloyalty_points }} points.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' )
                                                    ),
                                                ]
                                            ),
                                        ]
                                    ),
                                ]
                            ),
                        ]
                    ),
                ],
            ]
        );

        $module->template(
            'yayloyalty_birthday_coupon',
            [
                'label'            => __( 'Birthday coupon', 'yayloyalty' ),
                'description'      => __( 'When customers get their birthday points, add a coupon only they can use. Needs a birthday points campaign in YayLoyalty PRO.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-12-25',
                'steps'            => [
                    [
                        'id'   => 'trigger',
                        'step' => 'yayloyalty_birthday_points',
                    ],
                    [
                        'id'     => 'coupon',
                        'step'   => 'generate_coupon',
                        'config' => [
                            'discount_type'     => 'percent',
                            'amount'            => 10,
                            'expiry_days'       => 30,
                            'limit_to_customer' => true,
                            'code_prefix'       => 'BDAY',
                        ],
                    ],
                    self::email(
                        'email',
                        __( 'Happy birthday, {{ customer.first_name | default: "there" }}: a gift inside', 'yayloyalty' ),
                        __( 'Happy birthday', 'yayloyalty' ),
                        __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>Happy birthday! You got {{ trigger.points }} points, and here’s a coupon just for you:</p><p>{{ steps.coupon.box }}</p>', 'yayloyalty' )
                    ),
                ],
            ]
        );

        $module->template(
            'yayloyalty_referral_friend_joined',
            [
                'label'            => __( 'Your friend joined', 'yayloyalty' ),
                'description'      => __( 'Tell customers when a friend they referred creates an account, so they know the referral counted.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-12-25',
                'steps'            => [
                    [
                        'id'   => 'trigger',
                        'step' => 'yayloyalty_referred_friend_signed_up',
                    ],
                    self::email(
                        'email',
                        __( 'A friend joined from your link', 'yayloyalty' ),
                        __( 'Your friend joined', 'yayloyalty' ),
                        __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>A friend you referred just created an account from your link. You can get your referral points once their first qualifying order is confirmed.</p><p>{{ site.shop_button }}</p>', 'yayloyalty' )
                    ),
                ],
            ]
        );

        $module->template(
            'yayloyalty_referral_reward',
            [
                'label'            => __( 'Referral reward', 'yayloyalty' ),
                'description'      => __( 'When customers get points for a friend they referred, thank them with a coupon too.', 'yayloyalty' ),
                'library_category' => 'customer_lifecycle',
                'created'          => '2026-12-25',
                'steps'            => [
                    [
                        'id'   => 'trigger',
                        'step' => 'yayloyalty_referral_points_rewarded',
                    ],
                    [
                        'id'     => 'coupon',
                        'step'   => 'generate_coupon',
                        'config' => [
                            'discount_type'     => 'percent',
                            'amount'            => 10,
                            'expiry_days'       => 30,
                            'limit_to_customer' => true,
                            'code_prefix'       => 'THANKS',
                        ],
                    ],
                    self::email(
                        'email',
                        __( 'Thanks for referring a friend', 'yayloyalty' ),
                        __( 'Your referral paid off', 'yayloyalty' ),
                        __( '<p>Hi {{ customer.first_name | default: "there" }},</p><p>You got {{ trigger.points }} points for referring a friend. To say thanks, here’s a coupon just for you:</p><p>{{ steps.coupon.box }}</p>', 'yayloyalty' )
                    ),
                ],
            ]
        );
    }

    /**
     * A condition on the points' source: its email when it matches, else the next branch.
     *
     * @param array[] $otherwise
     */
    private static function source_branch( string $id, string $source, string $subject, string $heading, string $message, array $otherwise ): array {
        return [
            'id'        => $id,
            'step'      => 'condition',
            'config'    => self::source_is( $source ),
            'then'      => [ self::email( $id . '_email', $subject, $heading, $message ) ],
            'otherwise' => $otherwise,
        ];
    }

    private static function source_is( string $source ): array {
        return [
            'match' => 'all',
            'rules' => [
                [
                    'field'    => 'trigger.source',
                    'operator' => 'is',
                    'value'    => $source,
                ],
            ],
        ];
    }

    private static function email( string $id, string $subject, string $heading, string $message ): array {
        return [
            'id'     => $id,
            'step'   => 'send_email',
            'config' => [
                'to'      => '{{ customer.email }}',
                'subject' => $subject,
                'heading' => $heading,
                'message' => $message,
            ],
        ];
    }
}
