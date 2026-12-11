---
id: B-5
title: Adjust points with notify shows failed although the points were written
status: fixed
severity: high
editions: [lite, pro]
found_in: 1.1.0
fixed_in: 1.1.1
branch: fix/b-5-adjust-points-with-notify-shows-failed-althoug
pr: 248
created: 2026-12-01
---
# B-5 Adjust points with notify shows failed although the points were written

<!-- yay:links -->
[PR #248](https://github.com/YayCommerce/YayLoyalty/pull/248)
<!-- /yay:links -->

## Symptoms
QA (Daisy) on the QA site:
- Customers → select 3 → bulk **Adjust points** with **Notify the customer by email** ticked: toast "0 succeeded, 3 failed. Only the failed customers are still selected."
- Customer detail → **Adjust points** with notify ticked: toast with WordPress's "There has been a critical error on this website." HTML.
- Without notify, both work. QA says an older build did not do this.

Yet the ledger has the rows: customers 102, 112, 113 got +1000 at 2026-12-01 01:33:59 and 102, 112, 113, 2 got −500 at 01:45:12 (UTC). WooCommerce `fatal-errors` log: "Allowed memory size of 134217728 bytes exhausted" at `yaysmtp/vendor_google_microsoft/autoload.php:384`, three times at 01:42:40 and three times at 01:45:37, one per customer in the bulk run. The `transactional-emails` log has no entry for the day: no email was sent.

Because the UI says "failed", a merchant retries, and every retry writes another ADJUST row (no idempotency key on manual adjustments, `includes/Services/LedgerService.php:84-111`).

## Environment
QA site daisy-yaymail.ninjateam.org: YayLoyalty Pro 1.1.0, WordPress 7.1.5, WooCommerce 11.3.1, PHP 8.3, YaySMTP 2.7.9 with the Gmail mailer, Elementor 4.4.2, WP Data Access 5.5.94; YayMail not active. REST requests run at 128 MB (WP memory limit shows 256 MB, which applies to wp-admin only). The same site logs other 128 MB fatals in REST requests every few seconds, so it runs close to the limit generally. YaySMTP's own test mail (admin-ajax, 256 MB) does not fatal. Not reproducible on brandy.test (no Gmail mailer): the email sends and costs ~3 MB.

## Repro steps
1. On the QA site, Customers → pick a customer → Adjust points, +500, any reason, tick **Notify the customer by email**.
2. Submit: error toast; the customer's ledger shows the +500 row.
3. Submit again: a second +500 row.

## Root cause
The adjust endpoint commits the ledger row, then sends the email inside the same REST request: `CustomerRestController::adjust_points()` calls `Emails::relay_adjustment()` after `LedgerService::adjust()` returned (`includes/Controllers/CustomerRestController.php:138-150`), which fires `Emails::POINTS_ADJUSTED_ACTION` (`includes/Engine/Emails/Emails.php:95-103`). WooCommerce's deferred emails feature is off by default (`woocommerce/src/Internal/Features/FeaturesController.php:491-500`), so `WC_Emails::send_transactional_email` sends at once (`woocommerce/includes/class-wc-emails.php:138-147`). On the QA site the mail transport exhausts the 128 MB limit, and a memory fatal is not catchable by `BaseRestController::exec_write()`'s `catch ( \Throwable )` (`includes/Controllers/BaseRestController.php:91`), so the response is PHP's fatal output. The SPA's bulk path counts each such request as failed (`apps/admin/src/lib/queries/customer.queries.ts:142-144`).

Same mechanism as B-4 (referral approve), fixed there in `7dac5955` by queueing the email through Action Scheduler (`includes/Pro/Referrals/ReferralPayout.php:98-106`). The adjusted email has sent in the request since it shipped (`8ad4505a`, #101), so "the old build didn't do it" is the site's mailer/memory setup changing, not a YayLoyalty regression.

Confidence: **high**: the fatal lines match the bulk run's commit second-for-second plus the send time, no email was logged as sent, and B-4 reproduced the same chain on the same site.

### Every place YayLoyalty sends an email
| Email | Fired from | Runs in | Committed write before the send? | Response the UI depends on? | Status |
|---|---|---|---|---|---|
| Points adjusted | `CustomerRestController::adjust_points()` `:148-150` | admin REST (single + bulk adjust) | yes, the ADJUST row | yes | ❌ **this bug** |
| Points earned (missed-order grant) | `OrderPointsRestController` `:81-83` → `Emails::relay_grant()` | admin REST (order screen "Grant points") | yes, the EARN row | yes | ❌ same bug (BL-40) |
| Points earned (referral payout) | `ReferralPayout::pay()` `:98-106` | admin REST approve, daily job | yes | yes (approve) | ✅ queued since B-4 |
| Points earned (orders) | `EarningService` after-commit `AWARDED_ACTION` `:209-220` → `Emails::relay_award()` from `OrderListener` (`woocommerce_order_status_changed`) | checkout / payment webhook / admin order save | yes | yes (checkout, order save) | ⚠️ same exposure, but WooCommerce's own order emails send in the same request and would die first or alongside |
| Points earned (signup) | same, `SignupListener` (`user_register`) | registration / My Account / checkout account creation | yes | yes | ⚠️ as above; WooCommerce's "New account" email shares the request |
| Points earned (review) | same, `ReviewListener` (`comment_post`, `transition_comment_status`) | storefront review submit, admin approve (admin-ajax) | yes | yes | ⚠️ exposed |
| Points earned (social follow, Pro) | same, `SocialClaim::maybe_claim()` on `template_redirect` | storefront claim link | yes | yes (redirect) | ⚠️ exposed |
| Birthday points (Pro) | same, `BirthdayRunner` | Action Scheduler | yes | no | ✅ background |
| Reward claimed (Pro) | `RedemptionService` after-commit `yayloyalty_points_redeemed` `:644-655` → `ProEmails::relay_redemption()` | checkout | yes, the REDEEM rows | yes | ⚠️ as orders: WooCommerce order emails share the request |
| Points expired | `ExpiryRunner` `:169` | Action Scheduler (daily, or queued from settings save via `queue_now()`) | yes | no | ✅ background |
| Points expiring soon | `ExpiryReminders` `:58` | Action Scheduler | yes (claim) | no | ✅ background |

The two ❌ rows are admin actions whose only reason to touch the mailer is the email itself, and whose failure misleads the merchant into a duplicate write. The ⚠️ rows run where WooCommerce itself already sends mail synchronously; a broken transport breaks those requests with or without YayLoyalty.

## Fix options
1. **(Recommended)** Queue the email in the two admin endpoints the way B-4 did: in `adjust_points()` and the order-grant endpoint, replace the direct relay with `as_enqueue_async_action( <action>, [ $entry->get_id() ], ExpiryRunner::GROUP )`, falling back to the current relay without Action Scheduler. Extract one helper on `Engine\Emails\Emails` (e.g. `queue( string $action, int $entry_id )`) and use it from `ReferralPayout` too, so the three call sites share it. Lite + Pro (adjust and grant are Lite). Settles BL-40.
2. Route every loyalty email action through the queue (in `Emails::relay_award()` / `ProEmails::relay_redemption()` too). Covers the ⚠️ rows, but delays every earned/claimed email until the next queue run and changes timing customers see; checkout already depends on WooCommerce's synchronous mailer, so the gain is small.
3. Site-only: raise the REST memory limit / fix YaySMTP's Gmail mailer. Fixes this QA site, not the next failing transport.

## Regression test proposal
[integration] `CustomerRestControllerTest::test_adjust_with_notify_queues_the_points_adjusted_email_instead_of_sending_it` (`tests/php/integration/Controllers/CustomerRestControllerTest.php`, `@group B-5`): POST an adjustment with `notify=true`; `Emails::POINTS_ADJUSTED_ACTION` did not fire during the request, one pending async action with that hook and the new ledger row id exists, and the response is the entry. Same shape for the grant endpoint (`OrderPointsRestControllerTest::test_grant_with_notify_queues_the_points_earned_email`). Integration: needs the REST route, the transaction and Action Scheduler, as in B-4's test.

## Fix
`Emails::relay_adjustment()` and `Emails::relay_grant()` no longer fire the email action in the request. Both go through a new private `Emails::queue()`, which enqueues an Action Scheduler async action on the same hook with the ledger row id (group `ExpiryRunner::GROUP`), and fires the action at once only without Action Scheduler. When the action runs, WooCommerce relays the hook to the same email as before. So the adjust endpoint (single and bulk) and the missed-order grant endpoint answer with their JSON whatever the mailer does. `ReferralPayout` (B-4) now calls `Emails::relay_grant()` instead of its own inline queue branch, so the three admin call sites share one path. Settles BL-40.

Not covered: the ⚠️ rows in the audit table (checkout, signup, review, social claim, reward claimed) still send in the request, alongside WooCommerce's own order and account emails (fix option 2, not taken). On the QA site the YaySMTP memory fatal still happens, now inside the queue run, so that email fails there; the queued email waits for the next Action Scheduler run (WP-Cron, about a minute, or a wp-admin page load). Queued emails in group `yayloyalty` are dropped on deactivation, as referral emails already were (BL-41).

Verified:
- ✅ `[integration] CustomerRestControllerTest::test_adjust_with_notify_queues_the_points_adjusted_email_instead_of_sending_it` and `::test_a_grant_queues_the_points_earned_email_instead_of_sending_it` (`@group B-5`): both fail without the fix (the action fired in the request) and pass with it.
- ✅ End to end on the worktree's wp-env site: adjust +500 with notify → 200, no mail sent in the request, 1 action queued; running it sends "Your points balance was updated".
- ✅ `yayh check`: build, unit, integration and js tests pass; debug markers and unused symbols clean. ⚠️ lint fails on the known `dev` baseline; phpcs on `Emails.php` and `ReferralPayout.php` is clean, the new test only has the repo-wide `YayTests` namespace prefix error every test has.
- ✅ Review: bug reviewer clean; code reviewer's one finding (a now-stale comment in `ReferralPayout`) fixed.
