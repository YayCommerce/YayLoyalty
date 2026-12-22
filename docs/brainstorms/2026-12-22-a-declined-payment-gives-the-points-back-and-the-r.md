---
id: BS-17
title: A declined payment gives the points back and the retry spends them again
status: decided
from: R-37
decision: Give back on Failed, spend again on each attempt
picture: confirmed 2026-12-22
mockup:
created: 2026-12-22
---
# BS-17 A declined payment gives the points back and the retry spends them again

<!-- yay:links -->
[R-37](../roadmap/v1.1.2.md#r-37-a-declined-payment-keeps-the-spent-points-and-the-retry-costs-full-price) · [R-37 brief](../briefs/R-37-a-declined-payment-keeps-the-spent-points-and-the.md)
<!-- /yay:links -->

## Problem
A signed-in shopper spends points or picks a reward, places the order, and the card is declined. The points stay spent on the unpaid order and the retry is priced without the discount. Points are committed on the order-processed hooks, before the gateway runs, and the cart's choice is cleared in the same step (`includes/Engine/Redemption/RedemptionService.php:647`). The next totals run then drops the loyalty coupon, the cart hash changes, and WooCommerce builds a new order. Nothing listens to Failed: `OrderListener::route()` lets it fall through (`includes/Engine/Earning/Listeners/OrderListener.php`).

The brief for R-37 is ready and settles the behaviour. It replaces the archived decision BL-34 (Failed gives nothing back). This brainstorm settles how, and what the brief leaves out.

**Checked in the code (WooCommerce 11.4.0-beta.1). None of it was reproduced in a browser:**
- **Keeping the choice in the cart is not enough.** With an unchanged cart, WooCommerce resumes the same order. `CommitWriter` finds that order's redemption row whatever its status (`RedemptionRepository::find_by_order()`) and answers `duplicate`, so once Failed returns the points, the retry would get the discount without a debit.
- **A second decline is silent on classic checkout.** `WC_Checkout` never sets a status on the order it resumes, so it stays Failed. Failed to Failed fires no `woocommerce_order_status_changed`. Block checkout sets Pending first (`StoreApi/Routes/V1/Checkout.php`).
- **The ledger keys run out.** `Redemption/Reversal.php` can restore an order twice and debit it again once; after that it answers `key_spent`.
- **The Pay page has two paths.** The classic form (`WC_Form_Handler::pay_action()`) never reaches our commit. The Store API route (`CheckoutOrder.php`) fires `woocommerce_store_api_checkout_order_processed`, which does.

## Picture
```
Preview: A declined payment gives the points back (proposed, nothing built)
Rests on: brief R-37 (ready). As the brief says: Failed returns the points at once, the
  discount stays in the cart, a retry or My Account > Pay spends them again, the email waits for payment.
Checked: 8 statements against the code, 2 differ (the → lines)
Adds:
  - It works however many times the card is declined: every decline returns the points, every retry spends them.
  - Pay with too few points: the shopper stays on the Pay page and sees the new, higher total before paying.
    New message: "You no longer have enough Points for this discount, so it was removed. Check the new total."
  - A Failed order later marked paid by the gateway or staff takes the points again. If the balance is
    short, the order gets a note for the merchant, as restored Cancelled orders do today.
Data: no new table or setting. Each retry adds its own lines to the points history; a mark on the order
  stops the "Reward claimed" email going out twice.
→ product owner: some gateways leave a declined or abandoned payment Pending, not Failed (closing a
  PayPal-style page, say). The brief covers only Failed, so the points would stay spent and the retry
  could still lose its discount. Leaning: the retry counts the points that order holds, so the same cart
  keeps its discount and spends once. If the cart changed, the old order returns them first.
→ product owner: on a short balance, checkout today silently lowers the points discount and carries on.
  Leaning: follow the brief on a retry after a failure (stop, say so, remove it); leave other checkouts as is.
⚠️ Failed orders from before the update keep their points spent; nothing is returned retroactively.
```

## Direction
**Give back on Failed, spend again on each attempt.** Points still leave the balance before the gateway runs, so two orders can't use the same points. Every failure undoes that attempt completely.

1. **Failed returns the redeemed points.** `OrderListener` routes `failed` to the redemption reversal. Pending earned points stay out: that is R-42.
2. **Each attempt can be debited and returned.** The commit counts only an `applied` row as already paid. A returned one leads to a fresh balance check and debit, with ledger keys unique to the attempt. A new redemption row per attempt, keyed on its own id, is the likely shape: the table has no unique index on order and reward. Lookups that take an order's first row then need the live one (`find_by_order()`, `find_by_order_and_coupon_code()`).
3. **Every decline is noticed.** When a commit runs on an order that is still Failed, it moves to Pending before the gateway, as block checkout already does, so the next failure is a real status change.
4. **The cart keeps the choice until the order is paid or placed.** The clear moves out of `commit()`. It must still happen on success, or the next cart would start with a discount.
5. **The Pay page spends again.** Classic Pay hooks in before payment (`woocommerce_before_pay_action`; an error notice there stops the gateway). The Store API Pay route reuses the existing commit. A short balance removes the discount, recalculates the order and stops with the new message.
6. **A late payment settles up.** Failed to on-hold, processing or completed without a new commit debits again, or leaves the merchant note. Failed to Pending does not debit: the commit does.
7. **The "Reward claimed" email waits.** Pro sends it on the first Processing or Completed instead of from `yayloyalty_points_redeemed`, once per order. `RewardClaimedEmail::accepts()` takes only rows that reference an order, so it must accept a retry's row too.
8. **Orders left Pending** follow the leaning in the picture unless the product owner says otherwise.

Size: **M**, mostly in `includes/Engine/Redemption/`, for both editions; part 7 is Pro only.

Why this one: it is what the brief asks for, and it keeps the one rule that prevents double spending, which is debit under the customer lock before payment.

What would change my mind: a product decision that points must never leave the balance before payment. That is direction B.

## Discarded
- **B. Take points only once payment succeeds:** the same points could be promised to two unpaid orders, and a payment could land with too few points left.
- **C. Keep the points on the Failed order and reuse them on retry:** simplest for the same cart, but the brief wants the points back at once, and an abandoned order would hold them.
- **Treat Failed exactly like Cancelled and change nothing else:** the retry gets a free discount, and repeat declines run out of ledger keys.

## Risks and edge cases
- **Money:** double debit, double return and a discount with no debit are the failures to test, across two or more declines, for the points discount, picked rewards, and both together.
- **Existing data:** Failed orders from before the update hold an `applied` row. Paying one must not debit it again.
- **Balance reads during payment:** a gateway that recalculates the cart between the debit and its answer sees the lower balance, so the kept discount could be lowered or dropped in the middle of an attempt.
- **Pay form checks after our hook:** missing terms or an invalid payment method stop the form after `woocommerce_before_pay_action`. The points must not end up spent with no attempt made.
- **Free products and free shipping:** removing such a reward from an order must not leave its line at 0. R-38 covers that for a failed debit and touches the same code, so settle the order of the two in the plan.
- **Refund after a retry:** refunds must work from the live row only, not the returned ones.
- **Readers of redemption rows:** the customer drawer and reward statistics will see a cancelled row per declined attempt; the counts must stay right.
- **Editions:** the same in Free and Pro, on PHP 7.4+. Classic and block checkout take different paths for both the retry and Pay, so each needs its own check.

## Open questions
None. Settled by the user on 2026-12-22: payments a gateway leaves Pending (BL-61) and a short balance on a retry (BL-62), both as the picture leans.
