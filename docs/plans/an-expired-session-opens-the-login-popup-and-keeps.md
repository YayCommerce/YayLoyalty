---
id: P-41
title: An expired session opens the login popup and keeps the edits
status: done
from: BS-30
roadmap: R-45
design:
picture: confirmed 2026-12-25
mockup:
type: fix
branch: fix/p-41-an-expired-session-opens-the-login-popup-and
pr: 353
editions: [free, pro]
created: 2026-12-25
---
# P-41 An expired session opens the login popup and keeps the edits

<!-- yay:links -->
[PR #353](https://github.com/YayCommerce/YayLoyalty/pull/353) · [BS-30](../brainstorms/2026-12-25-an-expired-session-opens-the-wordpress-login-popup.md) · [R-45](../roadmap/v1.1.2.md#r-45-an-expired-session-reloads-the-admin-mid-save-and-loses-unsaved-edits) · [R-45 brief](../briefs/R-45-an-expired-session-reloads-the-admin-mid-save-and.md)
<!-- /yay:links -->

## Goal
Saving in the YayLoyalty admin never reloads the page or loses edits because the session ran out ([R-45 brief](../briefs/R-45-an-expired-session-reloads-the-admin-mid-save-and.md)). Done means:
- Still logged in with an expired nonce: Save works on the first click, with no message.
- Logged out: the edits stay, WordPress's login popup opens on the page with the brief's message behind it, and Save works after logging in.
- The popup works while a YayLoyalty dialog is open, and the dialog keeps what was typed.
- A blocked or unreadable answer says so in plain words.

## Decisions
- **The popup opens on Save, with the message as fallback** (the user, BS-30). BL-84 is open with the product owner; the plan follows its default.
- **The popup over a dialog is a browser test, and what it finds is fixed here** (the user, 2026-12-25).
- **Lists show their own wording and no popup** (BL-85, open, default). **Blocked and unreadable answers have two texts** (BL-86, open, default).
- **A request is sent again once at most** (brief R-45). WordPress refuses the nonce before the route runs, so nothing is saved twice.
- **A read inside a save counts as the save** (developer): Adjust points re-reads the customer, or the ids in bulk, before it writes. When that read meets the expired session, the popup opens too, and Add works again right after logging in, without Retry.
- **A read's unreadable answer says "Try again."** (developer), since nothing was being saved.
- **The message sits under the popup** (developer), so it never covers the login form.
- **Every screen keeps its input when the session expires** (the user, after review): Approvals keeps the unsent referrals and the Reject dialog, the CSV import goes back to its preview, and bulk archive adds no second message.
- **A 401 counts as logged out only after WordPress confirms it** (the user, after review), for plugins that close the REST API to visitors.

**Keeps working:** the once-only toast for a refused capability, CSV import's and bulk Adjust points' own reports, WordPress opening the popup by itself.

**Not in this plan:** keeping edits after a reload, autosave, a warning on closing the tab, saving by itself after login.

## Picture
From BS-30.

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

**Sent to the product owner:** BL-84 (the popup), BL-85 (the message on lists), BL-86 (blocked and unreadable answers).

## Tasks
- [x] T1 Renew the nonce and send a refused request again once, instead of reloading; tell blocked and unreadable answers apart — `apps/admin/src/lib/api/api.ts`, `apps/admin/src/lib/api/session.ts` (new), `tests/js/lib/api/session.test.ts` (new) [size: M]
- [x] T2 On a logged-out save, open WordPress's popup and show one lasting message with a Log in link — `apps/admin/src/lib/api/session-notice.tsx` (new), `includes/Helpers/LocalizeHelper.php`, `apps/admin/src/types/localize.type.ts` [size: M]
- [x] T3 Make the popup and the message usable over an open dialog without closing it — `apps/admin/src/lib/api/session-notice.tsx`, `apps/admin/src/main.css`, `apps/admin/src/pages/customers/components/CustomersAdjustPointsDialog.tsx`, `apps/admin/src/pages/customers/customers-page.bulk-actions.ts` [size: M]
- [x] T4 Show the session, blocked and unreadable messages where a list can't load — `apps/admin/src/components/ui/custom/error-state.tsx`, `apps/admin/src/components/layout/resolve-query-load.tsx` and the screens that use them [size: S]
- [x] T5 Browser spec for the session flows — `tests/e2e/specs/session-expired.spec.ts` (new) [size: M]
- [x] T6 Update the docs — `docs/knowledge/admin-spa.md`, `docs/knowledge/e2e.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- A refused nonce is renewed and the same body sent again once; requests that fail together share one renewal (js)
- Logged out: many failed saves show one message, and a list shows none (js)
- A 401 from a plugin that closes the REST API is recognised, and a heartbeat's nonce is used (js)
- Approvals, CSV import and bulk archive keep the input when the session expires (js)
- A blocked HTML answer and a success that isn't JSON each show their own text (js)
- Expired nonce, still logged in: Save works on the first click with no message and no reload (e2e)
- Logged out: Save opens the popup, logging in there closes it, the edits are still there and Save works (e2e)
- The same over the Adjust points dialog: amount and reason stay, and the customer is adjusted once (e2e)
- After closing the popup, the message's Log in link opens the login page in a new tab (e2e)
- `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0

## Risks
- A site that turns the popup off, or a login page that can't be framed, leaves only the message and its link.
- Every admin request goes through `api.ts`, so a mistake there breaks every screen. Roll back by reverting the PR; nothing is stored.
