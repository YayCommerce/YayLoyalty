---
id: P-36
title: Pending points change once per order when requests overlap
status: done
from: BS-26
roadmap: R-60
design:
picture: skipped brief R-60 covers it
mockup:
type: fix
branch: fix/p-36-pending-points-change-once-per-order-when-req
pr: 344
editions: [pro, lite]
created: 2026-12-24
---
# P-36 Pending points change once per order when requests overlap

<!-- yay:links -->
[PR #344](https://github.com/YayCommerce/YayLoyalty/pull/344) · [BS-26](../brainstorms/2026-12-24-pending-points-change-once-per-order-under-the-cus.md) · [R-60](../roadmap/v1.1.2.md#r-60-pending-points-can-be-counted-twice-when-two-requests-overlap) · [R-60 brief](../briefs/R-60-pending-points-can-be-counted-twice-when-two-reque.md)
<!-- /yay:links -->

## Goal
When two requests report one order at the same moment, its points join or leave the shopper's pending figure once ([R-60 brief](../briefs/R-60-pending-points-can-be-counted-twice-when-two-reque.md)). Done means:
- The gateway's payment notice and the thank-you page arriving together leave the order's points pending once.
- My Points, the Customers Pending column and the customer drawer show the same figure.
- After the order completes, pending drops to 0 when the shopper has no other open order.
- A shopper with two open orders sees the sum of both, also after one of them is completed, cancelled or fails twice at once.

## Decisions
- **Lock the customer, then read the order from the database** (BS-26). A lock alone was tried and gave the same wrong figures, because `wc_get_order()` returns the copy the request already loaded.
- **Totals already inflated are not repaired** (BS-26, following the user's choice in BS-25).
- **Staging refuses a finished order** (developer): under the lock, an order that is now completed, cancelled, refunded, failed or in the trash stages nothing. Any other status still does, so a custom status behaves as today.
- **The points go to the customer the order has after the lock** (developer), as `release()` does today. When that isn't the customer it locked, the change starts over under the new one's lock (review). Correcting an order moved long after staging is R-47.
- **A cancel or refund returns and claws back points first, then releases pending** (review): a lock that times out on a display figure must not stop them.
- **A guest order too old to earn is marked first, then releases its pending points** (review); if that release fails, completing the order tries again.
- **Release and unstage never create a customer row** (developer): they lock the row when there is one. Only staging creates it, as today.
- **The earn-row check stays in `OrderListener::on_stageable()`** (developer): an award running at the same moment means the order is completed, which the check under the lock catches.

**Keeps working:** guest orders stage nothing on a customer; erased accounts are not subtracted from; the award still releases inside its own transaction; redeemed points still come back on Failed when the pending update fails; everything P-35 settled.

## Tasks
- [x] T1 Make every pending change one locked step. In `PendingPoints`, add one private method that `stage()`, `release()` and `unstage()` all go through: open `Transaction::run()`, lock the customer row first (`ensure_and_lock()` for staging, `find_for_update()` for the other two, no lock without a customer), read the order again from the database, let the caller decide and write the order meta, and apply the delta to that order's customer. No query may run between opening the transaction and the lock. The fresh read deletes only this order's own cached copies (`wp_cache_delete()` for the `posts` and `post_meta` groups, and the order data store's `clear_cached_data()` where it has one), never `clean_post_cache()`, whose hooks page-cache plugins listen to; it builds a new order object and calls `read_meta_data( true )`. `release()` takes the lock even when the order already looks released: an award that rolls back can leave a cached release flag the database never got. Update the docblocks — `includes/Engine/Earning/PendingPoints.php`, `tests/php/integration/Engine/Earning/PendingPointsOverlapTest.php` (new) [size: S]
- [x] T2 Refuse to stage a finished order: `stage()` checks the status it read under the lock against the finished statuses, from `OrderStatus`. Then remove the second read of the order in `OrderListener::on_status_changed()`, which this replaces — `includes/Engine/Earning/PendingPoints.php`, `includes/Enums/OrderStatus.php`, `includes/Engine/Earning/Listeners/OrderListener.php`, `tests/php/integration/Engine/Earning/PendingPointsOverlapTest.php` [size: S] (needs T1)
- [x] T3 Say in the docs that a pending change locks the customer and then reads the order from the database, and why a plain `wc_get_order()` is not enough; list the new test — `docs/knowledge/architecture.md` (the line on `customers` columns written outside the ledger), `docs/knowledge/testing.md` (the Coverage table) [size: S]

## Verify
The tests stand in for the second request: when the locking read of the customer row goes out, a `query` filter writes the order meta with plain SQL, past every cache. Those for an overlap, a half-failed update, the lock's order and a finished order fail on the code before T1 and T2; the rest guard behaviour that already held.
- ✅ The other request staged first: staging again adds nothing, and the order holds one figure (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ The other request released first, with a second open order: releasing again takes nothing off the second order's points (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ The other request took the points back on Failed first, with a second open order: the second order's points stay (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ The other request completed or cancelled the order first: a late staging adds nothing (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ Two open orders show the sum of both; completing one leaves the other's points (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ An update that fails halfway leaves the order's figure and the customer's total as they were, and the next change reads the right figure (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ Releasing or unstaging an order whose customer has no loyalty record creates none (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ The customer lock is the first query after the transaction opens, for stage, release and unstage (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ No pending change fires WordPress's `clean_post_cache` (integration) — proof: `yayh test run integration --id=P-36` → OK, 23 tests
- ✅ `yayh test run integration` → exit 0
- ✅ `vendor/bin/phpcs includes/Engine/Earning includes/Enums` → exit 0
- ✅ The older `PurchaseLifecycleTest`, `ReversalFlowTest`, `OrderReversalListenerTest` and `ClaimGuestOrderTest` pass, each run alone as `docs/knowledge/testing.md` says (manual) — proof: phpunit on each file → OK: 4, 6, 2 and 5 tests
- ✅ A real overlap on the wp-env dev site: two WP-CLI processes act on one order at once, each held before its write, next to a second order's 50 points. The total is 100 for two stages (both orders are open), and 50 for two releases, two unstages, and a late stage against a completion. Run it with WooCommerce's order tables on, then with `wp wc hpos disable` (manual) — proof: two WP-CLI processes, both storages → 100, 50, 50, 50 (old code: 150, 0, 0, 100)
- ✅ Two orders of one customer completed at the same moment by two processes: both earn, pending is 0, and the log has no deadlock (manual) — proof: same run → pending 0, balance 100, Innodb_deadlocks 0
- ✅ The spec `earn-on-completed-order` still passes (e2e) — proof: `yayh e2e run --grep "@flow-earn-on-completed-order|@smoke"` → 6 passed

## Risks
- **Longer lock.** The customer row stays locked while the order meta is written, a few queries. A wait that times out is logged by `ListenerGuard` and the order still saves; the order's figure and the total are written together or not at all, so they never disagree. No retry: it could double a shopper's wait at checkout.
- **A transaction another plugin opened** and already read in can still show the old figure. It can't be prevented from here; today's behaviour is no better.
- **Deadlock.** Every path must take the customer before the order, as the award does. A path that writes the order first inside a transaction would break that.
- **More work per status change:** each release opens a transaction even when nothing is staged, twice when an order completes.
- Pending is a display figure: balances and the ledger are not written. No data change on upgrade. Roll back by reverting the PR.
