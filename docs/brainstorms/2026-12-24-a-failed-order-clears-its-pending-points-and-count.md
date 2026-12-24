---
id: BS-25
title: A failed order clears its pending points and counts them again if it is paid
status: decided
from: R-42
decision: Clear on Failed, stage again on return
picture: confirmed 2026-12-24
mockup:
created: 2026-12-24
---
# BS-25 A failed order clears its pending points and counts them again if it is paid

<!-- yay:links -->
[R-42](../roadmap/v1.1.2.md#r-42-failed-and-abandoned-orders-keep-their-pending-points-forever) · [R-42 brief](../briefs/R-42-failed-and-abandoned-orders-keep-their-pending-poi.md)
<!-- /yay:links -->

## Problem
A shopper places an order worth 50 points and the payment is declined. The order becomes Failed but its 50 points stay in the pending figure (launcher, My Points, Customers). A new order adds its own, so one purchase shows 100. Balances are not affected.

Checked in the code, not reproduced on a site:
- `OrderListener::route()` sends `failed` to `OrderReversalListener::on_failed()`, which returns the redeemed points and leaves pending alone.
- Releasing the way Cancelled does is not enough. `PendingPoints::stage()` does nothing once `_yayloyalty_points_pending` exists, so the points could never show as pending again, which the brief asks for.
- `route()` stages nothing at `processing`, so Failed → Processing needs a stage of its own.
- Classic checkout reuses a failed order when the cart is unchanged (WooCommerce `class-wc-checkout.php`, resume). The double count needs a new order, for example after the cart changed.

## Picture
```
A failed order clears its pending points (proposed, nothing built)
Rests on: brief R-42 (ready). Its steps, rules and done when hold. Free and Pro alike.

Order #101, worth 50 points          Launcher / My Points / Customers
  placed, waiting for payment        50 pending
  payment declined -> Failed          0 pending
  a) new order #102 placed           50 pending   (100 today)
  b) or #101 is paid -> Processing   50 pending again
     -> Completed                     0 pending, 50 earned once

Adds:
  - The points are worked out again when the order comes back, so the figure follows
    the order and campaigns as they are then.
  - During a classic retry on the same order, pending stays 0 until the payment goes
    through or the order goes on hold.
  - An order already completed, then set to Failed and back, shows no pending again.
Data: the two existing order fields are removed when payment fails, and the customer's
  pending total drops. No new table, setting or text.
Not included: orders that failed before the update are not cleaned up.
Assumption: an order brought back from Cancelled still shows no pending, as in 1.1.1.
```

## Direction
**Clear on Failed, stage again on return.** Size S.

- On `failed`, an order whose points are still pending takes them off the customer's figure and drops both order fields (`META_PENDING`, `META_RELEASED_AT`), so `stage()` can run again. An order already released (completed, cancelled, refunded) is left alone, which keeps those releases final.
- Failed → Pending or On hold stages through the existing route. Failed → Processing gets a stage call in `OrderListener`, only when the order comes from `failed` and has earned nothing.
- Failed → Completed needs nothing: the award never depends on staging.

Why: a small change in `PendingPoints` and the two listeners, no new stored state, and the figure is never older than the order.

What would change my mind: needing to correct old orders as part of this fix. Then the cleanup joins it and the size becomes M.

## Discarded
- **Keep the figure and mark why it was released:** needs an extra order field and brings back an outdated figure when the order changed.
- **Add up pending from open orders on each read:** corrects old orders too, but is slower, and the Customers list sorts on the stored total. Too large for this fix.
- **One-time background cleanup of orders that failed before the update:** the user decided against it on 2026-12-24, which keeps the size S.

## Risks and edge cases
- **Orders that failed before the update** keep inflating pending until they are cancelled, trashed, refunded or completed.
- **An order that earned must not stage again.** One that went Failed → Completed has no release mark, so Failed → Processing after that has to check for an earn row, not only the mark.
- **Overlapping requests** can still move pending twice; that is R-60, in the same file.
- The new stage must score the order with its items loaded, including a classic checkout retry that rebuilds them.
- A guest order stages nothing until it joins an account, so its failure has nothing to clear.
- An erased customer's older orders subtract nothing, as `release()` already ensures.
- Redeemed points given back on Failed (P-26) must keep working beside this.
- Lite and Pro share this code; Pro's order bonuses join through `yayloyalty_order_pending_points`. Classic and block checkout both end in the same status changes.

## Open questions
None. The user settled on 2026-12-24 that orders which failed before the update are not cleaned up.
