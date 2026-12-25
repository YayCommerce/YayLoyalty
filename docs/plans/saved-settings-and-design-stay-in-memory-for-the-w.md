---
id: P-32
title: Saved settings and design stay in memory for the whole visit
status: done
from: BS-22
roadmap: R-40
design:
picture: skipped brief R-40 covers it
mockup:
type: fix
branch: fix/p-32-saved-settings-and-design-stay-in-memory-for
pr: 339
editions: [pro, lite]
created: 2026-12-23
---
# P-32 Saved settings and design stay in memory for the whole visit

<!-- yay:links -->
[PR #339](https://github.com/YayCommerce/YayLoyalty/pull/339) · [BS-22](../brainstorms/2026-12-23-saved-settings-and-design-stay-in-memory-for-the-w.md) · [R-40](../roadmap/v1.1.2.md#r-40-settings-and-design-show-old-values-after-a-save-and-the-next-save-undoes-it) · [R-40 brief](../briefs/R-40-settings-and-design-show-old-values-after-a-save-a.md)
<!-- /yay:links -->

## Goal
After a merchant saves Settings or Design, coming back later in the same browser tab always shows what was saved, and the next save never puts old values back ([R-40 brief](../briefs/R-40-settings-and-design-show-old-values-after-a-save-a.md)). Free and Pro. Done means:
- A saved Brand colour still shows on Design after 10 minutes on other YayLoyalty pages, and saving another field keeps it.
- Expiry saved on is still on after 10 minutes elsewhere and a General save.
- After Reset on Design and 10 minutes elsewhere, Design shows the defaults.

## Decisions
- **Keep both in memory until the browser reloads** (BS-22): `gcTime: Infinity` on the two shared query options, not on the hooks, because the setup wizard and the tier screens use the same options.
- **The `queryFn`s keep writing the page-load copy** (developer). It no longer matters once the data stays in memory, but removing it isn't needed for the fix.
- **Tested through the real hooks** in jsdom with fake timers (developer), so the test also covers what a save and a reset put in the cache.

**Keeps working:** a full reload shows saved values; the setup wizard's refresh of both; an edit in progress isn't overwritten by a refetch.

**Not in this plan:** two admins editing at once, and Settings › Emails, which fetches its own data (both out of scope in the brief).

## Tasks
- [x] T1 Keep the settings and design data for the whole visit, and test it through the save and reset hooks — `apps/admin/src/lib/queries/settings.queries.ts` (`SETTINGS_QUERIES.main`), `apps/admin/src/lib/queries/design.queries.ts` (`DESIGN_QUERIES.main`), `tests/js/lib/queries/saved-settings-stay.test.tsx` (new) [size: S]
- [x] T2 Say in the docs that both queries are kept for the whole visit and why, and list the new test — `docs/knowledge/admin-spa.md` (the `QueryClient` line), `docs/knowledge/testing.md` (the test table) [size: S]

## Verify
- ✅ Settings saved, no screen using them for 10 and 60 minutes: the next visit shows the saved values at once and sends no request; the same for a Design save and for a Design reset (js) — proof: `yayh test run js --id=P-32` → 4 tests pass; all 4 fail without the fix
- ✅ Settings marked out of date by another screen (as saving Emails or tier settings does), then unused for 10 minutes: the next visit fetches and shows the new values (js) — proof: same run
- ✅ General settings still save and reload: `yayh e2e run --grep "@flow-settings-general"` (e2e) — proof: `yayh e2e run --grep "@flow-settings-general|@smoke"` → 8 passed
- ✅ `./scripts/run.sh build lite` → exit 0
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ In the browser, on a Pro and on a Lite build: in Settings › Design change Brand colour and save, stay on Rewards for 10 minutes (or move the browser clock forward) without reloading, return: the saved colour shows. Change Corner radius, save and reload: both are kept — proof: temporary Playwright run on the e2e site, clock moved 10 minutes, Pro and Lite → colour `#cc2200` after 10 minutes, and `#cc2200` with radius 20 after the second save and a reload; without the fix it was back to `#3858e9`, also after the reload
- ✅ Same site: turn Expiry on and save, 10 minutes on Rewards, change a General setting and save: Settings › Expiry is still on, also after a reload — proof: same run → Expiry on after 10 minutes, after the General save and after a reload; without the fix Expiry showed off after 10 minutes
- ✅ Same site: Reset on Design, 10 minutes on Rewards, return: Design shows the defaults — proof: same run → `#3858e9`, radius 8; without the fix radius 20 came back

## Risks
- **A test that can't fail.** Without `window` when TanStack Query loads, the library assumes a server and never drops data. The js tests must fail with the change removed.
- **Another admin's change** shows only after a reload, where today a revisit after 5 minutes shows the page-load values, which are no newer.
- After Emails or tier settings are saved, Settings can show the old value for a moment until the refetch lands, as it does today within 5 minutes.
- Roll back by reverting the PR. Nothing stored changes.
