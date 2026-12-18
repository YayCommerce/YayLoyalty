---
item: R-48
title: VAT-exempt shoppers can't check out with the auto-max points discount
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-48 VAT-exempt shoppers can't check out with the auto-max points discount

<!-- yay:links -->
[R-48](../roadmap/v1.1.2.md#r-48-vat-exempt-shoppers-cant-check-out-with-the-auto-max-points-discount)
<!-- /yay:links -->

## In one line
A VAT-exempt shopper who ticks the points discount on a store with tax-inclusive prices can place the order, with the largest discount WooCommerce actually allows.

## Problem
- Some stores that enter prices with tax sell to VAT-exempt buyers, such as businesses with a VAT number.
- The buyer ticks Points discount on a Flexible discount reward set to "Apply the maximum automatically". The cart offers a discount worked out from tax-inclusive prices. WooCommerce takes tax off first, so the order allows less.
- Every Place order then fails with an error: "The discount cannot be more than this order allows, so it was lowered".
- In this mode there is no field to lower the amount, so the shopper can't buy with points at all.
- How we know: code review of v1.1.1, 2026-12-18. Not yet reproduced on a site.

## What the user sees
1. The store enters prices with tax. A VAT-exempt shopper has a $50 cart, which is $40.98 before tax, and enough points for it.
2. At checkout they tick Points discount. The card shows the points and discount this order really allows, worked out on the tax-free total (4,000 points = $40.00 off with an increment of 100).
3. The order total shows the same discount.
4. They click Place order. The order goes through, 4,000 points are spent, and the order shows the same discount as the card.
5. A shopper who pays tax on the same store sees no change.

## Rules and edge cases
- The most a points discount offers is never more than WooCommerce lets the coupon take off the order.
- Points are still rounded down to the reward's increment, so the discount can be a little under the order's limit.
- The same limit applies when the reward is set to "Customers enter an amount": the shown "You can use up to …" is what the order allows.
- Shoppers who pay tax, and stores that enter prices without tax, keep today's amounts.
- Same in Lite and Pro.
- No old data to repair: refused orders were never placed.

## Out of scope
- Deciding who is VAT exempt. That stays with WooCommerce and the store's tax or VAT plugin.
- The Total discount cap, which redemption doesn't use yet.

## Done when
- [ ] A VAT-exempt shopper on a store with tax-inclusive prices places the order with the auto-max points discount.
- [ ] The points and discount on the card match the discount on the placed order and the points taken from the balance.
- [ ] With "Customers enter an amount", the same shopper sees a "You can use up to …" that the order accepts.
- [ ] A tax-paying shopper on the same store gets the same discount as in 1.1.1.

## Open questions
- Are fixed-amount rewards and free shipping or free product rewards hit by the same gap? Leaning: check them in the plan; fix any here if the cause is the same.

## For developers
- Cause: `Engine/Rewards/ContextFactory.php:183-213` takes the cart ceiling from `get_price() * qty` (tax-inclusive), while `WC_Cart_Totals` caps a `fixed_cart` coupon tax-free.
- At commit, `CommitWriter.php:296-303` re-quotes: `points_for(40.98)` rounds up to 4,100 at increment 100, the re-quote steps down to 4,000, so 4,000 < 4,100 is skipped as `BOUND_CART`.
- Fix hint: build the ceiling from the amounts WooCommerce discounts against (tax-free for exempt customers), the same way at cart and at commit.
