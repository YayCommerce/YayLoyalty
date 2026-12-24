---
id: BS-24
title: The daily tier review clears the tier of customers who are gone
status: decided
from: R-41
decision: Clear the tier at review time
picture: confirmed 2026-12-24
mockup:
created: 2026-12-24
---
# BS-24 The daily tier review clears the tier of customers who are gone

<!-- yay:links -->
[R-41](../roadmap/v1.1.2.md#r-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased-customers) · [R-41 brief](../briefs/R-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased.md)
<!-- /yay:links -->

## Problem
A Pro store with tiers reviews each day the customers whose tier hold or manual tier ended. Once 100 or more of them have a deleted or erased account, the job runs without end and the real customers behind them keep tiers they may no longer qualify for. The brief for R-41 is ready and settles the behaviour, except three points, settled under Open questions.

**Cause** (read in the code, not reproduced):
- `TierEvaluator::apply()` returns at once when the account is gone (`includes/Pro/Services/TierEvaluator.php:317`), so nothing on the record changes.
- `CustomerRepository::hold_ended_user_ids()` and `floor_ended_user_ids()` select on the tier columns alone, in a fixed order, so the same records come back in every batch.
- `TierRunner::run()` queues itself again whenever a batch is full (`includes/Pro/Services/TierRunner.php:57`, `:73`).

The manual tier step runs in every mode, so the loop can also happen in Lifetime. The sweep is not affected: it moves on by user id.

## Picture
**Example:** 250 deleted customers with an ended hold, then Anna (Gold, hold ended).
- Today: the same 100 come back every run, Anna stays Gold, the job never stops.
- After: run 1 clears 100, run 2 clears 100, run 3 clears 50 and reviews Anna. The follow-up runs are queued straight away; then the job waits for the next day.

**What a merchant sees** beyond the brief:
- Customers and the customer drawer: a cleared record shows "—" / "No tier".
- Tiers page: member counts go down, because they include deleted and erased records today.
- Stores already stuck recover by themselves after the update.

**Data:** nothing new stored. The record's tier, hold and manual tier are emptied; points and history stay.

**Free:** no tiers, no change. **Pro:** all of the above.

**Assumptions, confirmed:**
- Clearing a gone customer adds no Activity log line and fires no `yayloyalty_tier_changed`, so no automation runs.
- When either the hold or the manual tier ends, everything tier-related is cleared, even if the other is still running.

## Direction
**Clear the tier at review time.** Size S.

When the daily review reaches a due record whose account is gone, `TierEvaluator` empties its tier, hold and manual tier columns instead of returning. It stays the only writer of those columns, through `CustomerRepository::set_tier_state()` under the row lock. The record then no longer matches either query, so every batch makes progress. Only the two daily end steps (`end_hold()`, `clear_floor()`) clear; ledger events and sweeps keep skipping gone accounts.

Why: it removes the cause, needs no migration or new stored state, and repairs stores that are already stuck.

What would change my mind: the product owner wants the tier gone as soon as the account is. Then clearing on deletion and erasure is added on top.

## Discarded
- **Leave gone customers out of the two queries:** the smallest change, but they keep their tier forever, which the brief rules out.
- **Clear when the account is deleted or erased:** immediate, but stuck stores need a separate cleanup, and accounts deleted straight from the database are missed.
- **Remember where the job stopped:** also covers customers whose review keeps failing, but the tier never comes off and it adds stored state.

## Risks and edge cases
- A record can be erased between the query and its review, which moves it to an anonymous id. Lock with `find_for_update()`, not `ensure_and_lock()`, which would create an empty record for the old id. The moved record is picked up by a later run.
- The account check must stay `get_userdata()`: on multisite, a user removed from one site still exists and must be reviewed as a real customer.
- A Calendar hold is due only once its last second has passed; the clearing follows the same rule.
- Tiers turned off or a paused licence: the job does nothing, as today.
- Not covered: 100 or more real customers whose review fails every time would still loop. No sign that this happens.
- The loop needs a test that fails before the fix, at the integration layer, for a hold and for a manual tier.
- The lower member counts belong in the changelog.

## Open questions
None. Settled by the user on 2026-12-24, without waiting for the product owner:
- **BL-76** A gone customer loses their tier when their hold or manual tier ends, not at the first review after the deletion.
- **BL-77** An ended manual tier on a gone customer is cleared in Lifetime too; the rest of Lifetime stays the same.
- **BL-78** Erased customers stay hidden in Customers unless "Show erased customers" is on.
