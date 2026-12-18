---
item: R-56
title: Adjust points accepts numbers too large to store
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-56 Adjust points accepts numbers too large to store

<!-- yay:links -->
[R-56](../roadmap/v1.1.2.md#r-56-adjust-points-accepts-numbers-too-large-to-store)
<!-- /yay:links -->

## In one line
Adjust points and Grant points refuse amounts over 9 digits with a clear message, so a typo can't turn a customer's balance into a huge negative number.

## Problem
- Merchants adjust points from a customer's drawer or in bulk on YayCommerce › YayLoyalty › Customers, and grant missing order points in the Loyalty points box on a WooCommerce order.
- Import balances already refuses more than 9 digits, but Adjust points has no limit. A very large number, such as one pasted by mistake, is accepted and stored as a huge negative balance; near the storage limit the save fails with a generic error.
- In the order's Loyalty points box the same number gives only "The points could not be granted."
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. The merchant opens a customer's drawer, clicks Adjust points and types 10 or more digits.
2. The dialog shows that points must be at most 999,999,999 (or -999,999,999) and won't submit.
3. They fix the number and the adjustment saves as today.
4. Adjust points in bulk refuses the same numbers the same way, before any customer is changed.
5. In an order's Loyalty points box, Grant points with 10 or more digits shows the same limit, not "The points could not be granted."

## Rules and edge cases
- The limit is the one Import balances uses: up to 9 digits, positive or negative.
- The limit applies in the dialog and again when saving, so a request sent outside the admin is refused too.
- Grant points still needs at least 1.
- Same in Lite and Pro.
- A balance already wrapped by a huge number in 1.1.1 is not repaired by 1.1.2; see Open questions.

## Out of scope
- A cap on a customer's total balance.
- Changing the Import balances limit.

## Done when
- [ ] Adjust points and grant points refuse a number above the import limit of 9 digits with a clear message.
- [ ] Adjust points accepts 999,999,999 and -999,999,999 within the balance rules that apply today.
- [ ] Bulk Adjust points with a 10-digit number changes no customer.
- [ ] No adjustment or grant leaves a customer's balance as a large negative number it wasn't given.

## Open questions
- Should 1.1.2 find balances already broken by a huge adjustment and flag them? Leaning: no, it is unlikely anyone has one, and Adjust points can correct it.

## For developers
- Cause: `includes/Controllers/Schemas/CustomerRouteArgs.php:37-41` gives `points` no `minimum`/`maximum`; a value such as 15000000000000000000 passes the integer check and the `(int)` cast wraps it to a large negative number. `OrderPointsRouteArgs.php` (`/orders/{id}/grant-points`) has the same gap, but `grant_for_order` throws below 1, so it ends as a 500.
- Fix hint: reuse the 9-digit bound of `ToolsImportRestController::POINTS_PATTERN` in both route args and in `adjustPointsSchema` (`apps/admin/src/lib/schema/customer.schema.ts`).
