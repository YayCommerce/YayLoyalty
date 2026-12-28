---
id: BL-91
title: The daily birthday job can skip a day when its run time drifts past midnight
kind: deferred
status: open
from: R-58
affects: []
default: The job stays as it is; R-58 ships without it
decision:
created: 2026-12-28
---
# BL-91 The daily birthday job can skip a day when its run time drifts past midnight

<!-- yay:links -->
[R-58](../roadmap/v1.1.2.md#r-58-editing-a-birthday-across-the-new-year-pays-birthday-points-twice-in-a-few-days) · [R-58 brief](../briefs/R-58-editing-a-birthday-across-the-new-year-pays-birthd.md)
<!-- /yay:links -->

The work left: make sure every calendar day's birthdays are paid, even when the daily job runs late.

- **Cause:** `ExpiryRunner::keep_daily()` schedules the job every 24 hours from the moment it was first set up (`includes/Engine/Expiry/ExpiryRunner.php:65`). Action Scheduler counts the next run from when the last one actually ran (`ActionScheduler_ActionFactory::repeat()`), so the time only moves later. A run at 23:59 can be followed by one just after midnight two days on, and the day between is never looked at. Read in the code, not reproduced.
- **Who loses:** with Award early at 0, shoppers born on the skipped day get no bonus that year. A 29 February shopper waits four more years. With Award early at 1 day or more, the next run still finds them.
- **Where it would go:** `includes/Pro/Birthday/BirthdayRunner.php` (also look back at days missed since the last run) or the schedule itself. Paying a day late means the bonus comes after the birthday, so the 12-month check of [BS-34](../brainstorms/2026-12-28-birthday-points-come-at-least-12-months-apart.md) must still pay the next birthday.
- **Why it waited:** a separate, existing bug; the user kept it out of R-58 on 2026-12-28.
