---
item: R-38
title: A failed points debit leaves a payable order with the free product or shipping still at 0
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-38 A failed points debit leaves a payable order with the free product or shipping still at 0

<!-- yay:links -->
[R-38](../roadmap/v1.1.2.md#r-38-a-failed-points-debit-leaves-a-payable-order-with-the-free-product-or-shipping-still-at-0)
<!-- /yay:links -->

## In one line
When a shopper's points can't be taken at checkout, the unpaid order left behind charges full price for the reward's free product and shipping. Nothing free without points.

## Problem
- A shopper picks a Free product or Free shipping reward, then spends the same points elsewhere (another device or tab) before clicking Place order.
- Checkout stops with "You do not have enough Points for these rewards. Remove one and try again." But WooCommerce has already saved a Pending payment order.
- Only the reward's coupon is removed from it; the free product line and the shipping stay at 0.
- The shopper can open My Account › Orders, click Pay, and get the product or shipping free with no points spent.
- Free product and Free shipping rewards are Pro; a plain points discount is not affected.
- How we know: code review of v1.1.1, 2026-12-18. Confirmed in YayLoyalty's code; WooCommerce's part follows its known behaviour, and not yet reproduced on a site.

## What the user sees
1. A shopper with 1,000 points picks a 1,000-point Free product reward.
2. In another tab they spend those points, then click Place order in the first.
3. Checkout shows "You do not have enough Points for these rewards. Remove one and try again."
4. In My Account › Orders, the Pending payment order shows the product and shipping at their normal prices.
5. Paying it charges that full price; no points are taken.

## Rules and edge cases
- The left-behind order carries no loyalty discount of any kind.
- The free product line is charged at the price it had before the reward.
- Shipping is charged at the rate's cost before the reward.
- Applies to classic and block Checkout.
- Orders already left this way before 1.1.2 are not repaired.

## Out of scope
- Stopping WooCommerce from saving the Pending order at all.
- Repairing orders already left this way.

## Done when
- [ ] When the points can't be taken at checkout, the pending order left behind charges the full price for the reward product and shipping.
- [ ] Checkout shows "You do not have enough Points for these rewards. Remove one and try again." and takes no payment.
- [ ] Paying the left-behind order from My Account › Orders charges full price and takes no points.
- [ ] The same holds on the block Checkout.

## Open questions
- Charge the free product at full price, or take it off the left-behind order? Leaning: charge it, as the acceptance says.

## For developers
- Cause: on a skipped commit `RedemptionService::commit()` only calls `$order->remove_coupon()` on loyalty codes (`includes/Engine/Redemption/RedemptionService.php:663-669`); `ClassicCheckoutAdapter.php:105-111` then throws after the order is saved Pending. The reward line keeps total 0 and the freed shipping keeps cost 0.
- The original price and cost are already on the item and rate meta (`_yayloyalty_original_price`, `_yayloyalty_original_cost`).
- Block checkout: same only if the Store API order is already pending at that hook (plausible).
