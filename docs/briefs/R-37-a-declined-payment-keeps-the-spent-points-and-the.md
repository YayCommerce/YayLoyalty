---
item: R-37
title: A declined payment keeps the spent points and the retry costs full price
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-37 A declined payment keeps the spent points and the retry costs full price

<!-- yay:links -->
[R-37](../roadmap/v1.1.2.md#r-37-a-declined-payment-keeps-the-spent-points-and-the-retry-costs-full-price)
<!-- /yay:links -->

## In one line
When a card is declined after a shopper spends points at checkout, they get the same discount when they pay again, or their points back. Never full price with the points gone.

## Problem
- Points are taken when the order is placed, before the payment gateway runs.
- At the same moment the shopper's choice to spend points is cleared from the cart. After a declined card, the next checkout is a new order without the discount, while the first order keeps the spent points.
- So the shopper pays full price and loses the points.
- An earlier product decision said a Failed order gives nothing back because "the shopper usually pays again"; this bug stops that retry from getting the discount.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A shopper applies a points discount or picks a reward, then clicks Place order.
2. The card is declined and WooCommerce shows its payment error.
3. The cart and checkout still show the points discount or reward.
4. The shopper enters another card and places the order; they pay the discounted price.
5. Their balance shows the points spent once, not twice.

## Rules and edge cases
- One order paid means one debit; the failed attempt and the paid order never both keep points.
- Paying a Failed order from My Account › Orders › Pay keeps its discount.
- When the shopper changes the cart before retrying, the discount is quoted again as for any cart.
- A Failed order that is later Cancelled gives the points back, as today.
- Same in Lite and Pro, classic and block checkout.
- Points already lost on failed orders before 1.1.2 are not given back by the update.

## Out of scope
- Cancelling unpaid orders on a timer.
- Pending points staged by a failed order, a separate 1.1.2 item.
- Points lost on failed orders before 1.1.2.

## Done when
- [ ] After a declined or failed payment the shopper either gets the discount again on the retry or gets the points back; never full price with the points gone.
- [ ] A declined card followed by a good card, with the cart unchanged, charges the discounted price and debits the points once.
- [ ] A Failed order paid from My Account › Orders › Pay keeps its discount.
- [ ] A Failed order later Cancelled gives the points back.
- [ ] Works on both the classic and block Checkout.

## Open questions
- Keep the discount for the retry, or give the points back at once when the payment fails? Leaning: keep the discount, so the earlier decision that Failed gives nothing back still holds.
- A shopper who never retries keeps a Failed order holding the points. Give them back after some days? Leaning: no for 1.1.2; Cancelled already does.
- The Pro Reward claimed email goes out before payment. Wait for payment? Leaning: yes if small, else a backlog note.

## For developers
- Cause: `RedemptionService::commit()` calls `$this->intent->clear()` right after the debit (`includes/Engine/Redemption/RedemptionService.php:647`), which runs on the order-processed hooks before the gateway. The next totals run drops the loyalty coupon (`CouponProvider::sync_cart`), the cart hash changes and WooCommerce makes a new order.
- Pro email: `ProEmails::relay_redemption` on commit.
- Earlier decision: BL-34 (Failed gives nothing back). Pending points on failed orders: R-42.
