---
item: R-38
title: A failed points debit leaves a payable order with the free product or shipping still at 0
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-38 A failed points debit leaves a payable order with the free product or shipping still at 0

<!-- yay:links -->
[R-38](../roadmap/v1.1.2.md#r-38-a-failed-points-debit-leaves-a-payable-order-with-the-free-product-or-shipping-still-at-0)
<!-- /yay:links -->

## In one line
When a shopper's points can't be taken at checkout, no order is left that can be paid with the reward at 0. The reward comes off the cart and the shopper is told why.

## Problem
- A shopper picks a Free product or Free shipping reward, then spends the same points elsewhere (another device or tab) before clicking Place order.
- Checkout stops with "You do not have enough Points for these rewards. Remove one and try again." But WooCommerce has already saved a Pending payment order.
- Only the reward's coupon is removed from it; the free product line and the shipping stay at 0.
- The shopper can open My Account › Orders, click Pay, and get the product or shipping free with no points spent.
- Free product and Free shipping rewards are Pro; a plain points discount is not affected.
- How others do it: none of the plugins checked charges full price for the reward. WPLoyalty, Smile and LoyaltyLion take points when the reward is claimed, so this can't happen; WPLoyalty removes the free product when its coupon goes.
- How we know: code review of v1.1.1, 2026-12-18. Confirmed in YayLoyalty's code; WooCommerce's part follows its known behaviour, and not yet reproduced on a site.

## What the user sees
1. A shopper with 1,000 points picks a 1,000-point Free product reward.
2. In another tab they spend those points, then click Place order in the first.
3. Checkout stops and says the points no longer cover the reward, so it was taken off the cart.
4. The Pending order WooCommerce already saved has the reward taken off it, so it matches the cart and nothing free is left to pay.
5. The cart now shows no free product and normal shipping; the shopper reviews it and places the order again.
6. In My Account › Orders there is no order they can pay with the product or shipping at 0.

## Rules and edge cases
- The order is blocked; it is not placed at full price.
- The reward line (free product or free shipping) is taken off the cart before the shopper sees the notice.
- The Pending order WooCommerce already saved has the reward taken off it too: the free product line and the free shipping go back to their normal price, so the order matches the cart.
- No saved order keeps a reward product or shipping at 0 without the points taken.
- Applies to classic and block Checkout.

## Out of scope
- Stopping WooCommerce from saving the Pending order at all.
- Charging full price for the reward instead of blocking.

## Done when
- [ ] When the points can't be taken at checkout, no order is placed with the reward product or shipping at 0: the reward is taken off the cart and the shopper is told why
- [ ] Checkout shows a notice saying why and takes no payment.
- [ ] After the notice, the cart has no reward line and placing the order again charges normal prices.
- [ ] The Pending order already saved has no reward product or shipping at 0, and My Account › Orders shows no order that can be paid with the reward at 0.
- [ ] The same holds on the block Checkout.

## Open questions
- None.

## For developers
- Cause: on a skipped commit `RedemptionService::commit()` only calls `$order->remove_coupon()` on loyalty codes (`includes/Engine/Redemption/RedemptionService.php:663-669`); `ClassicCheckoutAdapter.php:105-111` then throws after the order is saved Pending. The reward line keeps total 0 and the freed shipping keeps cost 0.
- The original price and cost are already on the item and rate meta (`_yayloyalty_original_price`, `_yayloyalty_original_cost`).
- Block checkout: same only if the Store API order is already pending at that hook (plausible).
