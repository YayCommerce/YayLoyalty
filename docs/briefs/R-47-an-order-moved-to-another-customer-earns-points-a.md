---
item: R-47
title: An order moved to another customer earns points a second time
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-47 An order moved to another customer earns points a second time

<!-- yay:links -->
[R-47](../roadmap/v1.1.2.md#r-47-an-order-moved-to-another-customer-earns-points-a-second-time)
<!-- /yay:links -->

## In one line
When staff move an order to another customer, the order still earns points only once, and the first customer is not left with pending points that never arrive.

## Problem
- Staff fix an order placed under the wrong account by changing its Customer on the WooCommerce order screen.
- If the order was already completed and staff set it back to Processing and then Completed, the new customer earns the order's points again. The first customer keeps theirs, so the store pays twice.
- If the order was still open, the first customer's "+… pending" line on My Points and their Pending points in the Customers drawer never go down.
- How we know: code review of v1.1.1, 2026-12-18. Not reported by a merchant yet.

## What the user sees
1. A completed order earned 100 points for customer A.
2. The merchant opens it in WooCommerce › Orders, changes Customer to B, sets the status to Processing and saves, then sets it back to Completed.
3. Nobody earns new points. Both balances stay as they were, and B's activity shows no earn for this order.
4. For an order still Processing, A sees "+100 pending, added when your orders are completed." The merchant changes Customer to B and completes the order.
5. A's pending line and A's Pending points in the Customers drawer drop by 100. B earns the 100 points, once.

## Rules and edge cases
- An order earns once, whoever its customer is now.
- An open order earns for the customer on it when it completes. Its pending points leave the customer they were first staged for.
- Moving an open order to a guest (no customer) releases the first customer's pending points and earns nothing.
- A refund on an order that already earned takes points back from the customer who earned them.
- Same in Lite and Pro.
- 1.1.2 does not reverse double earns made before the update. Pending points already stuck: see Open questions.

## Out of scope
- Moving already-earned points from the first customer to the new one. The merchant can use Adjust points.
- Orders moved by the guest order claim form on My Points; other 1.1.2 items cover that form.

## Done when
- [ ] Changing a completed order's customer and completing it again awards nothing new to anyone.
- [ ] Changing an open order's customer and completing it earns once, for the new customer, and the first customer's pending points are released.
- [ ] Moving an open order to a guest clears the first customer's pending points.
- [ ] A refund on a moved order takes points back from the customer who earned them.

## Open questions
- Should 1.1.2 clear pending points already stuck on customers whose orders were moved before the update? Leaning: yes, in the same clean-up 1.1.2 does for pending points left by failed and abandoned orders.
- When a completed order moves, should its points move to the new customer? Leaning: no, they stay with the first customer and staff adjust by hand.

## For developers
- Cause: `EarningService.php:473` keys the earn by user (`IdempotencyKey::for_earn($user_id, …)`), so `earn:B:order:ID:purchase` is new after the move. See `OrderListener.php:220-223`.
- `PendingPoints::release()` (line 77) releases from the order's current owner, so the first owner's staged pending stays.
- Fix hint: key the earn by order, not user, and release pending from the customer it was staged for.
