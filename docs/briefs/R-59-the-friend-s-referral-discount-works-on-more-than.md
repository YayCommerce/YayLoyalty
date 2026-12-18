---
item: R-59
title: The friend's referral discount works on more than one unpaid order
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-59 The friend's referral discount works on more than one unpaid order

<!-- yay:links -->
[R-59](../roadmap/v1.1.2.md#r-59-the-friends-referral-discount-works-on-more-than-one-unpaid-order)
<!-- /yay:links -->

## In one line
A referred friend gets the first-order referral discount on one order only, even when they leave an earlier discounted order unpaid and check out again.

## Problem
- Pro stores with the referral program on. A friend who signed up through a referral link gets "Referral discount" on their first order.
- The discount is refused only when the friend already has an order that is paid or on hold. An order left unpaid at the payment gateway doesn't count, and nothing checks again when an order is paid.
- So a friend can place order A with the discount, leave it unpaid, place order B with the discount too, then pay both from My Account › Orders › Pay. Only order A decides the referral; the store gives two discounts.
- How we know: code review of v1.1.1, 2026-12-18. Not yet reproduced on a site.

## What the user sees
1. The friend checks out with "Referral discount" on the order and leaves the payment unfinished.
2. They come back, build another cart and open checkout. The referral discount isn't added to the cart or checkout this time.
3. They can still pay the first order from My Account › Orders › Pay, with its discount.
4. If the first order is cancelled or fails, the next cart gets the referral discount again, while the referral is still open and unexpired.
5. A friend who already holds two unpaid discounted orders (placed before 1.1.2) pays the first one. The second can't be paid with the discount still on it.

## Rules and edge cases
- An order uses up the discount while it waits for payment, is on hold or is paid. A cancelled, failed or draft order gives it back.
- Paying an order again for the same order (a retry on the Pay page) always keeps its discount.
- The referral is still decided by the friend's first completed order, as today.
- Pro only. Lite has no referral program.
- Orders that already got two discounts before 1.1.2 are not changed and no discount is taken back.

## Out of scope
- Limiting the discount per billing email or address for guests or second accounts.
- Changing how long an unpaid order waits before WooCommerce cancels it.

## Done when
- [ ] A referred friend gets the first-order discount on one order only, even with an earlier order still unpaid.
- [ ] With order A unpaid, a second cart and checkout show no referral discount line.
- [ ] Order A can still be paid from My Account › Orders › Pay with its discount.
- [ ] After order A is cancelled or fails, a new cart gets the referral discount again.
- [ ] Two unpaid discounted orders made before the fix: after the first is paid, the second can't be paid with the discount.

## Open questions
- What happens on the Pay page for the second unpaid order (check 5): refuse payment with the notice, or drop the discount and charge the full price? Leaning: refuse with "This referral discount is no longer available." and let the merchant cancel it; changing a price at payment surprises the shopper.

## For developers
- Cause: `includes/Pro/Referrals/ReferralCoupon.php:142-170` `is_usable()` counts only paid and `on-hold` orders; `:72-85` `is_valid()`; no re-check when an order is paid.
- Fix hint: count other orders that carry the `yl-referral-{id}` code while `pending` or `on-hold`, and re-check before the pay-for-order payment.
