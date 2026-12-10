<?php
namespace YayLoyalty\Pro\Storefront;

use YayLoyalty\Engine\Points\ContextFactory as EarnContextFactory;
use YayLoyalty\Engine\Redemption\ProgramGate;
use YayLoyalty\Engine\Redemption\RedemptionService;
use YayLoyalty\Engine\Redemption\RewardCoupons;
use YayLoyalty\Engine\Rewards\Context;
use YayLoyalty\Engine\Rewards\Result;
use YayLoyalty\Engine\Storefront\LauncherCopy;
use YayLoyalty\Engine\Storefront\LauncherPayload;
use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Engine\Storefront\RedeemCard;
use YayLoyalty\Enums\RewardType;
use YayLoyalty\Helpers\SettingsHelper;
use YayLoyalty\Models\Reward;
use YayLoyalty\Repositories\RewardRepository;
use YayLoyalty\Utils\CurrencyRate;

defined( 'ABSPATH' ) || exit;

/**
 * The card's reward rows: one checkbox row per reward RedemptionService::reward_options() offers, listed after the
 * Points discount row and ticked to apply: its name and cost only. Draws only; redeem.js posts the ticked ids and
 * the server answers a new card. It also lists the same rewards, with a one-line description, under "Ways to
 * redeem" in the launcher and My Account.
 *
 * A reward whose conditions the shopper doesn't meet is hidden from both. The card learns that from the quote
 * (reward_options() drops it, unless it is already applied); the launcher and My Account have no quote, so
 * redeem_offers() asks the same `yayloyalty_reward_conditions_match` filter directly.
 */
final class RewardsPanel {

    /** Called once by YayLoyaltyPro::boot(). */
    public function register(): void {
        add_filter( RedeemCard::ROWS_FILTER, [ $this, 'rows' ], 10, 2 );
        add_filter( LauncherPayload::REDEEM_OFFERS_FILTER, [ $this, 'redeem_offers' ], 10, 3 );
        add_filter( PlacementOptions::OPTIONS_FILTER, [ $this, 'placement_options' ], 10, 2 );
    }

    /**
     * "Ways to earn" can hide the daily limit, "Ways to redeem" the points discount and the rewards.
     *
     * @param string[] $names
     * @param string   $placement A PlacementOptions placement.
     * @return string[]
     */
    public function placement_options( array $names, string $placement ): array {
        if ( PlacementOptions::WAYS_TO_EARN === $placement ) {
            return array_merge( $names, [ 'show_limit' ] );
        }

        return PlacementOptions::WAYS_TO_REDEEM === $placement ? array_merge( $names, [ 'show_discount', 'show_rewards' ] ) : $names;
    }

    /**
     * Appends every live catalog reward, in `sort_order`, whose conditions the member meets, whatever their
     * balance. A guest gets every reward, a conditional one with one fixed line, so a cached guest page is the
     * same for everyone.
     *
     * @param array<int, array{name: string, cost: int, text: string}> $offers
     * @param string                                                   $now     UTC MySQL datetime.
     * @param int|null                                                 $user_id The member; null for a guest and the Design preview.
     * @return array<int, array{name: string, cost: int, text: string}>
     */
    public function redeem_offers( array $offers, string $now, ?int $user_id = null ): array {
        $ctx = null === $user_id ? null : self::listing_context( $user_id, $now );

        foreach ( ( new RewardRepository() )->live_of_types( RewardType::catalog_types(), $now ) as $reward ) {
            if ( null === $ctx ) {
                $offer = LauncherPayload::offer( $reward );

                if ( $reward->has_conditions() ) {
                    $offer['text'] = __( 'For selected customers', 'yayloyalty' );
                }

                $offers[] = $offer;
            } elseif ( apply_filters( 'yayloyalty_reward_conditions_match', true, $reward, $ctx ) ) {
                $offers[] = LauncherPayload::offer( $reward );
            }
        }

        return $offers;
    }

    /** A cart-less claim for $user_id with an unbounded balance, so only the conditions decide. */
    private static function listing_context( int $user_id, string $now ): Context {
        $currency = CurrencyRate::current();

        return new Context(
            $user_id,
            PHP_INT_MAX,
            null,
            null,
            $currency,
            $now,
            static fn() => EarnContextFactory::customer_facts( $user_id, $now ),
            null,
            CurrencyRate::rate( $currency )
        );
    }

    /**
     * Appends one row's HTML per reward to the card's rows, each its own list item. Unchanged when there is no
     * option, or when every option is refused by a program gate.
     *
     * @param string[] $rows
     * @param array    $context RedeemCard::ROWS_FILTER's context.
     * @return string[]
     */
    public function rows( array $rows, array $context ): array {
        $service = $context['service'] ?? null;
        $cart    = $context['cart'] ?? null;

        if ( ! $service instanceof RedemptionService || ! $cart instanceof \WC_Cart ) {
            return $rows;
        }

        $user_id = (int) $context['user_id'];
        $balance = (int) $context['balance'];
        // A reward the shopper's conditions exclude is not theirs to see.
        $options = array_filter(
            $service->reward_options( $cart, $user_id ),
            static function ( array $option ): bool {
                return Result::REASON_CONDITIONS_NOT_MET !== $option['quote']->get_reason();
            }
        );

        if ( [] === $options || self::is_refused( $options ) ) {
            return $rows;
        }

        foreach ( self::row_views( $options, $service->applied_reward_costs( $cart, $user_id ), $balance, $service, $cart ) as $row ) {
            $rows[] = self::template( $row );
        }

        return $rows;
    }

    /** @param array<int, array{reward: Reward, quote: Result}> $options */
    private static function is_refused( array $options ): bool {
        // A program gate refuses the shopper, not a reward.
        foreach ( $options as $option ) {
            if ( ! in_array( $option['quote']->get_reason(), ProgramGate::REASONS, true ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * What each row prints. A row the server refuses is `denied`, with its `reason` in words. A row that is not
     * applied and would take the applied rewards past the balance is `is_short`, re-enabled by redeem.js as other ticks drop.
     *
     * @param array<int, array{reward: Reward, quote: Result}> $options
     * @param array<int, int>                                  $applied RedemptionService::applied_reward_costs().
     * @return array<int, array{id: int, name: string, cost: int, is_applied: bool, is_denied: bool, is_short: bool, reason: string}>
     */
    private static function row_views( array $options, array $applied, int $balance, RedemptionService $service, \WC_Cart $cart ): array {
        $rows  = [];
        $spent = array_sum( $applied );

        foreach ( $options as $reward_id => $option ) {
            $reward     = $option['reward'];
            $cost       = (int) $reward->get_cost_points();
            $is_applied = isset( $applied[ $reward_id ] );
            $is_denied  = ! $option['quote']->is_allowed();

            $rows[] = [
                'id'         => (int) $reward_id,
                'name'       => $reward->get_name(),
                'cost'       => $cost,
                'is_applied' => $is_applied,
                'is_denied'  => $is_denied,
                'is_short'   => ! $is_denied && ! $is_applied && $spent + $cost > $balance,
                'reason'     => $is_denied ? self::reason( $option['quote'], $reward, $service, $cart ) : '',
            ];
        }

        return $rows;
    }

    /** Why the server refuses the reward, in words; a minimum spend says how much more the cart needs. */
    private static function reason( Result $quote, Reward $reward, RedemptionService $service, \WC_Cart $cart ): string {
        if ( Result::REASON_INSUFFICIENT_BALANCE === $quote->get_reason() ) {
            /* translators: %s: the store's points label, as "Points". */
            return sprintf( __( 'Not enough %s for this reward', 'yayloyalty' ), SettingsHelper::points_label_plural() );
        }

        $message = RedemptionService::message_for( $quote->get_reason() );

        if ( RewardCoupons::REASON_MIN_ORDER !== $quote->get_reason() ) {
            return $message;
        }

        $minimum = (float) ( $service->coupon_props_of( $reward )['minimum_amount'] ?? 0 );

        return sprintf( $message, LauncherCopy::money( max( 0.0, $minimum - RewardCoupons::displayed_subtotal( $cart ) ) ) );
    }

    private static function template( array $view ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the included template reads $view.
        ob_start();
        include __DIR__ . '/templates/rewards-panel.php';

        return (string) ob_get_clean();
    }
}
