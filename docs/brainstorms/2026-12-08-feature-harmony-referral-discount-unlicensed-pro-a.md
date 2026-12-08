---
id: BS-13
title: Feature harmony: referral discount, unlicensed Pro and queued emails
status: decided
from: R-26
decision: A pause log, a Pro earning gate, one catch-up job on activation, and one store for kept-back emails
picture: confirmed 2026-12-08
mockup:
created: 2026-12-08
---
# BS-13 Feature harmony: referral discount, unlicensed Pro and queued emails

<!-- yay:links -->
[R-26](../roadmap/v1.1.1.md#r-26-feature-harmony-referral-discount-unlicensed-pro-and-queued-emails) · [R-26 brief](../briefs/R-26-feature-harmony-referral-discount-unlicensed-pro-a.md)
<!-- /yay:links -->

## Problem
R-26 settles three decisions the product owner made on 2026-12-04 (BL-14, BL-15, BL-41). The brief is `ready`. Its rules and Done when bind this work.

- **Referral discount removed by the friend (BL-14): already built.** `ReferralCartSync::on_removed()` stores the declined referral in the WooCommerce session (`includes/Pro/Referrals/ReferralCartSync.php:123-136`), and `is_declined()` keeps it off (`:222`). Removing every coupon through the Store API does the same (`:144`). `tests/php/integration/Pro/Referrals/ReferralCartSyncTest.php:83,93` covers both. The advocate's payout doesn't depend on the code being on the order: `ReferralQualifier::check()` looks only at the minimum, other coupons and self-referral (`includes/Pro/Referrals/ReferralQualifier.php:21-41`). What is left is proving that a new session brings the discount back.
- **Pro without an active key (BL-15): earning and emails run unlicensed.** `YayLoyaltyPro::storefront_allowed()` hides only the storefront (`includes/Pro/YayLoyaltyPro.php:204`). Earning, emails, the admin and REST are not gated (`docs/knowledge/architecture.md`, "What the storefront may show"). AdminShell already sends YayLoyalty's admin screens to its Licenses page while the key isn't active (`vendor-prefixed/src/Menu/PluginSubmenu.php:73-79`). `LicenseState::allows_features()` is false with no key or a revoked (`disabled`) one. An expired key still allows features (`vendor-prefixed/src/License/LicenseState.php:23-31`). The key and its info are plain options written by `License.php:29-55`, and AdminShell fires no action of its own when they change.
- **Deactivation drops queued emails (BL-41): a real loss.** `ActDeact::deactivate()` calls `ExpiryRunner::unschedule_group()` (`includes/Engine/ActDeact.php:119`, `includes/Engine/Expiry/ExpiryRunner.php:181-185`). That removes every pending action in group `yayloyalty`, including the Points adjusted and grant emails `Emails::queue()` puts there (`includes/Engine/Emails/Emails.php:111-114`). The referral payout email goes through the same queue (`ReferralPayout::pay()` → `Emails::relay_grant()`).

Checked against the code: a refused award already leaves a held referral on hold (`ReferralPayout::pay()` throws `ReferralPayoutAborted( ON_HOLD )` on a skipped outcome). An order's `Context` carries its creation date as `occurred_at` (`includes/Engine/Points/ContextFactory.php:24-35`). Pro can add an earning gate through `yayloyalty_earning_gates` (`includes/Engine/Earning/EarningService.php:98`).

## Picture
Rests on: brief R-26 (ready). As the brief says: the pause rule, catch-up on activation, an expired key keeps working, refunds still take back, the 7-day drop, and every Done when item.
Checked: 13 statements against the code, 4 differ.

- **Adds:** an admin notice while Pro has no active key: "YayLoyalty Pro is paused: activate your licence key. Customers earn no points and get no loyalty emails until then."
- **Adds:** tier reviews and expiry reminders wait during the pause and run on activation. The brief says tiers stay as they are, and a reminder would otherwise be claimed without being sent.
- **Data:** two new options. One lists each pause with its start and end dates. The other holds the loyalty emails kept back during a pause or a deactivation. YayLoyalty has no uninstall routine, so both stay after uninstall like every other YayLoyalty option and table (changed in P-17).
- **→ product owner (BL-52):** the brief wants the notice on "every YayLoyalty admin screen", but without a key those screens already redirect to the Licenses page. Leaning: a WordPress admin notice on the YayCommerce screens (Licenses included) and the Plugins screen. The licence screen itself stays unchanged.
- **⚠️** A friend's first order placed during the pause is rejected as "not qualifying", so its advocate is never paid for it (changed in P-17).
- **⚠️** An email triggered during the pause (an expiry email, or an adjustment made through REST) is dropped. Only emails queued before the pause are kept and sent on activation.
- **⚠️** The referral discount (BL-14) needs no new code, only a check that a new session brings it back.

## Direction
**A pause log, a Pro earning gate, one catch-up job on activation, and one store for kept-back emails.** Size L.

- **Pause log:** Pro keeps a short list of pauses, each with a start and an end (the end is empty while the pause runs). A watcher compares `LicenseState::allows_features( 'yayloyalty' )` with the open-or-closed state of the last pause. It runs on the option hooks for `yayloyalty_license_key` and `yayloyalty_license_info` (add, update, delete), plus a cheap check on each request. Because of that check, a key changed outside the screen is still caught. A site upgrading to 1.1.1 with no key opens its first pause at upgrade.
- **Earning gate (Pro):** appended through `yayloyalty_earning_gates`, so it covers every trigger and `award_flat()`.
  - While a pause is open, it refuses with a new reason (licence paused).
  - It always refuses an event whose `occurred_at` falls inside a past pause. That makes "what started during the pause never earns" hold for orders, sign-ups and referral payouts alike.
  - Reversals don't go through gates, so refunds still take back at once.
- **During the pause:** Pro's tier job and the expiry reminder phase skip their work, and expiry itself keeps running. Loyalty emails are switched off. The email actions `Emails::queue()` sends through Action Scheduler are parked instead of sent, so they go out later.
- **On activation (the pause closes),** one async job in group `yayloyalty`:
  1. Awards orders placed before the pause that reached an earning status during it and have no earn rows. It goes through the normal order award, so the idempotency keys hold, and skips refunded or cancelled ones.
  2. Queues the referral run, which pays the holds that came due.
  3. Queues the tier run.
  4. Sends the parked emails, dropping any more than 7 days past their send time.
- **Deactivation:** `ActDeact::deactivate()` moves the pending email actions of group `yayloyalty` into the parked-email store before it unschedules the group. Activation sends them under the same 7-day rule. This part is Lite code, so it covers both editions.

**Why this one:** the event's own date decides, so no order-creation hook is involved. That avoids the `woocommerce_new_order` priority trap P-16 hit, and it treats sign-ups (which have no order) the same way. The kept-back email store serves both the pause and deactivation. Held referrals already wait on a refused award.

**What would change my mind:**
- If the product owner wants orders placed during a pause to earn once the key is back, the date check goes and only "refuse while paused, catch up after" stays.
- If Action Scheduler keeps a failed action whose hook had no callback, and can retry it, the email store could shrink to re-queuing those failures.

## Discarded
- **B. Mark orders placed during a pause with order meta:** it depends on every way an order is created (the P-16 trap), and a sign-up has no order to mark.
- **C. Stop booting Pro, or switch the program setting off, while unlicensed:** Lite's earning keeps running, or the merchant's own setting is overwritten, and nothing catches up on activation.
- **D. Leave queued emails in Action Scheduler during deactivation:** with the plugin off, Action Scheduler fails an action that has no callback, so the email is lost anyway.
- **E. A dedicated email queue table:** a new table for a handful of rows that an option holds well.

## Risks and edge cases
- **Upgrade:** a Pro site already running without a key starts earning nothing at the upgrade. Orders placed before it still earn on activation, which is the brief's rule, but merchants will notice. The release notes must say so.
- **Licence check flapping:** a short revocation and reactivation opens and closes a pause. Orders placed inside that window never earn. The pause log must not open a pause on a transient read failure: only the stored options decide.
- **Catch-up volume:** a long pause can leave many orders. The job runs in batches with continuation, like `ExpiryRunner`.
- **Tests:** the integration bootstrap and the e2e seed store a placeholder key (`tests/php/integration/bootstrap.php`, `tests/e2e/bin/setup-env.sh`), so existing suites stay licensed. Pause tests must clear and restore the key themselves.
- **Editions:** Lite needs no key and must never see a pause. The gate, the pause log and the notice live in `includes/Pro/`. Only the deactivation park and the 7-day send are Lite code.
- **Multisite:** the licence options are per site, so each site has its own pause log.
- **PHP 7.4:** nothing here needs newer syntax.

## Open questions
- BL-52: where the unlicensed-Pro admin notice shows (default above).
