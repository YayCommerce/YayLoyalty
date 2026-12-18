---
item: R-41
title: The daily tier job gets stuck on deleted or erased customers
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-41 The daily tier job gets stuck on deleted or erased customers

<!-- yay:links -->
[R-41](../roadmap/v1.1.2.md#r-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased-customers)
<!-- /yay:links -->

## In one line
The Pro daily tier review stops getting stuck on customers whose WordPress account was deleted or erased. Real customers whose tier hold ended are reviewed again and move to the tier they qualify for.

## Problem
- Pro stores with tiers on Rolling or Calendar (Tiers › Qualification) review each day the customers whose hold ended.
- When a customer's WordPress account is deleted, or their data is erased through the WordPress privacy tools, their loyalty record keeps its tier and hold. The daily review skips them but never clears them, so they come back first in every batch.
- Once 100 or more of these records have an ended hold, every run gets the same 100, changes nothing and queues itself again, without end. Real customers behind them keep tiers they no longer qualify for, and the job keeps running in the background all day.
- How we know: code review of v1.1.1, 2026-12-18. Not yet reproduced on a site.

## What the user sees
1. A merchant deletes a customer's WordPress account, or erases their data under Tools › Erase Personal Data.
2. The next daily tier review takes that record's tier and hold off and does not look at it again.
3. A real customer whose hold ended is reviewed in the same run or the next one. Their tier changes to the one their tier points qualify for, and their Activity log shows "Tier hold ended".
4. In YayCommerce › YayLoyalty › Customers, that customer's tier is the new one.
5. Once every ended hold is reviewed, the job stops and runs again the next day.

## Rules and edge cases
- Pro only; Lite has no tiers.
- Applies to Rolling and Calendar, the modes that hold a tier. Lifetime is unchanged.
- The same rule covers a manual tier floor whose end date passed on a deleted or erased customer.
- A deleted or erased record never blocks the review of other customers, however many there are.
- An erased record stays anonymous; clearing its tier writes no customer name anywhere.
- Stores already stuck in 1.1.1 recover on their own: the first run after the update clears the dead records and then reviews the real customers.
- Real customers who kept a tier too long move to the right tier on that run, as if their hold just ended.

## Out of scope
- Deleting loyalty records of deleted WordPress users.
- Changing how holds, windows or calendar periods are counted.
- A button to run the tier review by hand.

## Done when
- [ ] With 100 or more deleted or erased tiered customers whose hold ended, the daily tier run still reviews real customers and stops requeueing itself.
- [ ] After a run, a deleted or erased customer shows no tier and no hold.
- [ ] A real customer whose hold ended behind those records moves to the tier their points qualify for, and their Activity log shows "Tier hold ended".
- [ ] The same holds for a manual tier floor that ended on a deleted customer.
- [ ] Lifetime mode stores behave as in 1.1.1.

## Open questions
- Does a customer who drops a tier in that first catch-up run get any tier email? Leaning: whatever an ordinary hold end sends today, nothing extra.
- Should the cleared records also leave the Customers list? Leaning: no, only the tier and hold are cleared in 1.1.2.

## For developers
- Cause: `includes/Pro/Services/TierRunner.php:66-80, :106-108` requeues while a full batch comes back; `TierEvaluator.php:317` `apply()` returns early when `get_userdata()` is false; `CustomerRepository.php:462-476` `hold_ended_user_ids()` orders by `tier_held_until` (and `:441-455` `floor_ended_user_ids()`); `CustomerRepository.php:328-336` erase reassign keeps the tier columns.
- Fix hint: clear `tier_id` / `tier_held_until` (and the floor) for rows with no WP user, or exclude them from the batch query; requeue only when the batch changed something.
