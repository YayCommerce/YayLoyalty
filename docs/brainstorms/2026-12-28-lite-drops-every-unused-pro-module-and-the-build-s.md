---
id: BS-36
title: Lite drops every unused Pro module and the build stops on a leak
status: decided
from: R-63
decision: Drop unused Pro files, and stop the build on a leak
picture: skipped nothing visible
mockup:
created: 2026-12-28
---
# BS-36 Lite drops every unused Pro module and the build stops on a leak

<!-- yay:links -->
[R-63](../roadmap/v1.1.2.md#r-63-pro-code-ships-in-the-lite-build) · [R-63 brief](../briefs/R-63-pro-code-ships-in-the-lite-build.md)
<!-- /yay:links -->

## Problem
The team releases Lite to WordPress.org, and its zip must hold no Pro admin code or text. Today it does, and the release check passes it.

Measured on 2026-12-28 by building the admin app at `d59c9e99`:

| Build | `src/pro` files left | Tier text from the brief | Marker the check looks for |
|---|---|---|---|
| Lite today | 12 (6,547 bytes before minifying) | found | absent, so the check passes |
| Lite with the direction below | 0 | gone | absent |
| Pro today | 109 | found | present |

- **Why the text survives:** a Pro file's screens are dropped, but its top-level calls are not. Rollup can't tell that `__()` or a zod schema is safe to drop, so `RewardEditorTier.tsx:20-29`, `referral-settings.form.ts` and nine more files leave theirs behind.
- **The twelfth file** is `design/removed-css-lines.ts`. `DesignSettingsPage.tsx:83` calls it behind `if (IS_PRO_BUILD)` inside a `try`, where Rollup keeps it. The minifier removes it afterwards, so it is not in the final file.
- **Why the check misses it:** `validate-build.php:185-193` looks only for `PRO_BUNDLE_SENTINEL`, which only `registerPro()` uses. A test import of `@/pro/rewards/RewardTable` from `main.tsx` pulled Pro screens into Lite and the marker was still absent. The comment in `src/pro/index.ts` that says the marker detects this is wrong.

## Direction
**Drop unused Pro files, and stop the build on a leak.** Size S, Lite build only. Picked by the user on 2026-12-28.

- **Drop:** in `apps/admin/vite.config.ts`, a Lite build tells Rollup that files under `src/pro/` have no side effects (`treeshake.moduleSideEffects`). A Pro file nothing uses then goes completely, top-level text included. No Pro file is edited.
- **Stop:** a small plugin in the same config looks at the finished bundle. If any file under `src/pro/` still has code in it, the Lite build fails and names each file. `run.sh release lite` builds first, so no zip is made.
- **Design page:** choose `removedCssLines` once at the top of the file with the `IS_PRO_BUILD` ternary, as `CustomersPage.tsx:20` does. That brings the count to 0, so the check needs no exceptions.
- **Keep** the marker check in `validate-build.php`: it still proves on the zip itself that Pro has its code and Lite was built as Lite. Correct the comment in `src/pro/index.ts` and the knowledge docs.

Why this one: it fixes the cause for every present and future Pro file, developers have no new rule to remember, and the check counts files, so it can't confuse Pro text with Lite text.

**How the brief's third "Done when" is read:** it says a Pro-only text at the top of a Pro file makes the Lite build fail. Here that text is dropped and the build passes. The build fails when Lite code really pulls a Pro file in. The user chose this reading.

Would change our mind: a Pro file that Lite must import on purpose. Shared code belongs outside `src/pro/`.

## Discarded
- **Follow the brief's wording, edit the Pro files and fail on any top-level text:** more edits, and the build would stop on harmless code.
- **Scan the zip for Pro text:** tried against 707 strings found only in `src/pro`. It reported 20 on a bundle with no Pro text; the ones looked at were parts of Lite sentences ("Minimum order" in "Minimum order subtotal") or CSS class names. It would need a growing exception list.
- **Replace `@/pro` with an empty stub in Lite:** a second list of exports to keep in step, and a direct import would bypass it.

## Risks and edge cases
- A Pro file that relies on running just by being imported would be dropped from Lite. That is what we want there; Pro builds don't get the setting.
- The Pro bundle must come out identical before and after, apart from the Design page change.
- The check runs in the build, not on the zip. A zip packed by hand from an old `assets/dist` is covered only by the marker.
- The Lite and Pro `style.css` are the same size: Tailwind reads class names from `src/pro` too. These are utility class names, not Pro code or text, and stay as they are.
- `languages/` ships in the zip and holds only `.gitkeep` today. A translation template generated later from all sources would bring Pro text back, and this check would not see it.
- Text that names Pro values outside `src/pro` (upsell cards, reward type names for downgraded sites) stays, per the brief.
- Not yet checked: Lite screens in a browser with the new build, and a full Lite zip.

## Open questions
None.
