---
id: B-4
title: Referral approve shows an error although the advocate was paid
status: fixed
severity: medium
editions: [pro]
found_in: 1.1.0
fixed_in: 1.1.1
branch: fix/b-4-referral-approve-shows-an-error-although-the-a
pr: 240
created: 2026-11-30
---
# B-4 Referral approve shows an error although the advocate was paid

<!-- yay:links -->
[PR #240](https://github.com/YayCommerce/YayLoyalty/pull/240)
<!-- /yay:links -->

## Symptoms
Referral → Approvals → Approve shows the toast "Could not update the referral.", yet the row leaves the list and the referral is `rewarded`: the advocate got the points. `POST /yayloyalty/v1/referrals/{id}/approve` returns HTTP 500 with a body that is not JSON, so the SPA falls back to its generic message (`apps/admin/src/lib/api/api.ts:146-158`).

## Environment
QA site daisy-yaymail.ninjateam.org: YayLoyalty Pro 1.1.0, WooCommerce 11.3.1, YaySMTP 2.7.9 (active), Elementor 4.4.2, WP Data Access 5.5.94, PHP memory limit 128 MB. Not reproducible on a site without YaySMTP (brandy.test: 200, "Paid 100 points").

## Repro steps
1. On the QA site, have a held referral (Approvals tab shows it).
2. Click Approve.
3. Toast "Could not update the referral."; the request returns 500; the Referrals tab shows it Rewarded.

## Root cause
The payout commits, then sends the Points earned email inside the same REST request: `ReferralPayout::pay()` registers `Emails::relay_grant()` as an after-commit callback (`includes/Pro/Referrals/ReferralPayout.php:98-101`), which fires `Emails::POINTS_EARNED_ACTION` (`includes/Engine/Emails/Emails.php:86-89`), and WooCommerce sends the email at once. On the QA site YaySMTP exhausts the 128 MB memory limit while handling that email (WooCommerce `fatal-errors` log: "Allowed memory size of 134217728 bytes exhausted" at `yaysmtp/includes/Helper/Utils.php:2097`, at 08:28:24, 08:42:55 and 08:59:30, the same seconds referrals #5, #7 and #8 turned rewarded). A memory fatal can't be caught by `BaseRestController::exec_write()`'s `catch ( \Throwable )` (`includes/Controllers/BaseRestController.php:91`), so the response is PHP's fatal output instead of the REST JSON.

So any mailer failure on the email path turns a committed approve into a failed-looking request. Present since referrals shipped (1.1.0). Confidence: **high**: reproduced on the QA site (referral #8: 500, then rewarded), with the fatal log line at the same second.

## Fix options
1. **(Recommended)** Queue the Points earned email as an Action Scheduler async action (`as_enqueue_async_action( Emails::POINTS_EARNED_ACTION, [ $entry_id ] )`) instead of firing it in the request, falling back to `Emails::relay_grant()` without Action Scheduler. The action runs the same hook later, so WooCommerce relays it to the same email; the approve response no longer depends on the mailer. Also covers the daily job and 0-day holds, which call the same `pay()`.
2. Turn on WooCommerce's deferred transactional emails for the approve request. The email then sends at shutdown after the JSON is out, but a fatal there still appends output to the response and still runs in the admin's request.
3. Only report YaySMTP's memory use upstream / raise the memory limit. Fixes this site, not the next mailer failure.

## Regression test proposal
[integration] `ReferralsRestControllerTest::test_approve_queues_the_points_earned_email_instead_of_sending_it` (`tests/php/integration/Pro/Controllers/ReferralsRestControllerTest.php`): approve a held referral through REST; `Emails::POINTS_EARNED_ACTION` did not fire during the request, and one pending async action with that hook and the payout's ledger row id exists. Integration: it needs the REST route, the transaction and Action Scheduler.

## Fix
`ReferralPayout::pay()` no longer sends the Points earned email inside the request. After the payout commits it queues an Action Scheduler async action on the same hook, `Emails::POINTS_EARNED_ACTION`, with the ledger row id (group `ExpiryRunner::GROUP`); without Action Scheduler it still calls `Emails::relay_grant()`. When the action runs, WooCommerce relays the hook to the Points earned email as before, so the approve response no longer depends on the mailer. The daily job and 0-day holds go through the same `pay()`, so they get the same protection. The order-grant endpoint (`OrderPointsRestController`) still sends at once; it is out of this fix's scope (deferred note).

Not covered: on the QA site YaySMTP's memory fatal still happens, now inside the Action Scheduler run, so that email is marked failed and not retried. The approve now reports correctly; the mailer problem is YaySMTP's. The email waits for the next queue run (WP-Cron or a wp-admin page load).

Verified:
- ✅ `[integration] ReferralsRestControllerTest::test_approve_queues_the_points_earned_email_instead_of_sending_it` (`@group B-4`): fails without the fix (the email action fired during the request, 5 vs 4) and passes with it.
- ✅ End to end on the worktree's wp-env site: approve → 200 with no mail sent in the request, 1 action queued; running it sends "You earned 100 points" to the advocate.
- ✅ `yayh test run unit` → OK (158 tests); `yayh test run integration` → OK (132 tests).
- ✅ phpcs on `ReferralPayout.php` clean; ⚠️ the test file had 123 tab-indent errors on `dev` already, the new test follows its tab style.
- ✅ `yayh code unused dev` and `yayh debug markers`: nothing.
