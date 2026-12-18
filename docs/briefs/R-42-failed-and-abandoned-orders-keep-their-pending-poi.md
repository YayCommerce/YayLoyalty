---
item: R-42
title: Failed and abandoned orders keep their pending points forever
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-42 Failed and abandoned orders keep their pending points forever

<!-- yay:links -->
[R-42](../roadmap/v1.1.2.md#r-42-failed-and-abandoned-orders-keep-their-pending-points-forever)
<!-- /yay:links -->

## In one line
When an order's payment fails, its points leave the shopper's pending figure. Pending stops growing with every failed try, and a retry order isn't counted twice.

## Problem
- At checkout, YayLoyalty shows an unpaid or on-hold order's points as pending until the order completes.
- When payment fails, WooCommerce marks the order Failed. Only Completed, Cancelled, Trash and Refunded release pending points, so a failed order keeps them for good.
- The shopper usually tries again with a new order, which adds its own pending points: the same purchase counts twice.
- Shoppers see the wrong figure in the launcher and My Points ("+N pending, added when your orders are completed."). Merchants see it in YayCommerce › YayLoyalty › Customers (Pending column) and the customer's Pending points.
- How others do it: Smile, LoyaltyLion and Advanced Coupons show pending points only once the order is paid. YayLoyalty keeps showing them for unpaid orders, and adds that a Failed order releases them.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. A shopper places an order worth 50 points; the launcher shows 50 pending.
2. The payment is declined and WooCommerce marks the order Failed.
3. The launcher and My Points no longer count those 50 as pending.
4. The shopper retries with a new order; pending shows 50, not 100.
5. In Customers, the shopper's Pending column and Pending points match the launcher.
6. If the merchant later moves the failed order to Processing or On hold, its points are pending again; when it completes, they're earned once.

## Rules and edge cases
- Lite and Pro alike.
- Unpaid and on-hold orders keep showing their points as pending, as today.
- Failed releases pending points the same way Cancelled does.
- A failed order that is paid later stages its points again and earns them once on completion.
- Unpaid orders WooCommerce cancels on its own after the hold stock time already release; that doesn't change.
- Orders left in Processing or On hold forever still count as pending; that's intended (only Completed earns).
- Old data: orders that failed before 1.1.2 still hold pending points. Whether the update releases them is an open question.

## Out of scope
- Changing which status earns points (only Completed).
- A merchant tool to edit a customer's pending figure by hand.
- Pending only after payment, as some SaaS apps do (considered, not chosen).
- Releasing pending for orders stuck in Pending payment that WooCommerce doesn't cancel (for example, no stock hold).

## Done when
- [ ] A failed order's points leave the shopper's pending figure, and a retry order is not counted twice.
- [ ] The launcher, My Points and the Customers Pending column all show the lower figure after the order fails.
- [ ] A failed order moved to Processing shows its points as pending again, and completing it earns them once.
- [ ] Cancelled, refunded and trashed orders release pending as in 1.1.1.

## Open questions
- Should 1.1.2 release pending points still held by orders that failed before the update? Leaning: yes, a one-time cleanup on update for orders already Failed.
- Should a Pending payment order that WooCommerce never cancels release after some days? Leaning: no in 1.1.2; it's out of scope above.

## For developers
- Cause: `includes/Engine/Earning/Listeners/OrderListener.php:151-167` (the failed case does nothing); `includes/Engine/Earning/PendingPoints.php:38-54`. Shown through `LauncherPayload.php:84`.
- Fix hint: treat `failed` like `cancelled` for releasing staged points (not as a reversal of an award); a `failed` → `pending`/`on-hold` move stages again.
