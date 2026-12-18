---
item: R-44
title: Bulk Adjust points can adjust a customer twice and skip another
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-44 Bulk Adjust points can adjust a customer twice and skip another

<!-- yay:links -->
[R-44](../roadmap/v1.1.2.md#r-44-bulk-adjust-points-can-adjust-a-customer-twice-and-skip-another)
<!-- /yay:links -->

## In one line
Adjust points on "Select all N matching these filters" adjusts every matching customer exactly once, even when balances change while it runs, instead of doubling some customers and missing others.

## Problem
- In YayCommerce › YayLoyalty › Customers, a merchant filters the list, clicks "Select all N matching these filters", then Adjust points ("Adjust points for N customers").
- The plugin collects the customers page by page in the list's sort order, often by balance. Balances can change while it collects: an order completes, points expire, or this same run adjusts them. Customers then shift between pages, so one is picked twice and gets the points twice, and another is skipped.
- The count still matches, so nothing warns the merchant. The same happens with customers ticked on pages not yet loaded.
- How we know: code review of v1.1.1, 2026-12-18. The code path is confirmed; the timing is not yet reproduced on a site.

## What the user sees
1. The merchant filters Customers and clicks "Select all N matching these filters".
2. They choose Adjust points; the dialog says "Adjust points for N customers".
3. They enter the points and reason and confirm.
4. The plugin fixes the list of N customers at that moment, then adjusts each of them once.
5. Each adjusted customer's Ledger shows one adjustment row for this run, and the total adjusted equals N times the points.
6. Customers ticked one by one across several pages are adjusted once each in the same way.

## Rules and edge cases
- Lite and Pro alike.
- The customers adjusted are the ones matching when the merchant confirms. A customer whose balance moves them out of the filter during the run is still adjusted; one who newly matches is not.
- A customer never gets two adjustments from one run, whatever the sort order.
- If some adjustments fail, the merchant is told how many, and running it again doesn't re-adjust those that succeeded.
- Selecting a saved segment (Pro) follows the same rule.
- Old data: customers already doubled or skipped by a 1.1.1 run are not repaired; merchants can find them in each Ledger.

## Out of scope
- Undoing a bulk adjustment.
- Changing the Adjust points dialog fields.
- Other bulk actions than Adjust points, unless they share the same customer list.

## Done when
- [ ] Bulk Adjust points on all matching customers adjusts each of them exactly once, even when balances change during the run.
- [ ] With the list sorted by balance and enough customers for several pages, every matching customer gets one Ledger row and none gets two.
- [ ] Customers ticked across several pages are each adjusted once.
- [ ] A customer whose balance leaves the filter mid-run is still adjusted once.
- [ ] The number of customers adjusted matches the N in "Adjust points for N customers".

## Open questions
- Should the merchant see a warning when the number matching changed between selecting and confirming? Leaning: no; adjust the list as fixed at confirm and say how many were done.
- Is there a largest number of customers one run may adjust? Leaning: no new limit in 1.1.2; keep the current chunking.

## For developers
- Cause: `apps/admin/src/pages/customers/customers-page.matching-customers.ts:14` `fetchAllMatchingCustomers` walks pages in the current sort with no dedupe; used by `customers-page.bulk-actions.ts:43`; the count check at `:90` passes; `settleInChunks` posts `/adjust` twice.
- Fix hint: read the matching ids up front, as CSV export does (`customers-page.export.ts:21`, `GET customers/export`), and dedupe by id before chunking.
