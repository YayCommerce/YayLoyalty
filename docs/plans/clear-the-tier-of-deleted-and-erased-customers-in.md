---
id: P-34
title: Clear the tier of deleted and erased customers in the daily review
status: done
from: BS-24
roadmap: R-41
design:
picture: confirmed 2026-12-24
mockup:
type: fix
branch: fix/p-34-clear-the-tier-of-deleted-and-erased-customer
pr: 342
editions: [pro]
created: 2026-12-24
---
# P-34 Clear the tier of deleted and erased customers in the daily review

<!-- yay:links -->
[PR #342](https://github.com/YayCommerce/YayLoyalty/pull/342) · [BS-24](../brainstorms/2026-12-24-the-daily-tier-review-clears-the-tier-of-customers.md) · [R-41](../roadmap/v1.1.2.md#r-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased-customers) · [R-41 brief](../briefs/R-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased.md)
<!-- /yay:links -->

## Goal
The Pro daily tier review stops getting stuck on customers whose WordPress account was deleted or erased, and reviews the real customers behind them ([R-41 brief](../briefs/R-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased.md)). Done means:
- With 100 or more deleted or erased customers whose hold ended, the review still reaches real customers and stops queuing itself.
- Once their hold or manual tier has ended, a deleted or erased customer is still in Customers, with no tier, no hold and no manual tier.
- A real customer behind them moves to the tier their points qualify for, and their Activity log shows "Tier hold ended".
- An ended manual tier on a deleted or erased customer no longer blocks the review, in Lifetime too.

## Decisions
- **Clear the tier at review time** (BS-24): the review empties the tier columns of a gone customer instead of skipping them, with no migration. Stores already stuck recover on their own.
- **When** (the user, BL-76): once the hold or the manual tier ends, not at the first review after the deletion.
- **Lifetime** (the user, BL-77): an ended manual tier on a gone customer is cleared there too, along with their tier. The rest of Lifetime stays the same.
- **Customers list** (the user, BL-78): erased customers stay hidden unless "Show erased customers" is on.
- **Everything is cleared together, silently** (BS-24): no Activity log line, no entry bonus and no `yayloyalty_tier_changed`.
- **Each clearing is logged** (the user, 2026-12-24): one line per record in WooCommerce › Status › Logs, source `yayloyalty`, with the user id and the old tier, hold and manual tier values, so a wrong clearing can be traced. No name or email. It uses `Log::warning()`, because `Log::debug()` writes nothing unless `WP_DEBUG` is on.
- **Only the daily review clears** (BS-24): ledger events, sweeps and a manual tier set or removed by staff keep skipping gone customers.
- **The last progress value stays** (developer): `tier_progress_value` describes points, not a tier. `tier_achieved_at` is emptied and `tier_evaluated_at` is set to now.
- **The daily manual tier step checks the end date again under the lock** (developer), as `end_hold()` does, for real customers too: a manual tier staff renewed or removed after the job read its list is left alone. Staff removing one still works at any time.

**Keeps working:** the review of real customers in all three modes; a Calendar hold is still due only after its last second; a user removed from one multisite site still counts as real; nothing runs while tiers are off or the licence is paused.

**Not in this plan:**
- Deleting loyalty records, a button to run the review, and real customers whose review fails every time.
- Gone customers with a tier but no end date on record: deleted in Lifetime before the store moved to Rolling or Calendar (the sweep skips them, so they never get a hold), or holding a manual tier with no end and no hold. They never block the review, but they keep their tier and stay in the member counts.

## Picture
From BS-24.

**Example:** 250 deleted customers with an ended hold, then Anna (Gold, hold ended).
- Today: the same 100 come back every run, Anna stays Gold, the job never stops.
- After: run 1 clears 100, run 2 clears 100, run 3 clears 50 and reviews Anna. The follow-up runs are queued straight away; then the job waits for the next day.

**What a merchant sees** beyond the brief:
- Customers and the customer drawer: a cleared record shows "—" / "No tier".
- Tiers page: member counts go down, because they include deleted and erased records today.
- Stores already stuck recover by themselves after the update.

**Data:** nothing new stored in the database; each clearing adds one WooCommerce log line. The record's tier, hold and manual tier are emptied; points and history stay.

**Free:** no tiers, no change. **Pro:** all of the above.

**Assumptions, confirmed:**
- Clearing a gone customer adds no Activity log line and fires no `yayloyalty_tier_changed`, so no automation runs.
- When either the hold or the manual tier ends, everything tier-related is cleared, even if the other is still running.

## Tasks
- [x] T1 Let the two daily end steps clear a gone customer: `apply()` takes a flag that `end_hold()` always passes and `clear_floor()` passes only when it has no staff actor. With the flag and no account, it locks the row with `find_for_update()` (stop when it is gone, never create one), runs the step's due check, then empties the tier, hold and manual tier columns through `set_tier_state()`, logs the old `tier_id`, `tier_achieved_at`, `tier_held_from`, `tier_held_until`, `tier_manual_id` and `tier_manual_until` with the user id through `Log::warning()` inside `Transaction::after_commit()`, so a rolled-back clearing logs nothing, and stops. `end_hold()` has a due check; `clear_floor()` has none, so add one for a call with no staff actor, real customers included: under the lock, do nothing unless `tier_manual_id` is set and `tier_manual_until` is at or before now. Update the class docblock, which says every entry point does nothing for a missing user. The older `test_calendar_floor_end_starts_a_period_hold` ends a manual tier that still has 30 days, so set its `tier_manual_until` in the past first, as the Rolling test there does. Test the rest through `TierRunner::run()`, and the new due check on `clear_floor()` itself — `includes/Pro/Services/TierEvaluator.php` (`apply()`, `end_hold()`, `clear_floor()`), `tests/php/integration/Pro/Tiers/TierRunnerTest.php` (new), `tests/integration/Services/TierEvaluatorTest.php` [size: S]
- [x] T2 Say in the docs that the daily review clears gone customers while every other path skips them, and list the new test — `docs/knowledge/architecture.md` (the Tiers line), `docs/knowledge/testing.md` (the Coverage table) [size: S]

## Verify
- ✅ The blocking tests below fail on the code before T1. Each asserts first that the real customer is not among the first 100 ids its query returns: manual tiers come by ascending user id, so the real customer needs a higher id than the gone ones; holds come by earliest end, so theirs ends last. "Queues" counts the pending async `yayloyalty_tier_run` actions a run adds, not the daily recurring one (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ Rolling, 100 deleted customers with an ended hold and one real Gold customer behind them who qualifies for less: the first run clears the 100 and queues one more run; the second moves the real customer to the tier their points give, with a `hold_end` activity row, and queues nothing (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ The same in Calendar mode (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ Calendar, one gone customer whose hold ends this very second: left for the next run. A test of its own, which sets the hold just before the run and starts again if `Dates::now()` moved on meanwhile (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ 100 deleted customers with an ended manual tier no longer block a real one, in Rolling and in Lifetime (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ A customer erased through the privacy eraser, hold ended: the record keeps its points, loses tier, hold and manual tier, and gets no new activity row and no `yayloyalty_tier_changed` (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ Each cleared record writes one `yayloyalty` log line with its user id and old tier values, and no name or email; a real customer's review and a record left alone write none. Read it through the `woocommerce_logger_log_message` filter (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ Only one of the two ended on a deleted customer, the hold or the manual tier, while the other still runs: tier, hold and manual tier are all emptied (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ On a cleared record `tier_achieved_at` is empty, `tier_evaluated_at` is the time of the run and `tier_progress_value` is unchanged (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ `clear_floor()` with no staff actor changes nothing while the manual tier is still running, for a real and for a deleted customer; with a staff actor it still removes a real customer's running one (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ An account lookup that fails for a moment never clears a real customer; the next run reviews them (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ Left alone: a deleted customer whose hold is still running, a deleted Lifetime customer with no manual tier, and a deleted customer whose manual tier staff remove (integration) — proof: `yayh test run integration --id=P-34` → OK (12 tests, 474 assertions)
- ✅ `yayh test run integration --id=P-34` → exit 0
- ✅ `vendor/bin/phpcs includes/Pro/Services/TierEvaluator.php` → exit 0
- ✅ The older `TierEvaluatorTest` still passes: `vendor/bin/phpunit -c phpunit-integration.xml.dist tests/integration/Services/TierEvaluatorTest.php` in wp-env's tests site (the file alone: a `--filter` over the whole older suite stops on a missing `WC_Email`), on a site set up as `docs/knowledge/testing.md` says — proof: that command → OK (31 tests, 224 assertions)
- ✅ On a Pro test site in Rolling mode, delete the account of a customer with a tier, set their `tier_held_until` to yesterday in the database and run `yayloyalty_tier_run` under Tools › Scheduled Actions: Customers still lists them with "—" as tier, their drawer says "No tier", and the tier's member count on Tiers is one lower — proof: wp-env dev site, the job run with `wp action-scheduler run --hooks=yayloyalty_tier_run`: list row "—" with 5,000 points, drawer "No tier" (browser), Gold `member_count` 2 → 1 (REST)

## Risks
- **Clearing a real customer.** A cleared tier can't be restored except from a backup or by hand from the log line, which WooCommerce deletes after its log retention period (30 days by default), so the clearing depends only on `get_userdata()` returning false twice without a database error (it also answers false when its query fails), and on the hold or manual tier having ended, checked again under the row lock.
- **Lower member counts.** Tiers counts deleted and erased customers today, so counts drop after the update. Say it in the commit body so the changelog picks it up.
- **A large backlog** is cleared 100 per run, each run queued right after the last, so a stuck store catches up in the background. Its first review writes one log line per cleared record.
- **An erase during the review** moves the record to an anonymous id; the moved record is reviewed in a later run. The old id is skipped when its account is gone. When the account still exists, `ensure_and_lock()` creates an empty record for it, as today; rare, and not changed here.
- Roll back by reverting the PR. Tiers already cleared stay cleared; points and history are untouched.
