---
item: R-39
title: Saving the Emails page during a licence pause turns every loyalty email off for good
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-39 Saving the Emails page during a licence pause turns every loyalty email off for good

<!-- yay:links -->
[R-39](../roadmap/v1.1.2.md#r-39-saving-the-emails-page-during-a-licence-pause-turns-every-loyalty-email-off-for-good)
<!-- /yay:links -->

## In one line
Saving Settings › Emails while the Pro licence is paused keeps each email on or off as the merchant set it. The emails start again when the licence is back.

## Problem
- While Pro is paused (no active licence key), every loyalty email is held off, and the Emails page shows all switches off.
- If a merchant saves that page then, for example to change the Throttle, every switch is stored off.
- When the licence comes back, Points earned, Points expiring soon, Points expired, Birthday points and Reward claimed stay off until someone notices.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. Pro is paused; the notice reads "YayLoyalty Pro is paused: activate your licence key. Customers earn no points and get no loyalty emails until then."
2. In YayCommerce › YayLoyalty › Settings › Emails, each switch under Status shows the merchant's own choice.
3. The merchant changes the Throttle and clicks Save changes; "Email settings saved." appears and the switches keep their values.
4. The merchant activates the key again; the emails that were on are sent again.

## Rules and edge cases
- The Status switch shows and saves the merchant's own choice, never the pause.
- Turning one email off during a pause turns off only that one.
- Points adjusted stays "Always on", as today.
- Lite has no licence pause and is not changed.
- Emails already switched off by a save during a pause in 1.1.1 stay off after the update; 1.1.2 can't tell them from ones the merchant turned off.

## Out of scope
- Repairing emails already switched off.
- Sending emails held during the pause; that already works.
- WooCommerce › Settings › Emails.

## Done when
- [ ] Saving Emails while the Pro licence is paused keeps each email's own on or off, and the emails send again once the licence is back.
- [ ] During a pause, the Emails page shows each switch as the merchant last saved it.
- [ ] Turning one email off during a pause and saving leaves the others as they were.
- [ ] With Lite only, the Emails page works as before.

## Open questions
- Should the Emails page say, during a pause, that no email is sent until the key is back? Leaning: yes, one line above the table, as the pause notice already says it.
- Should 1.1.2 tell merchants who saved during a pause to check their switches? Leaning: a changelog line only.

## For developers
- Cause: `EmailsHelper::to_row()` sends `'enabled' => $email->is_enabled()` (`includes/Helpers/EmailsHelper.php:123`), which `PauseGate::email_enabled()` forces to false while paused (`includes/Pro/Licence/PauseGate.php:67`). The page posts every switch back (`apps/admin/src/pages/settings/EmailsSettingsPage.tsx:60`) and `set_enabled()` writes `no` (`EmailsHelper.php:87-97`).
- Fix hint: report the stored `'yes' === $email->enabled`, and show the paused state apart.
