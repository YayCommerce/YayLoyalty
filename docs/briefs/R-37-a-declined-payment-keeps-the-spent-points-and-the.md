---
item: R-37
title: A declined payment keeps the spent points and the retry costs full price
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-37 A declined payment keeps the spent points and the retry costs full price

<!-- yay:links -->
[R-37](../roadmap/v1.1.2.md#r-37-a-declined-payment-keeps-the-spent-points-and-the-retry-costs-full-price)
<!-- /yay:links -->

## In one line
When a card is declined after a shopper spends points at checkout, they get the points back at once. The retry gets the discount again only by spending the points again. Never full price with the points gone.

## Problem
- Points are taken when the order is placed, before the payment gateway runs.
- At the same moment the shopper's choice to spend points is cleared from the cart. After a declined card, the next checkout is a new order without the discount, while the first order keeps the spent points.
- So the shopper pays full price and loses the points.
- An earlier product decision (2026-12-15) said a Failed order gives nothing back because "the shopper usually pays again". This brief replaces that decision: Failed now gives the points back.
- How others do it: WP Swings gives points back on Failed and takes them again on retry after a balance check. YITH (free) gives back but never takes again; WooCommerce Points & Rewards fixed "points redeemed even on failed payments".
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A shopper applies a points discount or picks a reward, then clicks Place order.
2. The card is declined and WooCommerce marks the order Failed. The points are back in their balance at once.
3. The cart and checkout still show the points discount or reward.
4. The shopper enters another card and places the order; the points are taken again and they pay the discounted price.
5. If the balance no longer covers the discount, checkout stops with a clear message saying so, and the discount is removed.
6. The Pro "Reward claimed" email arrives only once the order is paid.

## Rules and edge cases
- A Failed order gives its points back at once, the same way Cancelled does.
- The discount stays in the cart after a failure; the retry spends the points again after a fresh balance check.
- Paying a Failed order from My Account › Orders › Pay takes the points again after the same check. If the balance is short, Pay is blocked with the message and the discount is removed.
- The Pro "Reward claimed" email is sent only when the order is Processing or Completed, never for an unpaid or failed order.
- Same in Lite and Pro, classic and block checkout.
- Points already lost on failed orders before 1.1.2 are not given back by the update.

## Out of scope
- Cancelling unpaid orders on a timer.
- Pending points staged by a failed order, a separate 1.1.2 item.
- Points lost on failed orders before 1.1.2.

## Done when
- [ ] After a declined or failed payment the shopper gets the points back at once, and the retry gets the discount again only by spending the points again; never full price with the points gone
- [ ] A declined card followed by a good card, with the cart unchanged, charges the discounted price and leaves the points spent once.
- [ ] Paying a Failed order from My Account › Orders › Pay takes the points again. With too few points it is blocked with a clear message and the discount removed.
- [ ] The Pro "Reward claimed" email is not sent for a failed order, only after payment.
- [ ] Works on both the classic and block Checkout.

## Open questions
- None.

## For developers
- Cause: `RedemptionService::commit()` calls `$this->intent->clear()` right after the debit (`includes/Engine/Redemption/RedemptionService.php:647`), which runs on the order-processed hooks before the gateway. The next totals run drops the loyalty coupon (`CouponProvider::sync_cart`), the cart hash changes and WooCommerce makes a new order.
- Pro email: `ProEmails::relay_redemption` on commit.
- This replaces the archived decision BL-34 (Failed gives nothing back, 2026-12-15). Pending points on failed orders: R-42.
