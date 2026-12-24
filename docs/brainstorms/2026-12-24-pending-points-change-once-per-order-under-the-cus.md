---
id: BS-26
title: Pending points change once per order, under the customer's lock
status: decided
from: R-60
decision: Lock the customer, then read the order from the database
picture: skipped brief R-60 covers it
mockup:
created: 2026-12-24
---
# BS-26 Pending points change once per order, under the customer's lock

<!-- yay:links -->
[R-60](../roadmap/v1.1.2.md#r-60-pending-points-can-be-counted-twice-when-two-requests-overlap) · [R-60 brief](../briefs/R-60-pending-points-can-be-counted-twice-when-two-reque.md)
<!-- /yay:links -->

## Problem
The gateway's payment notice and the shopper's thank-you page can report one order at the same moment. Both see an order with no pending points and both add them, so 50 shows as 100. Completing the order takes off 50 and the other 50 stays for good. Balances are not affected.

Reproduced on 2026-12-24 with two WP-CLI processes on a wp-env site (order tables on), each held for 3 seconds before its write. The right answer is 50 in every row; the last two had a second order's 50 beside them.

| Two at once | Now | Lock, then read the database |
|---|---|---|
| `stage()` | 100, and the order holds the figure twice | 50 |
| `release()` | 0, the other order's 50 is lost | 50 |
| `unstage()` (Failed, new in P-35) | 0, the other order's 50 is lost | 50 |

**A lock alone does not fix it.** Locking the customer row and then calling today's methods gave the same wrong figures: `wc_get_order()` hands back the order this request already loaded. Only a forced read (`read_meta_data( true )`) on the instance that is then written saw the other request's figure.

## Direction
**Lock the customer, then read the order from the database.** Size S.

- `stage()`, `release()` and `unstage()` in `PendingPoints` do their check and both writes in one `Transaction::run()`: lock the customer row (`CustomerRepository::ensure_and_lock()`), read the order's figure from the database, then decide.
- `stage()` also checks under the lock that the order is still open and has not earned. Otherwise a slow request could add points just after another one completed the order, and nothing would take them off again.
- The award already locks the customer first and calls `release()` inside its transaction, so the lock order stays customer, then order.
- An order with no customer has no total to protect and takes no lock.

Why: it uses the lock the ledger already takes, adds no table, setting or stored data, and is the approach that held in the test above.

What would change my mind: a store where the customer lock is held long enough to time out at checkout. Then a claim row per order is worth its table.

## Discarded
- **One row per order in a table of our own**, with a unique key as the claim: the database refuses the second request by itself, but it needs a new table, a move of the figures now on orders, and a change in every reader. Too much for this fix.
- **A named MySQL lock per order** (`GET_LOCK`): it isn't tied to the transaction, so inside an award it could be let go before the commit, and it has the same stale-order trap.
- **Add up the customer's open orders each time instead of adding and subtracting:** also repairs old drift, but costs an order query on every status change, on both kinds of order storage.

## Risks and edge cases
- **A read before the lock.** Inside a transaction that had already read the table, the forced read still saw the old figure. So nothing may be read between opening the transaction and taking the lock. Inside a transaction another plugin opened, this can't be guaranteed.
- **The order is moved to another customer meanwhile:** the lock is on the customer read before it, so the customer has to be checked again after the lock (see R-47).
- **A lock wait that times out** is logged by `ListenerGuard` and the order still saves; pending would then miss that change.
- The redeemed points returned on Failed must still come back when the pending update fails (P-35).
- Both kinds of order storage need the check; the test above ran on order tables only.
- A test inside the WordPress suite runs in one connection, so the overlap needs a second connection or a simulated write.
- Lite and Pro share this code; milestones, renewals and guest claims stage through the same method.

## Open questions
None. Totals already inflated on a store are not repaired: the brief doesn't ask for it, and it follows the user's choice for failed orders in BS-25.
