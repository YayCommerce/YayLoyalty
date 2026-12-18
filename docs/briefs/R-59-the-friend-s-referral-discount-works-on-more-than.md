---
item: R-59
title: The friend's referral discount works on more than one unpaid order
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-59 The friend's referral discount works on more than one unpaid order

<!-- yay:links -->
[R-59](../roadmap/v1.1.2.md#r-59-the-friends-referral-discount-works-on-more-than-one-unpaid-order)
<!-- /yay:links -->

## In one line
A referred friend gets the first-order referral discount on one order only. While an earlier discounted order is unpaid, a second checkout with the discount is refused.

## Problem
- Pro stores with the referral program on. A friend who signed up through a referral link gets "Referral discount" on their first order.
- The discount is refused only when the friend already has an order that is paid or on hold. An order left unpaid at the payment gateway doesn't count, and nothing checks again when an order is paid.
- So a friend can place order A with the discount, leave it unpaid, place order B with the discount too, then pay both from My Account › Orders › Pay. Only order A decides the referral; the store gives two discounts.
- How others do it: WooCommerce itself counts a coupon use when the order is created and frees it on Failed, Cancelled or Trash. Smile gives each new customer one single-use code by email.
- How we know: code review of v1.1.1, 2026-12-18. Not yet reproduced on a site.

## What the user sees
1. The friend checks out with "Referral discount" on the order and leaves the payment unfinished.
2. They come back, build another cart and check out with the discount again. Checkout refuses with a notice that the referral discount is already used on an earlier order.
3. They can still pay the first order from My Account › Orders › Pay, with its discount.
4. If the first order is cancelled or fails, the next checkout gets the referral discount again, while the referral is still open and unexpired.

## Rules and edge cases
- A use counts from the moment an order with the discount is created, matched by the friend's account and billing email.
- The use is given back when that order is Failed or Cancelled (or trashed).
- Paying the same order again (a retry on the Pay page) always keeps its discount.
- The referral is still decided by the friend's first completed order, as today.
- Pro only. Lite has no referral program.
- Orders that already got two discounts before 1.1.2 are not changed and no discount is taken back.

## Out of scope
- Limiting the discount per address or device for second accounts.
- Changing how long an unpaid order waits before WooCommerce cancels it.
- Re-checking unpaid orders placed before 1.1.2 on the Pay page.

## Done when
- [ ] A referred friend gets the first-order discount on one order only: while an earlier discounted order is unpaid, a second checkout with the discount is refused; once that order fails or is cancelled the discount can be used again
- [ ] With order A unpaid, a second checkout with the referral discount is refused with a notice.
- [ ] A second order with the same billing email but no login is refused the same way.
- [ ] Order A can still be paid from My Account › Orders › Pay with its discount.
- [ ] After order A is cancelled or fails, a new checkout gets the referral discount again.

## Open questions
- None.

## For developers
- Cause: `includes/Pro/Referrals/ReferralCoupon.php:142-170` `is_usable()` counts only paid and `on-hold` orders; `:72-85` `is_valid()`; no re-check when an order is paid.
- Fix hint: count other orders carrying the `yl-referral-{id}` code from creation (any status but `failed`, `cancelled`, `trash`, `checkout-draft`), matched by user ID and billing email, as WooCommerce core counts coupon usage.
