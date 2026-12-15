---
id: P-17
title: Unlicensed Pro pause and queued emails kept across deactivation
status: done
from: BS-13
roadmap: R-26
design:
picture: confirmed 2026-12-08
mockup:
type: feat
branch: feat/p-17-unlicensed-pro-pause-and-queued-emails-kept-a
pr: 282
editions: [pro, lite]
created: 2026-12-08
---
# P-17 Unlicensed Pro pause and queued emails kept across deactivation

<!-- yay:links -->
[PR #282](https://github.com/YayCommerce/YayLoyalty/pull/282) · [BS-13](../brainstorms/2026-12-08-feature-harmony-referral-discount-unlicensed-pro-a.md) · [R-26](../roadmap/v1.1.1.md#r-26-feature-harmony-referral-discount-unlicensed-pro-and-queued-emails) · [R-26 brief](../briefs/R-26-feature-harmony-referral-discount-unlicensed-pro-a.md)
<!-- /yay:links -->

## Goal
R-26 (brief ready, BS-13 decided) settles three cases. This plan builds the two that are missing. The third, the friend's removed referral discount (BL-14), is already built and only gets its last check.

- **Pro without an active licence key pauses.** That means never activated, deactivated, or revoked; an expired key is not a pause.
  - While paused, nothing new earns and no loyalty email is sent, and YayLoyalty's admin pages show a notice.
  - When the key is active again, work started before the pause is finished. Orders placed before it that completed during it earn. Referral payouts that came due are paid. Tier reviews run. Emails queued before the pause are sent.
  - What started during the pause never earns.
  - Refunds still take back at once. Expiry keeps running. Lite is never affected.
- **Queued loyalty emails survive deactivate and reactivate.** An email more than 7 days past its send time when it comes back is dropped.

Done means every Done when item of the R-26 brief holds:
- ✅ A friend who removes the referral coupon doesn't get it back in the same session, and gets it again in a new session when still eligible. — proof: `yayh test run integration --id=P-17` → OK (22 tests), ReferralCartSyncTest::test_the_friend_removing_it_keeps_it_off + test_a_new_session_brings_the_removed_discount_back
- While paused, an order placed and completed and a new sign-up earn nothing, no loyalty email is sent, and the admin shows the notice.
- ✅ An order placed before the pause and completed during it earns on activation. — proof: `yayh test run integration --id=P-17` → OK (22 tests), ResumeJobTest::test_an_order_placed_before_the_pause_and_completed_during_it_earns_once_on_activation
- A referral payout that came due during the pause is paid on activation.
- An expired key keeps earning and the storefront.
- ✅ A points-adjusted email queued before deactivation is sent after reactivation. — proof: `yayh test run integration --id=P-17` → OK (22 tests), EmailQueueTest (4 tests)

## Picture
From BS-13, with the two lines this plan changed (confirmed 2026-12-08).

Rests on: brief R-26 (ready). As the brief says: the pause rule, catch-up on activation, an expired key keeps working, refunds still take back, the 7-day drop, and every Done when item.
Checked: 13 statements against the code, 4 differ.

- **Adds:** an admin notice while Pro has no active key: "YayLoyalty Pro is paused: activate your licence key. Customers earn no points and get no loyalty emails until then."
- **Adds:** tier reviews and expiry reminders wait during the pause and run on activation.
- **Data:** two new options. One lists each pause with its start and end dates. The other holds loyalty emails kept back during a pause or a deactivation. YayLoyalty has no uninstall routine, so both stay after uninstall like every other YayLoyalty option and table.
- **→ product owner (BL-52):** where the notice shows. The work follows the default: a WordPress admin notice on the YayCommerce screens (Licenses included) and the Plugins screen. The licence screen itself stays unchanged.
- **⚠️** A friend's first order placed during the pause is rejected as "not qualifying", so its advocate is never paid for it.
- **⚠️** An email triggered during the pause (an expiry email, or an adjustment made through REST) is dropped. Only emails queued before the pause are kept.

## Tasks
- [x] T1 **Keep queued emails in a hold store (Lite, both editions).** Add `Engine/Emails/EmailQueue` (new):
  - `queue( $action, $entry_id )` enqueues one Action Scheduler action, `yayloyalty_send_queued_email`, in `ExpiryRunner::GROUP`. Its args are the email action and the ledger row id; a held email's send time is the action's scheduled date, or the time it was held during a pause.
  - The send callback fires the email action, unless the internal filter `yayloyalty_hold_emails` (default false) says hold. Then it appends the email to option `yayloyalty_held_emails` (not autoloaded) instead.
  - `hold_pending()` moves every pending send action of the group into the option, read through `as_get_scheduled_actions`. It also moves pending actions on the raw email hooks `Emails::POINTS_EARNED_ACTION` and `POINTS_ADJUSTED_ACTION`, which older builds queued.
  - `release()` re-queues each held email whose queue time is at most 7 days ago, drops the rest with a `Log::info`, and deletes the option. It does nothing while emails are held.
  - `Emails::queue()` delegates to it, and `Emails` registers the send action.
  - `ActDeact::deactivate()` calls `hold_pending()` before `ExpiryRunner::unschedule_group()`. `ActDeact::single_activate()` calls `release()`.
  - Files: `includes/Engine/Emails/EmailQueue.php` (new), `includes/Engine/Emails/Emails.php`, `includes/Engine/ActDeact.php`. [size: M] [risk: 3]
- [x] T2 **Pause log (Pro).** Add `Pro/Licence/PauseLog` (new), backed by option `yayloyalty_pro_pauses`: a list of `{from, to|null}` in UTC MySQL datetimes, at most the last 50.
  - `sync()` compares `LicenseState::allows_features( 'yayloyalty' )` with whether the last pause is open. When they disagree, it opens a pause at `Dates::now()` or closes the open one. Closing fires the internal action `yayloyalty_pro_resumed( $from, $to )`.
  - `sync()` runs on `add_option_`, `update_option_` and `delete_option_` for `yayloyalty_license_key` and `yayloyalty_license_info`, and on `init`. Both options are autoloaded, so the `init` check costs no query.
  - It also gives `is_paused()` and `covers( string $utc ): bool`, which is true when a closed or open pause includes that time.
  - Registered from `YayLoyaltyPro::boot()`.
  - Files: `includes/Pro/Licence/PauseLog.php` (new), `includes/Pro/YayLoyaltyPro.php`. [size: M] [risk: 3]
- [x] T3 **Gate earning, emails, tiers and referrals on the pause (Pro)** in `includes/Pro/Licence/PauseGate.php` (new). [after: T2]
  - **Earning:** `Pro/Licence/PauseGate` (new) implements `Engine\Earning\Gate` and is appended through `yayloyalty_earning_gates`. It returns `licence_paused` while `PauseLog::is_paused()`. Otherwise it returns `started_while_paused` when the event's start is covered by a pause. The start is the creation date of the context's order when it carries one (`Context::get_order_id()`, so a referral payout follows the friend's first order); without an order it is `get_occurred_at()`.
  - **Emails:** while paused, Pro answers `yayloyalty_hold_emails` with true, and `woocommerce_email_enabled_{id}` with false for the six loyalty email ids. `ExpiryReminders` already skips claiming while the expiring-soon email is disabled, so reminders wait.
  - **Tiers:** `TierRunner::run()` returns early while paused.
  - **Referrals:** `ReferralLifecycle::decide()` rejects a friend's first order created inside a pause as `ReferralRejectReason::NOT_QUALIFYING`.
  - **Order screen:** the Loyalty points box names both reasons in words. `OrderMissingPoints::reason_label()` gains the internal filter `yayloyalty_reason_label`, which `PauseGate` answers for its two codes (found testing in the browser: the box showed the raw codes).
  - Files: `includes/Pro/Licence/PauseGate.php` (new), `includes/Pro/YayLoyaltyPro.php`, `includes/Pro/Services/TierRunner.php`, `includes/Pro/Referrals/ReferralLifecycle.php`. [size: M] [risk: 3]
- [x] T4 **Catch up on activation** through `includes/Pro/Licence/ResumeJob.php` (new). [after: T3]
  - **Lite seam:** Lite's `OrderListener` listens to the internal action `yayloyalty_award_order( \WC_Order )`, held in a constant on the class, and routes the order as `OrderStatus::AWARD` when it is completed. That runs the same awards, notes, `yayloyalty_order_awarded` and idempotency keys as a live completion.
  - **The job:** `Pro/Licence/ResumeJob` (new) answers `yayloyalty_pro_resumed` by enqueueing `yayloyalty_pro_resume_run` `[ from, page ]` in `ExpiryRunner::GROUP`. Each run takes one page of `ExpiryRunner::BATCH_SIZE` orders from `wc_get_orders`: status completed, created before `from`, completed at or after `from`, ordered by id. It pages rather than keeping an id cursor, because `wc_get_orders` has no id-above filter on posts storage, and an award doesn't change the completion date. Option `yayloyalty_pro_resume_pending` keeps each pause's next page, keyed by the pause's start, until its last page, and `init` queues it again when deactivation unscheduled it. For each it fires `yayloyalty_award_order` when `EarningService::is_missing_points()` is true, then continues while batches are full.
  - **The last batch** queues `TierRunner::queue_now()`, `ExpiryRunner::queue_now()` (expiry reminders were held back) and the referral run's release phase, which pays holds that came due, then calls `EmailQueue::release()`. Refunded or cancelled orders aren't completed, so they are never picked. `DailyEarningLimit` counts an order that completed during a pause and was awarded on a later day on its completion day (rows it already wrote included), so each pause day keeps its own cap and today's room is untouched.
  - Files: `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Pro/Licence/ResumeJob.php` (new), `includes/Pro/YayLoyaltyPro.php`. [size: M] [risk: 3]
- [x] T5 **Admin notice while paused (Pro).** `Pro/Licence/PauseNotice` (new) prints an `admin_notices` warning while `PauseLog::is_paused()`, for users who can manage YayLoyalty (`Access\Capabilities`). It shows on the YayCommerce screens (screen id containing `yaycommerce`, the Licenses page included) and on `plugins.php`, with the picture's copy, translatable and escaped, and a link to the Licenses page. It can't be dismissed. Files: `includes/Pro/Licence/PauseNotice.php` (new), `includes/Pro/YayLoyaltyPro.php`. [size: S] [after: T2]
- [x] T6 **Prove the removed referral discount returns in a new session (BL-14).** Add a test to `tests/php/integration/Pro/Referrals/ReferralCartSyncTest.php`. No product code. [size: S] [risk: 1]
- [x] T7 **Knowledge** in `docs/knowledge/architecture.md` and the docs below.
  - `docs/knowledge/architecture.md`: the storefront paragraph now says earning and emails are gated while paused. Add the pause, the resume job, the held emails and the two options.
  - `docs/knowledge/integrations.md`: the Action Scheduler row gets the queued-email action, which survives deactivation.
  - `docs/knowledge/testing.md`: pause tests clear and restore the placeholder key.
  - `docs/knowledge/helpers.md`: `EmailQueue::queue` and `PauseLog::is_paused`.
  - [size: S] [risk: 1]

## Verify
- ✅ A friend who removes the referral coupon doesn't get it back in the same session, and gets it again in a fresh session while still eligible (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), ReferralCartSyncTest::test_the_friend_removing_it_keeps_it_off + test_a_new_session_brings_the_removed_discount_back
- ✅ With the key option deleted (paused): a completed order placed during the pause and a new sign-up write no ledger row, the order note says `licence_paused`, and no loyalty email is sent (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), PauseGateTest::test_while_paused_an_order_and_a_signup_earn_nothing_and_emails_are_held
- ✅ The order screen's Loyalty points box names `licence_paused` and `started_while_paused` in words, and Lite's labels are unchanged (integration) — proof: `yayh test run integration --id=P-17` → OK (30 tests), PauseGateTest::test_the_order_screen_names_the_pause_reasons_in_words; in the browser, orders #376 and #377 showed both sentences
- ✅ After the pause closes, an order placed during it and completed afterwards still earns nothing (`started_while_paused`) (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), PauseGateTest::test_an_order_placed_inside_a_closed_pause_never_earns
- ✅ An order placed before the pause and completed during it has no points until the key is restored, then earns its purchase points once from the resume job; a second resume run writes nothing (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), ResumeJobTest::test_an_order_placed_before_the_pause_and_completed_during_it_earns_once_on_activation
- ✅ An order placed before the pause and refunded during it earns nothing on activation (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), ResumeJobTest::test_an_order_refunded_during_the_pause_earns_nothing_on_activation
- ✅ A held referral whose hold ended during the pause stays on hold while paused and is rewarded by the referral run queued on activation; a friend's first order placed during the pause rejects the referral as `not_qualifying` (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), ResumeJobTest::test_a_hold_that_came_due_during_the_pause_is_paid_on_activation + ReferralPauseTest (both)
- ✅ A key whose info says `{"license":"valid","expires":"2020-01-01"}` (expired) opens no pause: orders earn and `ProgramGate::storefront_allowed()` stays true (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), PauseLogTest::test_an_expired_key_opens_no_pause + PauseGateTest::test_an_expired_key_keeps_earning
- ✅ While paused the tier run changes no customer's tier, and a refund still writes its clawback row at once (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), PauseGateTest::test_while_paused_the_tier_run_waits + test_a_refund_during_the_pause_takes_back_at_once
- ✅ A points-adjusted email queued before `ActDeact::deactivate()` is held, and `single_activate()` re-queues and sends it; one queued 8 days earlier is dropped (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), EmailQueueTest (4 tests)
- ✅ An email queued before a pause is held when its action runs during the pause and is sent by the resume job (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), ResumeJobTest::test_an_email_queued_before_the_pause_is_held_and_sent_on_activation
- ✅ While paused, the notice prints on a YayCommerce screen and on Plugins for an admin, and not on other screens or once the key is restored (integration) — proof: `yayh test run integration --id=P-17` → OK (22 tests), PauseNoticeTest (3 tests)
- ✅ An order completed before the pause and edited during it earns nothing on activation (integration) — proof: `yayh test run integration --id=P-17` → OK (25 tests), ResumeJobTest::test_an_order_completed_before_the_pause_and_edited_during_it_is_not_awarded
- ✅ A catch-up cancelled by deactivation is queued again and finishes (integration) — proof: `yayh test run integration --id=P-17` → OK (25 tests), ResumeJobTest::test_a_catch_up_cancelled_by_deactivation_is_queued_again
- ✅ Activation queues an expiry run, so a reminder held back during the pause goes out (integration) — proof: `yayh test run integration --id=P-17` → OK (27 tests), ResumeJobTest::test_activation_queues_an_expiry_run_for_the_reminders_held_back; on the wp-env site the Points expiring soon email went out after resume
- ✅ With a daily limit, each caught-up order counts on its completion day and today's room is untouched (integration) — proof: `yayh test run integration --id=P-17` → OK (29 tests), ResumeJobTest::test_the_daily_limit_counts_each_caught_up_order_on_its_completion_day; on the wp-env site, cap 150, orders completed 3, 2, 1 and 1 days ago earned 100, 100, 100, 50 and points left today stayed 150
- ✅ An order completed outside any pause and awarded on a later day (a claimed guest order) still counts against today's limit (integration) — proof: `yayh test run integration --id=P-17` → OK (29 tests), ResumeJobTest::test_an_order_completed_outside_a_pause_and_awarded_later_counts_today; on the wp-env site two claimed guest orders from 20 and 19 days ago earned 100 and 50 under a cap of 150
- ✅ Catch-ups of two pauses cancelled by one deactivation are both queued again and finish (integration) — proof: `yayh test run integration --id=P-17` → OK (26 tests), ResumeJobTest::test_catch_ups_of_two_pauses_cancelled_by_deactivation_are_both_queued_again; on the wp-env site both orders earned 100 after deactivate/activate
- ✅ An email triggered during the pause is dropped, neither queued nor held (integration) — proof: `yayh test run integration --id=P-17` → OK (25 tests), PauseGateTest::test_an_email_triggered_during_the_pause_is_dropped
- ✅ `yayh test run unit` → exit 0
- ✅ `yayh test run integration` → exit 0
- ⏭️ Lite build: `./scripts/run.sh release lite 1.1.1 --no-prompt` validates, with no `Pro\Licence` name outside `includes/Pro/` — not run: the release build was blocked by the session's permission check; `grep` for `Pro\Licence|PauseLog|PauseGate|ResumeJob|PauseNotice` outside `includes/Pro/` → no match

## Risks
- **Upgrade:** a Pro site already running with no key starts pausing at the upgrade, and its customers stop earning. Orders placed before still earn on activation. The release notes must say so.
- **Test sites:** the integration bootstrap and the e2e seed store a placeholder key, so existing suites stay unpaused. Pause tests delete and restore it themselves.
- **Older queued actions:** email actions queued by an older build on the raw email hooks still send normally. Only deactivation moves them, through `hold_pending()`.
- **Catch-up scope:** an order that completed during the pause and was then partly refunded earns on its current totals, as a late live completion would.
- **Rollback:** revert the PR. The two options are left behind and ignored, and nothing already in the ledger changes.
- Open: BL-52 the notice's screens. The plan follows its default.
