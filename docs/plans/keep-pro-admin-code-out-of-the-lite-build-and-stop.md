---
id: P-48
title: Keep Pro admin code out of the Lite build and stop the build on a leak
status: in-progress
from: BS-36
roadmap: R-63
design:
picture: skipped nothing visible
mockup:
type: fix
branch: fix/p-48-keep-pro-admin-code-out-of-the-lite-build-and
pr:
editions: [pro, lite]
created: 2026-12-28
---
# P-48 Keep Pro admin code out of the Lite build and stop the build on a leak

<!-- yay:links -->
[BS-36](../brainstorms/2026-12-28-lite-drops-every-unused-pro-module-and-the-build-s.md) · [R-63](../roadmap/v1.1.2.md#r-63-pro-code-ships-in-the-lite-build) · [R-63 brief](../briefs/R-63-pro-code-ships-in-the-lite-build.md)
<!-- /yay:links -->

## Goal
The Lite zip holds no code or text from `apps/admin/src/pro/`, and a Lite build that pulls some in stops and names the files. Today 12 Pro files leave code in the Lite bundle and the release check passes it.

Done means: 0 Pro files in the Lite bundle, the brief's tier text is not found in the Lite zip, a leak fails `./scripts/run.sh build lite`, Lite screens work as in 1.1.1, and Pro keeps every screen.

## Decisions
- Unused Pro files are dropped by the bundler, and the build fails only when Lite really pulls one in. Pro-only text added at the top of a Pro file is dropped, so it does not fail the build as the brief's third "Done when" words it (the user, BS-36).
- The check runs in the Vite build, where each file's share of the bundle is known, not on the zip's text (BS-36). `run.sh` stops on a failed build, so no zip is made.
- The setting and the check live in their own file, so a js test can call them (developer).
- The marker check in `validate-build.php` stays unchanged (BS-36).

**Keeps working:** the Pro build and the dev server, which don't get the setting or the check; the Lite upsell cards; Pro values Lite must recognise (`ALL_KNOWN_REWARD_TYPES`); the lines-removed notice after saving Custom CSS in Pro.

**Not in this plan:** the PHP side of Lite, Tailwind class names in `style.css`, the blocks' editor script, translation files.

## Tasks
- [x] T1 Choose `removedCssLines` once at the top of the Design page with an `IS_PRO_BUILD` ternary, as `CustomersPage.tsx:20` does, instead of the `if` inside the `try` — `apps/admin/src/pages/settings/DesignSettingsPage.tsx` [size: S]
- [x] T2 Lite build only: mark files under `apps/admin/src/pro/` as free of side effects (`build.rollupOptions.treeshake.moduleSideEffects`), and add a build plugin that fails when a `apps/admin/src/pro/` file still has rendered code in any chunk, listing each file and saying to guard the import with `IS_PRO_BUILD`. With its js tests — `apps/admin/vite.lite-without-pro.ts` (new), `apps/admin/vite.config.ts`, `apps/admin/tsconfig.node.json`, `tests/js/build/lite-without-pro.test.ts` (new) [size: S]
- [x] T3 Correct what is said about the marker and the drop: the comment in the Pro index, hard rule 2 ("the validator misses it"), and the Editions and validator sections — `apps/admin/src/pro/index.ts`, `CLAUDE.md`, `docs/knowledge/admin-spa.md`, `docs/knowledge/build-release.md` [size: S] [after: T2]

## Verify
- ✅ The check fails and names the file when a chunk holds code from `src/pro/`, and passes when Pro files are absent or empty, or when the file is in `src/components/pro/` (js) — proof: `yayh test run js --id=P-48` → 4 passed
- ✅ Only files under `src/pro/` are marked free of side effects (js) — proof: `yayh test run js --id=P-48` → 4 passed
- ✅ `./scripts/run.sh build lite` → exit 0
- ✅ `! grep -qE "Only customers in this tier see and can claim this reward|Enter 1 to 365 days" assets/dist/admin/js/main.js` → exit 0
- ✅ `grep -q "Upgrade to PRO to unlock this feature now" assets/dist/admin/js/main.js` → exit 0
- ✅ Add `import { RewardTable } from '@/pro/rewards/RewardTable'` to `main.tsx` and use it: `./scripts/run.sh build lite` fails and names `rewards/RewardTable.tsx`. Remove it afterwards. — proof: ran it → exit 1, the message listed 8 files, `src/pro/rewards/RewardTable.tsx` among them
- ✅ Add a top-level `__()` text to `RewardEditorTier.tsx`: the Lite build passes and the text is not in `main.js`. Remove it afterwards. — proof: ran it → exit 0, the text found 0 times in `main.js`
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ With the Pro build: the smoke spec passes, and saving Custom CSS with an unsafe line still lists the removed line (e2e) — proof: `yayh e2e run --grep "@smoke|@flow-design-custom-css|@flow-settings-general"` → 9 passed
- ✅ `./scripts/run.sh release lite --no-prompt` passes its check, and the unpacked zip holds no "Only customers in this tier see and can claim this reward."; then `release pro --no-prompt` passes too. The user asked for these runs on 2026-12-28. — proof: both exit 0 with no FAIL line (the headless boot check is skipped without WP-CLI set); the text found in 0 files of the unpacked Lite zip
- ✅ That Lite zip on the zip site: Dashboard, Customers (with the drawer), Campaigns, Rewards and every Settings tab open without a console error; General, Expiry, Design and Emails save and keep the value after a reload; upsell cards show. — proof: Playwright on http://localhost:9290 → 11 Lite screens opened with no console error, all four tabs kept a changed switch after a reload, upgrade cards shown

## Risks
- A Lite screen could lose something it took from a Pro file only by importing it. None was seen in the trial build, but no Lite screen has been opened with it yet; the zip site check covers this.
- A developer who imports Pro code without the guard now gets a failed Lite build, but only when Lite is built: CI builds neither edition.
- `./scripts/run.sh build lite` leaves a Lite bundle in `assets/dist/`; build Pro again before the browser specs.
- Roll back by reverting T2: Lite builds as before. No stored data is involved.
