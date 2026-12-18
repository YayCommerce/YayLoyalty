---
item: R-60
title: Pending points can be counted twice when two requests overlap
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-60 Pending points can be counted twice when two requests overlap

<!-- yay:links -->
[R-60](../roadmap/v1.1.2.md#r-60-pending-points-can-be-counted-twice-when-two-requests-overlap)
<!-- /yay:links -->

## In one line
When the payment gateway and the thank-you page report one order at the same moment, its pending points count once. Nothing stays stuck as pending after the order completes.

## Problem
- Any store, Lite or Pro. A shopper places an order; while it waits (pending payment or on hold) its points show as pending.
- The gateway's payment notice to the store and the shopper's redirect to the thank-you page can arrive together. Both can add the order's points to the shopper's pending figure.
- When the order completes, its points are taken off pending once. The extra copy stays: My Account › My Points keeps saying "+N points pending, added when your orders are completed." with no order left to complete.
- How we know: code review of v1.1.1, 2026-12-18. Not yet reproduced on a site; it needs two requests within the same moment.

## What the user sees
1. The shopper pays. On the thank-you page and in My Account › My Points they see the order's points pending, once.
2. In YayCommerce › YayLoyalty › Customers, the Pending column and the customer drawer's "Pending points" show the same figure.
3. When the merchant completes the order, the points move to the balance and pending goes back to what other open orders hold, 0 if none.

## Rules and edge cases
- An order adds its points to pending once, however many requests report it at the same time.
- An order takes its points off pending once, as today.
- A guest order has no pending figure on a customer; nothing changes there.
- The same in Lite and Pro.
- Shoppers already left with stuck pending points before 1.1.2: see Open questions.

## Out of scope
- Changing which order statuses show points as pending (pending payment and on hold) or award them (completed only).
- The weekly email cap that can send one email too many under racing sends (a separate known issue).

## Done when
- [ ] The gateway's payment notice and the thank-you page arriving together leave the shopper's pending points counted once.
- [ ] My Points, the Customers Pending column and the drawer's "Pending points" show the same figure for that shopper.
- [ ] After the order completes, the shopper's pending points drop to 0 when they have no other open order.
- [ ] A shopper with two open orders sees pending equal to the sum of both orders' points.

## Open questions
- Should 1.1.2 repair shoppers whose pending figure is already too high, by recounting it from their open orders once on update? Leaning: yes; the orders hold the true figures, so a recount is safe and clears stuck "pending" lines.

## For developers
- Cause: `includes/Engine/Earning/PendingPoints.php:41-51` `stage()` and `:68-83` `release()` read the order meta, then write, with no lock; both racing requests see no staged figure and both add +N to `customers.pending_points`.
- Order meta `_yayloyalty_points_pending` is the truth and the column its cached sum, so a recount from unreleased order meta is the repair.
