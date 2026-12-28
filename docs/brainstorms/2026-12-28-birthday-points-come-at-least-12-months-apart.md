---
id: BS-34
title: Birthday points come at least 12 months apart
status: decided
from: R-58
decision: 12-month check and a full-date key
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-34 Birthday points come at least 12 months apart

<!-- yay:links -->
[R-58](../roadmap/v1.1.2.md#r-58-editing-a-birthday-across-the-new-year-pays-birthday-points-twice-in-a-few-days) · [R-58 brief](../briefs/R-58-editing-a-birthday-across-the-new-year-pays-birthd.md)
<!-- /yay:links -->

## Problem
On a Pro store with a Birthday campaign, a shopper can be paid twice in a few days by editing their birthday in My Account › Account details. Paid on 31 December, they change it to 1 January and are paid again the next day. With Award early at 7 days, a shopper paid in June who changes it to 2 January on 26 December is paid again that day. The campaign promises "Once a year".

Cause: the payout key is the year of the next birthday, not the time since the last bonus (`includes/Pro/Birthday/BirthdayRunner.php:89-94`, `includes/Pro/Birthday/BirthdayHandler.php:54-58`). A new date in another year makes a new key. Read in the code, not reproduced in a run.

Also found:
- **The year key can also block a bonus that is due.** Paid early on 26 December 2025 for 2 January 2026, the key is `2026`. The shopper changes the birthday to 30 December. On 30 December 2026 the 12 months have passed, but the key `2026` is taken, so nothing is paid. The 12-month check alone (the brief's hint) leaves this.
- **29 February is paid on 28 February in other years** (`includes/Pro/Birthday/BirthdayWindow.php:52-57`, `:63-69`), on purpose.
- **Time zones are right today:** the run uses the site's day (`BirthdayRunner.php:60`). The ledger stores UTC, so the new check must convert it.

Decided by the user on 2026-12-28:
- A 29 February birthday is paid only for a real 29 February, so in leap years only. Never on 28 February.
- The 12 months are counted in the site's calendar days, not UTC days.

## Picture
```
Rests on: brief R-58 (ready). As the brief says: the 12-month gap, Award early, free
edits of the birthday, no new setting, the line on save.
Checked: 6 statements against the code, 2 differ

Decided by the user:
  A 29 February birthday is paid only for a real 29 February: 2028, 2032...
  With Award early at 7 days it is paid on 22 February 2028.
  The 12 months are compared in the site's days, not UTC. Tested on a UTC+7 site.

Shopper, My Account > Account details, on Save:
  Paid on 31 December 2026, birthday changed to 1 January:
    "Birthday points come once every 12 months.
     Your next ones arrive on January 1, 2028."
  Birthday changed to 29 February, not held back by the 12 months (new, not in the brief):
    "February 29 birthdays earn points in leap years only.
     Your next ones arrive on February 29, 2028."
  Any other change: nothing extra.

Free: unchanged      Pro: as above
Data: no new table, column or setting. New bonus rows store the full birthday date
      (20280101) instead of the year (2028). Old rows stay as they are.

Assumptions, confirmed by the user:
  A change to 29 February inside the 12 months can mean a long wait: paid in June 2027,
  the next bonus is in 2032, because 29 February 2028 is less than 12 months away.
  Paid on 29 February 2028, then changed to 28 February: 28 February 2029 counts as
  12 months later and is paid.
  The daily job that can skip a day is an existing bug, kept out of R-58 (backlog note).
```

Where this goes beyond the brief: the 29 February rule and its line on save, both the user's decision.

## Direction
**12-month check and a full-date key.** Size S.

- **One calculation for both uses.** One method takes the birthday, the last bonus's site day and today, and gives the next birthday that can be paid. The daily run pays only when that is the birthday now due; the line on save shows its date minus Award early. So the two can't disagree.
- **Last bonus:** the newest row of `LedgerRepository::earn_rows_by_source( $user_id, LedgerSource::BIRTHDAY )`, its UTC time turned into a site day with `Dates::site_day_start()`.
- **12 months later:** a calendar year on, with 29 February becoming 28 February. `Dates::add_months()` doesn't fit: it works in UTC and rolls 29 February over to 1 March.
- **Key:** the reference id becomes the birthday's full date as a number (`20280101`), through `BirthdayHandler::reference_id()`. The unique key still stops two runs from paying one birthday twice.
- **29 February:** `BirthdayWindow` looks for the next real 29 February, and no longer adds it to 28 February's due days.
- **Line on save:** `BirthdayFields::save()`, only when the birthday changed. Award early is the widest one among the live campaigns, as in the run.

Why: the check stops the double bonus, and the full-date key stops the check from costing a shopper a bonus that is due.

What would change my mind: something outside the plugin that reads the birthday row's reference id as a year. A search of `includes/` and `apps/admin/src/` found no reader of ours.

## Discarded
- **Only the 12-month check, key by year** (the brief's hint): fewer changes, but some shoppers past 12 months are still not paid, because that year's key is taken.
- **Lock the birthday after the first entry:** simplest, but the brief keeps edits free.

## Risks and edge cases
- **Right after the update:** a bonus paid early under the old key must not be paid again under the new one. The 12-month check covers it, since it reads the row's date and not its key; it needs a test.
- **29 February shoppers get less than today:** one bonus every four years. The campaign editor still says "Once a year" (`apps/admin/src/pro/campaigns/editor/CampaignEditorEarn.tsx:171`).
- **A long gap by design:** paid on 10 June and changed to 1 June, the next bonus is almost two years away, as the brief's rule says. The line on save gives the date.
- **The date on save is a forecast:** it moves if the merchant changes Award early or ends the campaign.
- Existing tests expect the old rules and must change: `tests/unit/Pro/BirthdayWindowTest.php` (29 February on 28 February) and `tests/integration/Earning/BirthdayAwardTest.php` (reference id 2026).
- Lite: no change, everything is in `includes/Pro/`.
- **Not in this item:** the daily job can skip a day when its run time drifts past midnight ([BL-91](../backlog/the-daily-birthday-job-can-skip-a-day-when-its-run.md)). A 29 February shopper it skips waits four more years.

**Tests the plan must include:** 31 December to 1 January; Award early at 7 days a year after a bonus paid on the day; Award early raised between two years; a first birthday; 29 February in leap and other years; the taken-key case above; a UTC+7 site where the bonus's UTC day and site day differ; the date in both lines on save, and no line for other changes.

## Open questions
None
