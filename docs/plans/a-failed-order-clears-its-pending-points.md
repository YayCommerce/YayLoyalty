---
id: P-35
title: A failed order clears its pending points
status: done
from: BS-25
roadmap: R-42
design:
picture: confirmed 2026-12-24
mockup:
type: fix
branch: fix/p-35-a-failed-order-clears-its-pending-points
pr: 343
editions: [pro, lite]
created: 2026-12-24
---
# P-35 A failed order clears its pending points

<!-- yay:links -->
[PR #343](https://github.com/YayCommerce/YayLoyalty/pull/343) · [BS-25](../brainstorms/2026-12-24-a-failed-order-clears-its-pending-points-and-count.md) · [R-42](../roadmap/v1.1.2.md#r-42-failed-and-abandoned-orders-keep-their-pending-points-forever) · [R-42 brief](../briefs/R-42-failed-and-abandoned-orders-keep-their-pending-poi.md)
<!-- /yay:links -->

## Goal
A failed payment takes the order's points out of the shopper's pending figure, and they count again only if the order comes back unearned ([R-42 brief](../briefs/R-42-failed-and-abandoned-orders-keep-their-pending-poi.md)). Done means:
- A failed order's points leave the pending figure (launcher, My Points, Customers), and a retry with a new order shows one order's points, not two.
- A failed order moved to Processing, On hold or Pending shows its points as pending again, and completing it earns them once.
- An order that already earned never shows pending points again, whatever its status does next.
- Cancelled, refunded and trashed orders release pending as in 1.1.1.

## Decisions
- **Clear on Failed, stage again on return** (BS-25): the order's two pending fields are removed, so staging can run afresh.
- **No cleanup** of orders that failed before the update (the user, 2026-12-24).
- **The earned check sits in the shared staging step** (developer), so it covers Failed to Processing, On hold and Pending alike.

## Picture
From BS-25.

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

## Tasks
- [x] T1 Clear pending on Failed and stage it again on return: `PendingPoints` gets a method that takes an unreleased figure off the customer and removes both order fields, sharing `release()`'s customer rules; `on_failed()` calls it; `on_status_changed()` stages on `failed` to `processing`; `on_stageable()` stages nothing for an order with an earn row. Update the docblocks this makes wrong — `includes/Engine/Earning/PendingPoints.php`, `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Engine/Earning/Listeners/OrderReversalListener.php`, `tests/php/integration/Engine/Earning/FailedOrderPendingTest.php` (new) [size: S]
- [x] T2 Say in the docs what Failed does to pending, and list the new test — `docs/knowledge/architecture.md` (the `OrderListener` line), `docs/knowledge/testing.md` (the Coverage table) [size: S]

## Verify
- ✅ A 50-point order that fails leaves 0 pending, and a second order leaves 50, not 100 (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ Failed to Processing, On hold or Pending shows 50 pending again; completing earns 50 once and leaves 0 pending (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ An order that failed twice and was paid shows 50 pending, not 100 (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ An order that came back with other items stages the new figure (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ Failed, Completed, Failed, then Processing, On hold or Pending: 0 pending, still one earn row of 50 (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ Pending, Completed, Failed, Processing: 0 pending (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ Cancelled, refunded and trashed release the figure, and an order restored from Cancelled stages nothing, as in 1.1.1 (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ A guest order that failed, joins an account and is then paid shows its points as pending (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ The pending total can't be updated when the payment fails: the redeemed points still come back, and the order keeps its figure (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ An old failed guest order that staff give a customer and reopen in one save leaves no pending points (integration) — proof: `yayh test run integration --id=P-35` → OK (21 tests, 49 assertions)
- ✅ `yayh test run integration` → exit 0
- ✅ `vendor/bin/phpcs includes/Engine/Earning` → exit 0
- ✅ The launcher, the points card and Customers show the same figure: 50 pending, 0 once the order fails, 50 with a new order (manual) — proof: `wp eval-file` on the wp-env dev site reading the launcher data, the balance shortcode and the customers REST route → 50/50/50, 0/0/0, 50/50/50

## Risks
- **Orders that failed before the update** keep their pending points until they are cancelled, trashed, refunded or completed.
- **Two requests at once** can still move pending twice, on Failed too; that is R-60, in the same file, and it must cover `PendingPoints::unstage()`.
- **An old order given to another customer** can lower the new owner's pending total by a figure staged for the old one, as cancelling it already did; that belongs with R-47.
- **A custom status between Failed and Processing** leaves pending at 0 until the order completes; it still earns in full.
- Pending is a display figure: balances and the ledger are not written by this change. Roll back by reverting the PR.
