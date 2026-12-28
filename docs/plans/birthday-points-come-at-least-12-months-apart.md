---
id: P-45
title: Birthday points come at least 12 months apart
status: done
from: BS-34
roadmap: R-58
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-45-birthday-points-come-at-least-12-months-apart
pr: 358
editions: [pro]
created: 2026-12-28
---
# P-45 Birthday points come at least 12 months apart

<!-- yay:links -->
[BS-34](../brainstorms/2026-12-28-birthday-points-come-at-least-12-months-apart.md) · [R-58](../roadmap/v1.1.2.md#r-58-editing-a-birthday-across-the-new-year-pays-birthday-points-twice-in-a-few-days) · [R-58 brief](../briefs/R-58-editing-a-birthday-across-the-new-year-pays-birthd.md)
<!-- /yay:links -->

## Goal
A shopper who changes their birthday after a Birthday bonus gets no second one until 12 months have passed ([R-58 brief](../briefs/R-58-editing-a-birthday-across-the-new-year-pays-birthd.md)). Done means:
- Paid on 31 December, a change to 1 January pays nothing on 1 January and pays the year after.
- With Award early at 7 days, a shopper paid on last year's birthday is paid 7 days early this year.
- A shopper who adds a birthday for the first time is paid at the first one.
- A 29 February birthday is paid only for a real 29 February.
- Saving a changed birthday says when the next bonus arrives, when the 12 months push it later or the date is 29 February. Other changes say nothing.

## Decisions
- **29 February is paid in leap years only, never on 28 February** (user, BS-34). Award early counts back from the real 29 February.
- **The 12 months are counted in the site's calendar days** (user, BS-34). The ledger's UTC time goes through `Dates::site_day_start()`.
- **The payout key holds the birthday's full date (`20280101`), not its year** (user, BS-34). With the year, a shopper past 12 months can find that year's key already taken and get nothing.
- **12 months after 29 February is 28 February** (user, BS-34). `Dates::add_months()` doesn't fit: it works in UTC and gives 1 March.
- **One method gives the next birthday that can be paid, for the run and for the line on save** (user, BS-34), so the two can't disagree.
- **The line shows on Account details only, not on registration** (developer): the picture shows it there.
- **The date in the line is never before today** (developer): when Award early has already begun, the next run pays.
- **The last bonus never counts as later than the birthday it paid** (developer, from the review): a run that crosses midnight would otherwise cost the shopper the next year's bonus.
- **The line on save shows only to a shopper a live campaign would pay** (developer, from the review), and its date uses only those campaigns' Award early.

**Keeps working:** a bonus paid before the update under the year key isn't paid again; each campaign's own Award early window; erased customers; saving the same birthday again; clearing the birthday.

**Not in this plan:** the daily job that can skip a day (BL-91); the "Once a year" text in the campaign editor; limits on editing a birthday.

## Picture
from BS-34, confirmed by the user on 2026-12-28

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

## Tasks
- [x] T1 Pay a 29 February birthday only on a real 29 February. `BirthdayWindow::next()` looks for the next year that has the day, and `due_days()` no longer adds 29 February to 28 February. The unit test moves to the current suite with its two 29 February cases turned round — `includes/Pro/Birthday/BirthdayWindow.php`, `tests/php/unit/Pro/Birthday/BirthdayWindowTest.php` (new), `tests/unit/Pro/BirthdayWindowTest.php` (removed) [size: S]
- [x] T2 Keep 12 months between two bonuses. `BirthdayWindow::next()` also takes the site day of the last bonus, or null, skips every birthday less than 12 months after it, and returns the birthday's date in place of its year. `BirthdayRunner::award()` reads the last bonus from `LedgerRepository::earn_rows_by_source()` in place of its key lookup, and pays only when the birthday it gets is inside the widest window. `BirthdayHandler::reference_id()` gives the full date as a number, and its docblock says the new rule — `includes/Pro/Birthday/BirthdayWindow.php`, `includes/Pro/Birthday/BirthdayRunner.php`, `includes/Pro/Birthday/BirthdayHandler.php`, `tests/php/unit/Pro/Birthday/BirthdayWindowTest.php`, `tests/php/integration/Pro/Birthday/BirthdayGapTest.php` (new), `tests/integration/Earning/BirthdayAwardTest.php` [size: M]
- [x] T3 Say when the next bonus arrives. On `woocommerce_save_account_details`, when the saved birthday differs from the stored one, `BirthdayFields` adds one `notice` (never an `error`, which would stop WooCommerce's save message): the 12-month line when the last bonus pushes the next one later, else the 29 February line. The date is the birthday from T2's method minus the widest Award early of the live campaigns, no earlier than today, in the site's date format. The widest Award early, now worked out inside `BirthdayRunner::run()`, becomes one method on `BirthdayHandler` that both call — `includes/Pro/Birthday/BirthdayFields.php`, `includes/Pro/Birthday/BirthdayHandler.php`, `includes/Pro/Birthday/BirthdayRunner.php`, `tests/php/integration/Pro/Birthday/BirthdayNoticeTest.php` (new) [size: S]
- [x] T4 Bring the docs in line: the birthday rule (12 months, full-date key, 29 February) beside the Pro triggers, and the coverage rows — `docs/knowledge/architecture.md`, `docs/knowledge/testing.md` [size: S]

## Verify
Integration tests set the bonus row's date themselves: the runner's test day doesn't change the time the ledger stores.
- ✅ The next birthday after a bonus: 31 December then 1 January skips to the year after; the same birthday a year later is not skipped, with or without Award early; no bonus yet skips nothing (unit) — proof: `yayh test run unit --id=P-45` → OK (17 tests, 34 assertions)
- ✅ 29 February: from March 2027 the next is 29 February 2028, 28 February is not a due day for it, and with 7 days early it is due from 22 February 2028; paid in June 2027 and changed to it, the next is 2032 (unit) — proof: `yayh test run unit --id=P-45` → OK (17 tests, 34 assertions)
- ✅ Paid on 29 February 2028 and changed to 28 February: 28 February 2029 is paid (unit) — proof: `yayh test run unit --id=P-45` → OK (17 tests, 34 assertions)
- ✅ Paid on 31 December and changed to 1 January: the run on 1 January writes no ledger row, and the run a year later writes one (integration) — proof: `yayh test run integration --id=P-45` → OK (11 tests, 45 assertions)
- ✅ Paid on the day last year with Award early at 0, then raised to 7: this year's run pays 7 days early, once (integration) — proof: `yayh test run integration --id=P-45` → OK (11 tests, 45 assertions)
- ✅ Paid early on 26 December 2025 for 2 January 2026 under the old key `2026`: nothing more on 27 December 2025; changed to 30 December, the run on 30 December 2026 pays (integration) — proof: `yayh test run integration --id=P-45` → OK (11 tests, 45 assertions)
- ✅ On a UTC+7 site, a bonus stored at 18:00 UTC on 14 June counts as 15 June: the run on the next 15 June pays, and a birthday moved to 14 June isn't paid that year (integration) — proof: `yayh test run integration --id=P-45` → OK (11 tests, 45 assertions)
- ✅ Saving a changed birthday shows the 12-month line with the date the run then pays on; 29 February shows its own line; a first birthday, an unchanged one, a cleared one and a change the 12 months don't affect show none (integration) — proof: `yayh test run integration --id=P-45` → OK (11 tests, 45 assertions)
- ✅ `yayh test run unit` → exit 0
- ✅ `yayh test run integration` → exit 0
- ✅ `vendor/bin/phpcs includes/Pro/Birthday` → exit 0
- ✅ My Account › Account details: after a bonus, change the birthday to a date that comes sooner and save. One line shows with the next date, next to "Account details changed successfully.", and reads well at 375px wide (manual) — proof: headless browser at 375px on the wp-env site → "Birthday points come once every 12 months. Your next ones arrive on January 3, 2028." under the save message

## Risks
- **A shopper loses a bonus they are due.** The likeliest mistake is one day off at exactly 12 months: the same birthday every year must always pass. The unit and UTC+7 cases guard it.
- **A second bonus right after the update.** Old rows carry the year key, so the new key doesn't collide with them. Only the 12-month check stops it, and a test proves it.
- **29 February shoppers get one bonus every four years** where they had one a year. Decided by the user; they are told when they save the date, but those who already saved it are not.
- **"You'll receive X on your next birthday"** in Ways to earn can be wrong for a shopper inside the 12 months, as it is today for one who moves their birthday later in the same year.
- **The date shown is a forecast:** it moves when the merchant changes Award early or ends the campaign.
- Data changes: no option, table, column or setting. New birthday rows hold the full date in `reference_id` (bigint, so it fits) and in the key; old rows stay. Nothing to migrate or uninstall. Rolling back brings the year key back, so a bonus paid early just before the rollback could be paid once more.
