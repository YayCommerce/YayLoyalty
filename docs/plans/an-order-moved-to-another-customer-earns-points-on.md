---
id: P-38
title: An order moved to another customer earns points once
status: done
from: BS-28
roadmap: R-47
design:
picture: confirmed 2026-12-24
mockup:
type: fix
branch: fix/p-38-an-order-moved-to-another-customer-earns-poin
pr: 348
editions: [pro, lite]
created: 2026-12-24
---
# P-38 An order moved to another customer earns points once

<!-- yay:links -->
[PR #348](https://github.com/YayCommerce/YayLoyalty/pull/348) · [BS-28](../brainstorms/2026-12-24-an-order-s-points-are-claimed-once-by-the-order-it.md) · [R-47](../roadmap/v1.1.2.md#r-47-an-order-moved-to-another-customer-earns-points-a-second-time) · [R-47 brief](../briefs/R-47-an-order-moved-to-another-customer-earns-points-a.md)
<!-- /yay:links -->

## Goal
An order earns points once, whoever its customer is now, and its pending points leave the customer they were staged for ([R-47 brief](../briefs/R-47-an-order-moved-to-another-customer-earns-points-a.md)). Done means:
- Changing a completed order's customer and completing it again awards nothing new to anyone.
- Changing an open order's customer and completing it earns once, for the new customer, and the first customer's pending points are released.
- Moving an open order to a guest clears the first customer's pending points.
- After a completed order moves, its points stay with the first customer, and a refund takes them back from that customer, milestones included (Pro).

## Decisions
- **A second unique column claims the order; `idempotency_key` stays as it is** (BS-28, the user). The database refuses a second row for one order and trigger, and 1.1.1 still recognises paid orders after a downgrade.
- **An order paid to someone else answers `duplicate`, not a new skip reason** (developer). The check sits in `LedgerService::write_keyed()`, under the customer's lock, so awards, milestone steps, renewals and the admin grant all pass it, and the order's note is the same whether the check or the index caught it.
- **The column is written by `LedgerRepository::insert()`**, worked out from the row's own key (developer), so no caller can forget it.
- **A missing column is noticed by the failed insert** (MySQL error 1054), which is then repeated without it and logged once per request (developer). No check on every award.
- **The first customer's milestones count the moved order as theirs when it is refunded** (developer). Otherwise a $5 refund would take back a whole milestone only because the order had moved.
- **Pending points on orders opened before the update are not handled** (the user, BS-28). An order that doesn't say whose total holds its figure behaves as today.
- **If the order earned nothing for A, B still earns when it completes again** (the user, BS-28).

**Keeps working:** the same customer never earns twice from one order; one order still pays order points, a renewal and several milestone steps; referral rewards on a friend's order; guest claims and orders WooCommerce links; erasing a customer; the lock order of P-36 (customer first, then the order).

**Not in this plan:** moving earned points to the new customer; repairing pending totals already wrong; whether a moved order counts toward the new customer's later milestones (it does, as today).

## Picture
from BS-28, confirmed 2026-12-24
```
A completed order that earned for A, moved to B and completed again:
  nobody earns; the order gets the note
  "No points earned: this order already earned points for its previous customer."

An open order holding 100 pending points, moved from A to B, as soon as it is saved:
  A   the order's pending points are gone from My Points
  B   sees the order's pending points, worked out for B (tier, campaign)

Partial refund after the move (Pro): milestone points are checked for A, not B.

Free and Pro: the same; milestones and renewals are Pro only.
Data: one more column in the ledger, empty on older rows. The order also stores whose
total holds its pending points. No old data is converted.
```

## Tasks
- [x] T1 Add the column. `order_claim varchar(96) DEFAULT NULL` with `UNIQUE KEY uniq_order_claim (order_claim)` in the ledger schema, `expected_columns()` and `expected_indexes()`. New `IdempotencyKey::order_claim_of( ?string $key ): ?string`: `order:<order id>:<qualifier>` for an earn key that references an order, null for any other key. `LedgerRepository` overrides `insert()` to add it to the row, and on MySQL error 1054 repeats the insert without it and logs a warning once per request. Update the docblocks that call one column the whole guarantee — `includes/Database/Schema/LedgerTable.php`, `includes/Engine/Earning/IdempotencyKey.php`, `includes/Repositories/LedgerRepository.php`, `tests/php/unit/Engine/Earning/IdempotencyKeyTest.php`, `tests/php/integration/Services/LedgerServiceTest.php` [size: S]
- [x] T2 Pay an order once. New `LedgerRepository::earn_row_of_another_customer( int $order_id, int $user_id )`: the oldest earn row that references the order and belongs to someone else. `LedgerService::write_keyed()` returns `Outcome::duplicate()` with it, for an earn row that references an order, before the award filter runs. When the insert collides on the claim alone, the row is another customer's and may be unseen by this transaction, so the duplicate carries no row (a locking read of it makes MariaDB with `innodb_snapshot_isolation` roll the transaction back) — `includes/Repositories/LedgerRepository.php`, `includes/Services/LedgerService.php`, `tests/php/integration/Engine/Earning/MovedOrderEarningTest.php` (new) [size: M]
- [x] T3 Tell the merchant. When a duplicate's row belongs to another customer, `OrderListener::on_awardable()` adds "No points earned: this order already earned points for its previous customer." once per award, not once per trigger, and in place of the reversed-earlier note — `includes/Engine/Earning/Listeners/OrderListener.php`, `tests/php/integration/Engine/Earning/MovedOrderEarningTest.php` [size: S]
- [x] T4 Remember whose total holds the pending figure. New order meta `_yayloyalty_points_pending_user`: `stage()` writes it with the figure, `unstage()` deletes it with the figure. `release()` and `unstage()` lock and subtract from that customer, or from the order's customer when it is missing; an award does it after its commit when that is another customer. The erased-account check in `change()` asks about that same customer, so `ErasedAccount::predates_erase()` takes an optional user id. Add the meta to the ones Subscriptions must not copy — `includes/Engine/Earning/PendingPoints.php`, `includes/Engine/Privacy/ErasedAccount.php`, `includes/Integrations/Subscriptions/SubscriptionsIntegration.php`, `tests/php/integration/Engine/Earning/MovedOrderPendingTest.php` (new), `tests/php/integration/Integrations/Subscriptions/SubscriptionCartTest.php` [size: M]
- [x] T5 Move the figure when the order moves. `OrderListener` listens to `woocommerce_after_order_object_save`: when the customer changed, it calls `unstage()` if someone else holds an unreleased figure, then `on_stageable()` if the order has a customer and isn't finished or a draft. The two are separate transactions, so no request holds two customers. Saves that move nothing must run no query of ours — `includes/Engine/Earning/Listeners/OrderListener.php`, `tests/php/integration/Engine/Earning/MovedOrderPendingTest.php` [size: M]
- [x] T6 Check the first customer's milestones on a refund (Pro). `MilestoneReconcile::reconcile()` runs for the order's customer and for each other customer who holds an earn row that references the order. For those, each paid order that earned for them and moved away is added to their standing with `MilestoneStanding::with_order()`, unless refunded in full; an erased record is skipped — `includes/Pro/Milestones/MilestoneReconcile.php`, `tests/php/integration/Pro/Milestones/MovedOrderMilestoneTest.php` (new) [size: M]
- [x] T7 Update the docs: the column and what each unique index guards, the new order meta, the move on save, the 1054 fallback, a decision entry beside "One idempotency column for the ledger", and the Coverage rows — `docs/knowledge/architecture.md`, `docs/knowledge/decisions.md`, `docs/knowledge/helpers.md`, `docs/knowledge/testing.md` [size: S]

## Verify
All 22 cases of BS-28, by number. A is the first customer, B the new one, and the order paid or holds 100 points for A unless the case says otherwise. Cases 1, 7, 9 and 11 must fail on the code before this plan.

Earning once:
- ✅ 1: paid to A, moved to B, completed again → B has 0, A keeps 100, the order has the new note once (integration)
- ✅ 2: as 1, then moved back to A and completed again → A still has 100 (integration)
- ✅ 3: same customer, Completed, Processing, Completed → still 100 (integration)
- ✅ 4: cases 1 and 3 with `order_claim` emptied, as on a row from before the update → nothing new (integration)
- ✅ 5: A is excluded and earned nothing, moved to B, completed again → B earns once (integration)
- ✅ 6: paid to A, moved to B, the admin grants points, through the REST route and through the earning service directly → refused, nothing new (integration)
- ✅ 7: B would reach a first-order milestone, or a renewal award, with A's paid order → B gets 0 from it (integration)
- ✅ 8: one order of A pays order points and a milestone → both rows are written (integration)

Pending points:
- ✅ 9: open order moved from A to B → A loses the 100, B has the order's figure (integration)
- ✅ 10: as 9 while B has another open order, then the moved one completes → B earns once and the other order's pending stays (integration)
- ✅ 11: open order moved to a guest → A loses the 100, and completing it earns nothing for anyone (integration)
- ✅ 12: customer and Completed changed in one save → A's pending is 0, B earns once (integration)
- ✅ 13: moved from A to B to C and saved three more times → only C holds the figure, once (integration)
- ✅ 14: moved, then cancelled, and moved, then failed → A and B both hold 0 (integration)

Refunds and erasing:
- ✅ 15: paid to A, moved to B, half refunded, then fully → A loses 50, then the other 50, B never changes (integration)
- ✅ 16: as 15 with a spend milestone of A → a small refund that still reaches the step keeps it, one that drops below it takes it from A (integration)
- ✅ 17: a refund deleted after the move → its points go back to A (integration)
- ✅ 18: A's loyalty data erased, moved to B, completed again → nothing new (integration)

Overlap, upgrade and downgrade:
- ✅ 19: another request's row for A lands just before B's insert → one row, the outcome is a duplicate, nothing is thrown (integration)
- ✅ 19, for real: two WP-CLI processes on the wp-env dev site award one order at once, one for A and one for B, each held before its insert, on order tables and on post storage → one earn row, no error and no deadlock in the log (manual) — proof: `wp eval-file` twice at once on MariaDB 12.3, both storages → one row for A (100), B `duplicate` with 0, `Innodb_deadlocks` 0
- ✅ 20: the install run twice → the schema check reports nothing and the column has one unique index (integration)
- ✅ 20, for real: the 1.1.1 zip with paid orders on a fresh site, updated to this build → the column and its index exist, and every row and balance is as before (manual) — proof: v1.1.1 from git with two paid orders, then this build → column 1, index 1, same row hash, balances 100,100
- ✅ 21: every ledger insert that names the column fails with error 1054 → points are still awarded once, and one warning is logged (integration)
- ✅ 22: this build awards an order, 1.1.1 is put back, the same customer's order goes to Processing and to Completed → still 100 (manual) — proof: 1.1.1 put back, three orders completed again → 3 rows, same hash, balances 100 each

And:
- ✅ The claim is null for referral, review, redeem and refund keys, and differs per milestone step (unit)
- ✅ Subscriptions doesn't copy the new order meta to a renewal (integration)
- ✅ Saving an order that didn't move runs no query on our tables (integration)
- ✅ `vendor/bin/phpunit -c tests/php/unit.xml.dist` → exit 0
- ✅ `yayh test run integration` → exit 0
- ✅ `vendor/bin/phpcs includes/Database includes/Engine includes/Repositories includes/Services includes/Pro/Milestones includes/Integrations/Subscriptions` → exit 0
- ✅ The older `PurchaseLifecycleTest`, `ReversalFlowTest`, `OrderPointsGrantTest` and `LedgerRefundRedeemTest` pass, each run alone as `docs/knowledge/testing.md` says (manual) — proof: each run alone in wp-env → OK (4, 6, 5 and 3 tests)
- ✅ On the dev site with order tables on, cases 1, 9 and 11 done by hand on the order screen → the note, My Points and the Pending column in Customers show what the picture says (manual) — proof: browser run on Pro and Free → the note once; Pending A 10, B 0, then A 0, B 10, then both 0 for a guest
- ✅ The Lite zip builds and `scripts/validate-build.php` passes; cases 1 and 9 repeated on it → same result (manual) — proof: `./scripts/run.sh release lite 1.1.1 --no-prompt` → 21 checks passed, 1 skipped (headless boot); the zip installed on both storages → B 0 from A's paid order, pending moved
- ✅ The spec `earn-on-completed-order` still passes (e2e)

## Risks
- **The new column on a busy store.** `dbDelta` adds a column and a unique index to the ledger, which can hold up writes for a moment on a large table. Every existing row has NULL there, so the index can't fail on old data.
- **Development sites.** Tables change only when the version changes, so a site already at 1.1.1 lacks the column until the version is bumped or the plugin is activated again. Awards work meanwhile through the 1054 fallback, but without the database's guard.
- **Two requests at once** where A earns only one trigger and B only another: only the check covers it, not the index. The order would have to be moved in the same instant.
- **After a downgrade to 1.1.1** a moved order can pay twice again, as that version always could.
- **A save hook on every order.** T5 runs on each order save, checkout included. It must stop at the order's own loaded meta when nothing moved.
- **Roll back** by reverting the PR. The column and the order meta can stay: nothing else reads them.
