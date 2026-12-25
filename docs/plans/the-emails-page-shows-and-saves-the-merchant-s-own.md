---
id: P-33
title: The Emails page shows and saves the merchant's own switch
status: done
from: BS-23
roadmap: R-39
design:
picture: skipped brief R-39 covers it
mockup:
type: fix
branch: fix/p-33-the-emails-page-shows-and-saves-the-merchant
pr: 340
editions: [pro, lite]
created: 2026-12-23
---
# P-33 The Emails page shows and saves the merchant's own switch

<!-- yay:links -->
[PR #340](https://github.com/YayCommerce/YayLoyalty/pull/340) · [BS-23](../brainstorms/2026-12-23-the-emails-page-shows-and-saves-the-merchant-s-own.md) · [R-39](../roadmap/v1.1.2.md#r-39-saving-the-emails-page-during-a-licence-pause-turns-every-loyalty-email-off-for-good) · [R-39 brief](../briefs/R-39-saving-the-emails-page-during-a-licence-pause-turn.md)
<!-- /yay:links -->

## Goal
Saving Settings › Emails while the Pro licence is paused keeps each email on or off as the merchant set it, and the emails send again once the licence is back ([R-39 brief](../briefs/R-39-saving-the-emails-page-during-a-licence-pause-turn.md)). Done means:
- During a pause, the page shows each switch as the merchant last saved it.
- Saving another field, or turning one email off, leaves the other emails as they were.
- No loyalty email goes out during the pause, as today.
- With Lite only, the page works as before.

## Decisions
- **The page reads the stored switch, not whether the email would go out now** (BS-23). `EmailsHelper::to_row()` sends `'yes' === $email->enabled`, and true for a manual email. `PauseGate` isn't touched.
- **Manual emails stay true** (BS-23): Points adjusted and Confirm a guest order have no `enabled` setting, so the stored value alone would report them as off.
- **Tested through `GET` and `POST /emails`** (developer), so one test covers what the page shows, what a save stores and what the save returns.
- **Emails this bug already switched off aren't repaired** (BS-23): the stored `no` looks the same as the merchant's own choice. T1's commit message says so, for the changelog to tell merchants to check Settings › Emails.

**Keeps working:** the REST shape of `/emails`; an email never saved shows its default (Reward claimed off, the others on); the YayMatik `handover` key on its row.

**Not in this plan:** a paused-licence notice on the page, and WooCommerce › Settings › Emails (both out of scope in the brief).

## Tasks
- [x] T1 Send each email's stored switch in its Emails row, and test it through the REST route during a pause — `includes/Helpers/EmailsHelper.php` (`to_row()`), `tests/php/integration/Pro/Licence/PausedEmailsPageTest.php` (new) [size: S]
- [x] T2 Correct the docs that say the Emails page calls `is_enabled()`, and list the new test — `docs/knowledge/integrations.md` (the "Points expiring soon" bullet), `docs/knowledge/architecture.md` (Emails), `docs/knowledge/testing.md` (the test table) [size: S]

## Verify
- ✅ During a pause, `GET /emails` gives each email's saved switch: one saved on, one saved off, Reward claimed never saved (off), Points adjusted and Confirm a guest order on (integration) — proof: `yayh test run integration --id=P-33` → 3 tests pass; all 3 fail without the fix
- ✅ Posting those values back with a new Throttle, then ending the pause: every stored switch is unchanged, the Throttle is saved, and the emails that were on are enabled for sending again (integration) — proof: `yayh test run integration --id=P-33` → 3 tests pass; all 3 fail without the fix
- ✅ Turning one email off during the pause: the response shows only that one off, and only that one is stored as off (integration) — proof: `yayh test run integration --id=P-33` → 3 tests pass; all 3 fail without the fix
- ✅ During the pause, before and after a save, an email that shows on is still not enabled for sending (integration) — proof: same run, which also checks sending in the first two tests
- ✅ The existing pause and email tests still pass: `yayh test run integration` → exit 0 — proof: `yayh test run integration` → OK (679 tests)
- ✅ In the browser on a Pro build with a revoked key (`yayloyalty_license_info` set to `disabled`): Settings › Emails shows the saved switches; change the Throttle, save and reload: the switches are the same; make the key valid again and reload: still the same — proof: temporary Playwright run on the e2e site → Points earned, expiring soon and expired on, Reward claimed and Birthday off, the same before the pause, during it, after saving Throttle 5 and with the key valid again; without the fix all were off from the pause on, also after it
- ✅ Same site during the pause, with Expiry on and Points expiring soon on: Settings › Expiry shows no "email is off" hint — proof: same run → no hint; without the fix 2 hints
- ✅ In the browser on a Lite build: turn one email off in Settings › Emails, save and reload: only that one is off, and Points adjusted says "Always on" — proof: temporary Playwright run on a Lite build without `includes/Pro/` → Points earned off after the save and a reload, "Always on" twice

## Risks
- **A test that passes for the wrong reason.** WooCommerce builds its emails once per process, so an email keeps the switch an earlier test gave it. Each test sets the switches it needs, and the first two checks must fail without the change.
- **A test that isn't really paused.** The mailer outlives the hooks each test resets, so the test calls `PauseGate::register_email_filters()` itself, as `PauseGateTest` does.
- **Another plugin that filters `woocommerce_email_enabled_{id}`** no longer changes what the page shows, only what is sent. That is the intent.
- Roll back by reverting the PR. Nothing stored changes shape.
