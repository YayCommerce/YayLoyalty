---
id: BS-22
title: Saved settings and design stay in memory for the whole visit
status: decided
from: R-40
decision: Keep both in memory for the whole visit
picture: skipped brief R-40 covers it
mockup:
created: 2026-12-23
---
# BS-22 Saved settings and design stay in memory for the whole visit

<!-- yay:links -->
[R-40](../roadmap/v1.1.2.md#r-40-settings-and-design-show-old-values-after-a-save-and-the-next-save-undoes-it) · [R-40 brief](../briefs/R-40-settings-and-design-show-old-values-after-a-save-a.md)
<!-- /yay:links -->

## Problem
A merchant saves Settings › General, Expiry or Design, works more than 5 minutes on other YayLoyalty pages, and comes back without reloading the browser. The page shows the values from when the admin first loaded. Free and Pro. The brief for R-40 is ready and settles the behaviour.

**Cause:**
- TanStack Query drops data no screen has used for 5 minutes (its default `gcTime`; `apps/admin/src/main.tsx:21` sets none).
- The next visit starts again from `initialData`, the copy PHP printed at page load, and `staleTime: Infinity` means it is never checked against the server: `apps/admin/src/lib/queries/settings.queries.ts:14`, `design.queries.ts:23`.
- Only the `queryFn` updates that copy. A save, and Design's reset, update the query cache alone.

**Reproduced** with the real query options, fake timers and a stubbed API (a throwaway test, not committed). Not reproduced in a browser.

| After a save, back after | Today | Keep in memory | Update the page-load copy | Refetch on each visit |
|---|---|---|---|---|
| 4 minutes | new | new | new | new |
| 6 and 60 minutes | **old** | new | new | old, then new |
| 6 minutes, settings changed by another screen | **old** | old, then new | **old** | old, then new |

The last row is a second way in, which the review didn't list. Saving Emails (`emails.queries.ts:33`) or tier settings (`src/pro/tiers/tiers.queries.ts:59`) only marks the settings as out of date, and that mark is dropped with the data.

**What the next save undoes** (read in the code):
- **Design** posts the whole design, so every old value returns.
- **Expiry** posts the whole expiry group (`expiry-settings.form.ts:42`), so it can turn expiry back off.
- **General** posts only the edited fields (`general-settings.form.ts:41`). It shows old values but doesn't write them back.

## Direction
**Keep both in memory for the whole visit.** Size S.

Set `gcTime: Infinity` on `SETTINGS_QUERIES.main` and `DESIGN_QUERIES.main`. The page-load copy is then used once, at the first read, and every save and reset holds until the browser reloads. An out-of-date mark holds too, once a screen has read the settings in that visit. Both editions share these files; no PHP changes.

Why: it removes the cause instead of keeping two copies in step, it is the only option that covers every row above without a wrong value after a save, and new save paths need nothing extra. The cost is two small objects kept in memory.

What would change my mind: a need to show another admin's changes without a reload. That needs a refetch on each visit, and the brief rules it out.

## Discarded
- **Update the page-load copy on every save:** fixes a save, but not the last row, and each new save path must remember to do it.
- **Refetch on each visit (`staleTime: 0`):** ends up right, but shows the old values first, sends a request per visit, and a quick or failed one leaves the old values in the form.
- **Fetch instead of preloading:** no stale copy at all, but every screen that reads settings would have to handle a loading state.

## Risks and edge cases
- After Emails or tier settings are saved elsewhere, Settings can show the old value for a moment until the refetch lands, as it does today within 5 minutes.
- `gcTime` must sit on the shared query options, not on one hook: the setup wizard and the tier screens use the same queries.
- A test needs `window` defined before TanStack Query loads. Without it the library assumes a server, never drops data, and the bug can't show.
- `refetchOnWindowFocus` on Design does nothing while the data counts as fresh (`staleTime: Infinity`), so its comment promises more than it does. Two admins at once is out of scope; left alone.

## Open questions
None.
