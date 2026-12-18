---
item: R-40
title: Settings and Design show old values after a save, and the next save undoes it
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-40 Settings and Design show old values after a save, and the next save undoes it

<!-- yay:links -->
[R-40](../roadmap/v1.1.2.md#r-40-settings-and-design-show-old-values-after-a-save-and-the-next-save-undoes-it)
<!-- /yay:links -->

## In one line
After a merchant saves Settings or Design, coming back to those pages later always shows what was saved, and the next save never puts back the old values.

## Problem
- A merchant saves Settings › General, Expiry or Design, works elsewhere in YayLoyalty for more than about 5 minutes, then comes back without reloading the browser.
- The page shows the values from when the admin first loaded, not the saved ones.
- Saving again sends those old values, undoing the first save. On Design the whole design is sent, so for example an old Brand colour returns.
- On Expiry it can switch expiry back off.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. In YayCommerce › YayLoyalty › Settings › Design, the merchant changes the Brand colour, clicks Save changes and sees "Design saved.".
2. They open Customers and Rewards for 10 minutes, without reloading the browser.
3. They return to Settings › Design: the new Brand colour is shown.
4. They change Corner radius and save: the new Brand colour is kept.
5. The same holds on Settings › General and Settings › Expiry.

## Rules and edge cases
- Any later visit in the same browser tab shows the last saved values, however long after.
- Reset on Design ("Design reset to defaults.") counts as a save.
- A full browser reload already showed saved values and still does.
- Same in Lite and Pro.
- Values already undone by a second save in 1.1.1 are not restored; the merchant saves them again.

## Out of scope
- Two admins editing the same page at once.
- Pages that fetch on every visit, such as Settings › Emails.

## Done when
- [ ] After a save, coming back to Settings or Design at any later time shows the saved values, and a second save keeps the first one.
- [ ] Brand colour saved, 10 minutes on other YayLoyalty pages, back to Design: the saved colour shows.
- [ ] Expiry saved on, 10 minutes elsewhere, a General setting saved: Expiry is still on.
- [ ] After Reset on Design and 10 minutes elsewhere, Design shows the defaults.

## Open questions
None

## For developers
- Cause: `settings.queries.ts:14` and `design.queries.ts:23` seed from `window.yayLoyaltyAdmin.*` with `staleTime: Infinity`; only `queryFn` updates that copy, and save and reset (`settings.queries.ts:29`, `design.queries.ts:78`, `:89`) only `setQueryData`. Once the entry is collected (5 minutes unused), the next visit starts from the page-load copy with no request.
- `refetchOnWindowFocus: true` with `staleTime: Infinity` (`design.queries.ts:27`, `emails.queries.ts:15`) never fires in TanStack v5, so the "two admins" guard in the comments does nothing.
