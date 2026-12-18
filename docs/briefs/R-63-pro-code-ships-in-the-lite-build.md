---
item: R-63
title: Pro code ships in the Lite build
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-63 Pro code ships in the Lite build

<!-- yay:links -->
[R-63](../roadmap/v1.1.2.md#r-63-pro-code-ships-in-the-lite-build)
<!-- /yay:links -->

## In one line
The free YayLoyalty zip for WordPress.org carries no Pro admin code or text, and the release check fails the build whenever some slips back in.

## Problem
- Who: the team releasing Lite, and the WordPress.org reviewers who read the zip. Lite must not ship Pro code (the plugin's own hard rule for the admin app).
- Pro admin text and form rules written at the top of a Pro file survive the Lite build. Examples from the review: the referral settings form rules and the reward editor's tier texts, such as "Only customers in this tier see and can claim this reward."
- It doesn't run in Lite and shoppers never see it, but it is Pro code inside the WordPress.org zip.
- The release check looks only for one hidden marker, so it passes this zip.
- How we know: code review of v1.1.1, 2026-12-18, confirmed by building Lite.

## What the user sees
1. The release manager builds the Lite zip as usual.
2. The release check now also scans the admin app for Pro code and text. It passes, and the Lite zip comes out as today.
3. If a later change brings Pro code back, the build stops, the zip is marked invalid, and the check names the Pro text or file it found.
4. A Lite merchant opens every YayLoyalty admin screen and sees them work as in 1.1.1, upsell cards included.

## Rules and edge cases
- Text used by both Lite and Pro screens (such as "Status") is allowed in Lite.
- Pro values that Lite must still recognise, such as Pro reward type names kept for downgraded sites, stay in Lite.
- The Lite upsell copy that names Pro features stays.
- The Pro zip is not changed and keeps every Pro screen.
- Lite merchants see no change; this is about what the zip holds.

## Out of scope
- The PHP side of Lite, which the release check already covers.
- Reworking how Pro screens plug into the admin app beyond what is needed to keep them out of Lite.

## Done when
- [ ] The Lite zip holds no code or strings from src/pro, and the build check fails when any comes back.
- [ ] Searching the Lite zip for "Only customers in this tier see and can claim this reward." finds nothing.
- [ ] Adding a Pro-only text at the top of a Pro file makes the Lite build fail with a message naming it.
- [ ] Every Lite admin screen loads and saves as in 1.1.1.
- [ ] The Pro zip still passes its check and every Pro screen works.

## Open questions
- None.

## For developers
- Cause: top-level `__()` and zod schemas in `apps/admin/src/pro/` survive tree-shaking, e.g. `src/pro/referral/settings/referral-settings.form.ts`, `src/pro/rewards/editor/RewardEditorTier.tsx:24`; found in Lite `assets/dist/admin/js/main.js`. `scripts/validate-build.php` checks only `PRO_BUNDLE_SENTINEL`.
- Keep `lib/schema/reward.schema.ts` `ALL_KNOWN_REWARD_TYPES` (hard rule 6).
- Decided in the plan: how the check tells Pro text from shared text; leaning: a string that appears only under `apps/admin/src/pro/` counts as Pro.
