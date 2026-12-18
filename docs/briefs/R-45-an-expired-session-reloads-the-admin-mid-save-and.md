---
item: R-45
title: An expired session reloads the admin mid-save and loses unsaved edits
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-45 An expired session reloads the admin mid-save and loses unsaved edits

<!-- yay:links -->
[R-45](../roadmap/v1.1.2.md#r-45-an-expired-session-reloads-the-admin-mid-save-and-loses-unsaved-edits)
<!-- /yay:links -->

## In one line
When a merchant's admin session has expired, Save keeps their edits on screen and tells them what to do, instead of reloading the page and losing everything without a word.

## Problem
- The YayLoyalty admin is one page that stays open. A tab left open for a day or so holds a security token that WordPress no longer accepts.
- When the merchant then edits a reward, campaign or settings and clicks Save, the page reloads at once. The edits are gone and no message says why.
- Hosts or firewalls that block a request with an HTML page show a confusing "Unexpected token <" message instead.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. The merchant leaves YayCommerce › YayLoyalty open overnight, then edits a reward and clicks Save reward.
2. If they're still logged in to WordPress, the save goes through as normal and shows its usual success message.
3. If they're logged out, the page doesn't reload. The edits stay in the form and the message "Session expired. Log in, then save again. Nothing was lost." shows, with a "Log in" link that opens a new tab.
4. They log in in the new tab, come back and click Save again; it saves.
5. If a host or firewall blocks the request, the message says the request was blocked, not "Unexpected token <".

## Rules and edge cases
- Lite and Pro alike, on every screen that saves: Settings, Design, Emails, campaigns, rewards, tiers, referral settings, customers and tools.
- While the page is open, the admin renews its security token in the background, so a logged-in merchant never hits an expired token.
- The page never reloads by itself on an expired session.
- An expired session is retried once at most; a second failure shows the message.
- Nothing is saved twice when the retry succeeds.
- Leaving the page with unsaved edits still asks first, as today.
- Lists that only load data show the same message and a way to try again.

## Out of scope
- Keeping unsaved edits after the merchant reloads or closes the tab.
- Autosave or drafts.
- Making WordPress sessions last longer.

## Done when
- [ ] Saving with an expired session keeps the edits on screen and tells the merchant what to do, and the save works after they do it.
- [ ] With an expired token but a live WordPress login, Save works on the first click with no message.
- [ ] Logged out in another tab, clicking Save reward shows "Session expired. Log in, then save again. Nothing was lost." with a "Log in" link, the form still has the edits, and Save works after logging in again.
- [ ] A blocked request returning an HTML page shows a readable message, not "Unexpected token <".
- [ ] The admin page never reloads on its own during a save.
- [ ] With the page left open overnight while still logged in, Save works on the first click with no message.

## Open questions
None.

## For developers
- Cause: `apps/admin/src/lib/api/api.ts:18` calls `location.reload()` on `rest_cookie_invalid_nonce`; the nonce is set once in the ky header (`api.ts:9`) and never refreshed. Side issue: `response.json()` on an HTML 403 throws a SyntaxError.
- Fix hint: fetch a fresh nonce (e.g. `admin-ajax.php?action=rest-nonce`), retry once, else surface a typed error the editors show; guard JSON parsing on content type.
