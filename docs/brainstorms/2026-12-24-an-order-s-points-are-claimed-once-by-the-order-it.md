---
id: BS-28
title: An order's points are claimed once, by the order itself
status: decided
from: R-47
decision: Claim the order in its own unique column and keep the customer key
picture: confirmed 2026-12-24
mockup:
created: 2026-12-24
---
# BS-28 An order's points are claimed once, by the order itself

<!-- yay:links -->
[R-47](../roadmap/v1.1.2.md#r-47-an-order-moved-to-another-customer-earns-points-a-second-time) · [R-47 brief](../briefs/R-47-an-order-moved-to-another-customer-earns-points-a.md)
<!-- /yay:links -->

## Problem
Staff move an order from customer A to customer B in WooCommerce. If the order had already completed and completes again, B earns its points too and the store pays twice. If it was still open, A's pending points never leave.

Checked in the code on 2026-12-24 (read, not run):
- **The key names the customer.** `earn:B:order:ID:purchase` is new after the move, so the unique index lets it in (`EarningService.php:515`). An admin grant composes the same key (`:341`).
- **Pending leaves the wrong customer.** `PendingPoints::change()` works on the order's customer now (`PendingPoints.php:133`), so the figure staged for A is taken off B, and can eat B's pending points from another order.
- **An order pays several rows**, one per trigger: order points, a renewal, each milestone step. One key per row can't tell that the whole order was already paid to someone else.
- **After a partial refund, milestones are checked for the order's customer now** (`MilestoneReconcile.php:60`), so A's steps are not looked at.
- Clawbacks already take the customer from the earn row (`LedgerService.php:431`), so A's order points come back from A.

## Picture
Confirmed by the user on 2026-12-24. Rests on brief R-47 (ready): its steps, rules and done when stand.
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
Decided by the user:
- Pending points on orders opened before the update are not handled: the plugin is new and has few users.
- If the order earned nothing for A, B still earns when it completes again.
- Milestones after a partial refund are checked for the customer who earned them. The brief doesn't mention milestones.

## Direction
**A second unique column claims the order; the customer key stays.** Size S to M.

- The ledger gets a nullable column with a unique index, filled on earn rows that reference an order with the order and trigger, without the customer. The database then refuses a second row for the same order and trigger, whoever it is for. `idempotency_key` doesn't change.
- Before any order award or admin grant, an earn row of this order that belongs to another customer stops it. Referral rows don't count (`LedgerEntry::get_own_order_id()`). This covers rows from before the update, and triggers the first customer never earned.
- When the new index refuses a row, the winning row is read past the transaction's snapshot and the award answers "duplicate". Today `LedgerService::existing_for()` would throw.
- Staging stores on the order whose total holds the figure. `release()` and `unstage()` take it off that customer. Saving an open order with a new customer moves the figure: off the old one, then staged again for the new one, or for nobody when it is a guest.
- `MilestoneReconcile` checks the customers who hold this order's milestone rows as well as the order's customer.
- If the column is missing because the host refused the change, awards go on with the customer key alone and a warning is logged.

Why: the database guards the order even when two requests overlap, a store that goes back to 1.1.1 still recognises its paid orders by the old key, and erasing a customer needs no change because the new column holds no customer id.

What would change my mind: a store where adding the column fails often. Then the check would have to run under a lock on the order.

## Discarded
- **Replace the customer in the key with the order** (the brief's hint): after a downgrade to 1.1.1, completing a paid order again would pay it again, and erasing a customer would rewrite the key and free it.
- **Change the key and nothing else:** milestones and renewals could still pay B, and orders paid before the update would earn again for the same customer.
- **Keep the key and lock the order during the award:** an award would hold locks on two customers and the order, and two requests could block each other.
- **Move the earned points to the new customer:** out of scope in the brief; Adjust points does it.

## Risks and edge cases
- **Going back to 1.1.1** brings the original bug back for moved orders. Nothing in this version can change that.
- **Two requests at once** where A earns only one trigger and B only another: the unique column doesn't cover it, only the check does. It needs the order moved within the same moment.
- **Lock order.** Moving pending points touches two customers. Take one off, then stage the other, in separate transactions, so no request holds both.
- The column is added by `dbDelta` on every version bump, so the upgrade must stay safe to run twice.
- Lite and Pro, order tables and legacy post storage, PHP 7.4.

**Tests the user asked for.** The plan's Verify covers every row. Cases 1, 7, 9 and 11 must fail on today's code first. A had 100 points from the order unless the row says otherwise.

| # | Case | Expected |
|---|---|---|
| 1 | Paid to A, moved to B, completed again | B 0, A keeps 100, the order has the note |
| 2 | As 1, then moved back to A and completed again | A still 100 |
| 3 | Same customer, Completed, Processing, Completed | still 100 |
| 4 | 1 and 3 with a row from before the update (new column empty) | nothing new |
| 5 | A earned nothing, moved to B, completed again | B earns once |
| 6 | Paid to A, moved to B, the admin grants points for the order | nothing new |
| 7 | Pro: B would reach a milestone or a renewal award with A's paid order | B gets 0 from it |
| 8 | One order of A pays order points and a milestone | both are paid |
| 9 | Open order moved A to B | A loses the 100 pending, B has the order's |
| 10 | As 9, B has pending points from another order, then it completes | B earns once, the other order's pending stays |
| 11 | Open order moved to a guest | A loses the 100 pending, nobody earns |
| 12 | Customer and Completed changed in one save | A's pending is gone, B earns once |
| 13 | Moved A to B to C, and saved several times | only C has it, nothing counted twice |
| 14 | Moved, then cancelled or payment failed | nobody holds its pending points |
| 15 | Paid to A, moved to B, refunded in part, then in full | taken from A only, in proportion, 100 at most |
| 16 | As 15 with a milestone (Pro) | checked for and taken from A |
| 17 | A refund deleted after the move | the points go back to A |
| 18 | A's data erased, moved to B, completed again | nothing new |
| 19 | Two requests award one order, one for A and one for B | one row, no error logged |
| 20 | Upgrade from 1.1.1, run twice | the column is there, rows and balances unchanged |
| 21 | The host refuses the new column | awards still work, a warning is logged |
| 22 | Back to 1.1.1, same customer, completed again | nothing new |

Case 19 needs a second database connection. Cases 20 and 22 also need a check with the real 1.1.1 build. The shared cases run in both editions and on both kinds of order storage.

## Open questions
None.
