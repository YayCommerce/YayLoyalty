---
id: BS-30
title: An expired session opens the WordPress login popup on Save
status: decided
from: R-45
decision: Open the WordPress login popup on Save, with the brief's message behind it
picture: confirmed 2026-12-25
mockup:
created: 2026-12-25
---
# BS-30 An expired session opens the WordPress login popup on Save

<!-- yay:links -->
[R-45](../roadmap/v1.1.2.md#r-45-an-expired-session-reloads-the-admin-mid-save-and-loses-unsaved-edits) · [R-45 brief](../briefs/R-45-an-expired-session-reloads-the-admin-mid-save-and.md)
<!-- /yay:links -->

## Problem
A merchant leaves YayLoyalty open for a day or so, edits a reward, campaign or settings and clicks Save. The page reloads by itself, the edits are gone, and nothing says why ([R-45 brief](../briefs/R-45-an-expired-session-reloads-the-admin-mid-save-and.md)).

Checked in the code:
- The cause is as the brief says: `apps/admin/src/lib/api/api.ts:19` calls `location.reload()` on `rest_cookie_invalid_nonce`, and the nonce is set once, when the page loads (`api.ts:9`).
- WordPress refuses an expired nonce before the route runs (`rest_cookie_check_errors()`), so sending the request again can't save twice.
- An HTML 403 breaks `response.json()` in the same hook, which shows "Unexpected token <".
- WordPress already loads its login popup (`wp-auth-check`) on admin pages and opens it when a heartbeat finds the merchant logged out. YayLoyalty doesn't turn it off.

## Picture
**What the merchant sees on Save**
- **Still logged in:** the save goes through on the first click, with no message.
- **Logged out:** the form keeps the edits and WordPress's login popup opens on the page.

```
+------------ WordPress --------- x +
|  Session expired                  |
|  Username  [______________]       |
|  Password  [______________]       |
|                        [ Log In ] |
+-----------------------------------+
```

1. They log in and the popup closes by itself. No other tab is needed.
2. Behind it stays the message "Session expired. Log in, then save again. Nothing was lost." with a **Log in** link that opens a new tab.
3. They click Save again. It saves, and the message goes away.

If the popup is turned off, or was just closed, they use the **Log in** link in the message.

**Lists that only load data:** no popup. "Session expired. Log in, then try again." with a Log in link and Try again.

**Answers that aren't JSON:** blocked shows "Your host or a security plugin blocked this request. Try again, or ask them to allow it." A success that can't be read shows "The server's answer could not be read. Check whether your change was saved."

**Free and Pro:** the same. **Data:** nothing new stored.

**Assumptions, confirmed:**
- Logging in doesn't save by itself. The merchant clicks Save again.
- A background refresh that meets an expired session says nothing. WordPress can still open the popup by itself, as today.
- Closing or reloading the tab with unsaved edits still doesn't warn, as today. Only moving inside YayLoyalty does.

**Decided by the user as built, 2026-12-25:** BL-84 (the popup), BL-85 (the message on lists), BL-86 (blocked and unreadable answers).

## Direction
**Open WordPress's login popup when Save meets a logged-out session, with the brief's message behind it.** Size M, up from the roadmap's S.
- **One place:** the `afterResponse` hook in `apps/admin/src/lib/api/api.ts`, which every request goes through. On an invalid nonce it asks `admin-ajax.php?action=rest-nonce` for a new one and sends the request again once. Requests that fail together share one renewal.
- **Kept fresh:** WordPress sends a new nonce in the `X-WP-Nonce` header of every accepted REST answer, and in the heartbeat once the old one is past half its life. The admin takes both. No timer of its own.
- **Logged out:** no new nonce comes back, so the request fails with its own error type. A save opens the popup and shows one message that stays until a save works or it is closed. `toastApiError()` skips that error, as it does for a refused capability, so nothing is shown twice.
- **Popup:** opened through the heartbeat (`wp.heartbeat.connectNow()`, or the `heartbeat-tick` event the popup listens to). Its own `show()` is private.

**Why:** the merchant logs in where they are, next to their edits.

**What would change our mind:** the popup can't be made to work over YayLoyalty's dialogs, or the product owner wants only the brief's message. Then the message alone (A) is what remains, and it meets the brief.

## Discarded
- **A. Message and Log in link only:** size S and less risk, but the merchant must log in from another tab. It stays as B's fallback.
- **C. Renew the nonce on a timer only:** timers stop while the computer sleeps, and it does nothing for a logged-out merchant.

## Risks and edge cases
- **The popup over an open dialog:** YayLoyalty's dialogs (Adjust points, the reward editor modal) hold the pointer and the focus, so the popup may not be clickable there, and a click on it may close the dialog and lose the edits. Not tried yet: check it in a browser first.
- **Closing the popup** stops WordPress from opening it again for 5 minutes (`setShowTimeout()` in `wp-auth-check.js`).
- **The popup can be missing:** a site can turn it off (`wp_auth_check_load`) or stop the heartbeat, and a login page that can't be framed shows only a link.
- **Custom login addresses:** the Log in link must use `wp_login_url()`, not the wp-admin address, which some plugins hide.
- **Bulk actions and CSV import** send many requests. They must show one popup and one message, and keep their own report of what failed.
- **Another user logs in:** the save runs as that user, and a missing permission shows the usual refusal.
- **A firewall that blocks `admin-ajax.php`** makes a renewal fail while the merchant is logged in, so the message would be about the session.

## Open questions
None beyond the three notes sent to the product owner. Each has a default the plan can follow.
