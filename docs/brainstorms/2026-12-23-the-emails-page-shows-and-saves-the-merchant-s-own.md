---
id: BS-23
title: The Emails page shows and saves the merchant's own switch
status: decided
from: R-39
decision: Send the merchant's own switch
picture: skipped brief R-39 covers it
mockup:
created: 2026-12-23
---
# BS-23 The Emails page shows and saves the merchant's own switch

<!-- yay:links -->
[R-39](../roadmap/v1.1.2.md#r-39-saving-the-emails-page-during-a-licence-pause-turns-every-loyalty-email-off-for-good) · [R-39 brief](../briefs/R-39-saving-the-emails-page-during-a-licence-pause-turn.md)
<!-- /yay:links -->

## Problem
While the Pro licence is paused, Settings › Emails shows every switch off. A merchant who saves the page then, for example to change the Throttle, stores them all as off, and customers get no loyalty emails after the licence is back. Nothing tells the merchant. Pro only. The brief for R-39 is ready and settles the behaviour.

**Cause:**
- `EmailsHelper::to_row()` sends `$email->is_enabled()` (`includes/Helpers/EmailsHelper.php:131`). That is whether the email would go out now, and `PauseGate::email_enabled()` makes it false during a pause (`includes/Pro/Licence/PauseGate.php:69`).
- The page posts every switch back, changed or not, and `set_enabled()` writes `no` for each.

**Reproduced** through the REST route on the wp-env tests site (a throwaway test, not committed), with a revoked key. The page posted back what it was given plus a new Throttle:

| | Points earned | Birthday points | Reward claimed |
|---|---|---|---|
| Before the pause | on | on | off |
| Page during the pause | **off** | **off** | off |
| After saving, licence back | **off** | **off** | off |

**When a merchant can reach the page during a pause** (read in the code):
- The key is stored but revoked (`disabled`): the admin still opens.
- YayLoyalty was already open in a tab when the key was removed. Without a key, a fresh load goes to the Licences screen instead (`vendor-prefixed/src/Menu/PluginSubmenu.php:110`).

**Same wrong value elsewhere:** the "email is off" hint in Settings › Expiry (`ExpiryEmailOffHint.tsx`) and the YayMatik banner read the same field, so during a pause they say the merchant switched the email off.

## Direction
**Send the merchant's own switch, not whether the email goes out now.** Size S.

In `EmailsHelper::to_row()`, `enabled` is the email's stored setting (`'yes' === $email->enabled`), and always true for a manual email. The pause keeps blocking the sends in `PauseGate`. No change to the admin app, the REST shape or stored data.

The manual part goes past the brief's fix hint: Points adjusted and the guest order email have no `enabled` setting, so the hint alone would report them as off. Their row says "Always on" either way, but the field would be wrong.

Why: the page edits a setting, so it should read that setting. One line fixes the page, the hint and the banner, for a pause and for any other plugin that filters `woocommerce_email_enabled_{id}`.

What would change my mind: a wish to show on the page that emails are held now. That is a separate notice, which the brief leaves out.

## Discarded
- **Post only the switches that changed:** protects the stored values, but the page still shows everything off, which the brief rules out.
- **Let the pause filter act only on a real send,** as the YayMatik handover does by checking the email's object: also fixes WooCommerce's own list, but a send that sets no object would go out during a pause.
- **Refuse the save during a pause:** the brief wants the Throttle and single switches to be saved then.

## Risks and edge cases
- **Emails already switched off by this bug stay off.** The stored `no` looks the same as a merchant's own choice, so nothing can be repaired automatically. The changelog should tell merchants to check Settings › Emails.
- An email never saved has no stored value and must show its default: Reward claimed off, the others on. WooCommerce fills `enabled` from that default, as the table's first row shows.
- After a save, the response must show the new values: `set_enabled()` already updates the loaded email.
- Emails must still be blocked during a pause. `PauseGateTest` covers it and must keep passing.
- In Lite the two values are the same unless another plugin filters them; then the page now shows the merchant's setting.

## Open questions
None.
