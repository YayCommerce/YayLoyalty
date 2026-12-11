---
id: B-7
title: Failed background refetch replaces loaded admin screens with an error and drops unsaved edits
status: fixed
severity: medium
editions: [lite,pro]
found_in: 1.1.0
fixed_in: 1.1.1
branch: fix/b-7-failed-background-refetch-replaces-loaded-admi
pr: 266
created: 2026-12-04
---
# B-7 Failed background refetch replaces loaded admin screens with an error and drops unsaved edits

<!-- yay:links -->
[PR #266](https://github.com/YayCommerce/YayLoyalty/pull/266)
<!-- /yay:links -->

## Symptoms
On a slow or flaky live site, an admin leaves a YayLoyalty screen open, switches to another browser tab, and comes back after the data's `staleTime` (5 min by default, 60 s on the Dashboard). The SPA refetches in the background. If that one request fails (timeout, 502/504), the whole screen that was showing data is replaced by an error line, for example "Could not load customers. Try again".

- 17 of the 22 admin screens are affected: Dashboard (both panels), Customers and its drawer, Ledger and its drawer, Campaigns (list, edit, performance), Rewards (list, edit, new), Tiers, Referrals and its drawer, Approvals, Referral settings.
- Editor screens are the worst case. Campaign edit, reward edit and Referral settings unmount their form, so **unsaved edits are lost**. Seen on Campaigns › edit #1: the name was changed to "Points for purchases EDITED-UNSAVED", the refetch failed, and the screen showed "Could not load this campaign. Try again". Clicking Try again brought the form back with "Points for purchases".
- Not affected: Tools and the four Settings pages (their queries use `staleTime: Infinity`, so a focus does not refetch them).
- What the original report described, a skeleton or full reload on every tab return, does **not** happen: background refetches keep the data, and every skeleton is gated on `isPending`. Verified on all 22 screens.

## Environment
YayLoyalty Pro 1.1.0 (`dev` @ 9122bdcf), admin SPA in Vite dev mode, @tanstack/react-query 5.107.1. WordPress 7.1.5, WooCommerce 11.4.0-beta.1, PHP 8.3.36, Chrome. Lite is affected too: Customers, the customer drawer, Dashboard, Settings › Emails and the built-in reward and campaign screens are shared code.

## Repro steps
1. Add a temporary mu-plugin that hooks `rest_pre_dispatch` for `/yayloyalty/v1*`: `sleep(4)`, and return `WP_Error(..., ['status' => 504])` for GET requests while a `yl_slow_fail` cookie is set.
2. Open wp-admin › YayCommerce › YayLoyalty › Customers and let it load.
3. Wait past `staleTime` (5 min), or mark the active queries stale in the console. Set the `yl_slow_fail=1` cookie.
4. Switch to another tab and come back (fires `visibilitychange`).
5. After about 4 s the table is replaced by "Could not load customers. Try again".
6. On Campaigns › edit, type into Name first, then do steps 3–4: the form is gone, and Try again reloads it without the edit.

## Root cause
TanStack Query keeps a query's `data` when a refetch fails, but sets `status: 'error'`, so `isError` becomes true. The client does not retry (`retry: false`, `apps/admin/src/main.tsx:24`), so one failed request is enough. Every screen's render guard checks `isError` without checking whether data is already on screen, and returns the error state instead of the content:

- `apps/admin/src/components/layout/resolve-query-load.tsx:18`: shared helper for Campaign edit (`pro/campaigns/editor/CampaignEditor.tsx:50`) and Campaign performance (`pro/campaigns/performance/CampaignPerformance.tsx:47`)
- `apps/admin/src/pro/rewards/editor/RewardEditor.tsx:57`, `:178`
- `apps/admin/src/pro/referral/settings/ReferralSettingsPage.tsx:300`
- `apps/admin/src/pages/customers/CustomersPage.tsx:119`, `:128`; `pages/customers/drawer/CustomerDrawer.tsx:57`
- `apps/admin/src/pro/ledger/StoreLedger.tsx:159`; `pro/referral/referrals/ReferralsTab.tsx:94`; `pro/referral/approvals/ApprovalsTab.tsx:121`; `pro/referral/drawer/CustomerReferralsTab.tsx:37`
- `apps/admin/src/pro/campaigns/CampaignTable.tsx:348`, `:387`, `:389`, `:398`; `pages/campaigns/BuiltInCampaignList.tsx:43`
- `apps/admin/src/pro/rewards/RewardTable.tsx:35`, `:124`; `pages/rewards/BuiltInRewardEditor.tsx:34`
- `apps/admin/src/pro/tiers/TierCatalog.tsx:93`, `:95`; `pro/tiers/TierSwitchCard.tsx:39`; `pro/customers/CustomerTierCard.tsx:35`
- `apps/admin/src/pages/dashboard/DashboardPage.tsx:74`; `pro/dashboard/DashboardProPanels.tsx:54`; `pro/campaigns/performance/CampaignPerformanceEntries.tsx:150`
- `apps/admin/src/pages/settings/EmailsSettingsPage.tsx:33` (latent: `staleTime: Infinity` means it does not refetch on focus today)

React Query v5 already separates the two cases: `isLoadingError` (failed and no data yet) and `isRefetchError` (failed while data is cached). The guards use `isError`, which covers both. `LauncherPreviewCard.tsx:71` (`preview.isError && !preview.data`) already does it right.

**Confidence: high.** Reproduced on all 22 screens in Chrome with the steps above. The data loss on Campaign edit was observed directly.

**Why now:** present since the screens were built. `resolveQueryLoad` was extracted in 32a5bf70 with the same guard. It shows only on slow or unstable hosts, and only after `staleTime`, so a fast local site hides it.
**Blast radius:** every `useQuery` render guard above, in Lite and Pro. Mutations (`*.isPending` / `onError`) are not involved.

## Fix options
1. **(Recommended)** Swap `isError` for `isLoadingError` in the render guards listed above. Keep the 404 checks (`isNotFoundError`) on `isError`, so a record deleted by another admin still shows Not found. A failed background refetch then leaves the screen and any form untouched, and React Query refetches again on the next focus or mount. Files: the ~20 listed above, Lite and Pro alike, no PHP.
2. Option 1, plus `retry: 1` for queries in `main.tsx`, so a single flaky request is retried once before it fails. This adds a few seconds before a real error shows on first load.
3. Only `retry` in `main.tsx`. Narrows the window but does not close it: two failures in a row still wipe the screen and the form.

## Regression test proposal
[js] `resolveQueryLoad keeps the loaded data when a background refetch fails` (`tests/js/components/resolve-query-load.test.tsx`). It feeds the helper a query result with `data` set and `isRefetchError: true` and expects `{ data }`, not the error screen, plus the existing pending and loading-error paths. This guards the shared guard used by the campaign editor and performance screens. The other inline guards get a manual check: repeat the repro on Customers, Campaign edit and Rewards edit; the content and the typed edit must stay.

## Fix
Option 1, as recommended. The screen-level render guards now test TanStack Query's `isLoadingError` (failed with no data yet) instead of `isError` in 19 admin SPA files: `resolveQueryLoad`, which covers Campaign edit and Campaign performance, plus every inline guard listed under Root cause. The 404 checks stay on `isError && isNotFoundError(...)`, so a record deleted elsewhere still shows Not found. Inline errors that keep the form mounted are left as they were: the reward product card, the reward tier rule, the conditions preview, and Settings › Emails, which already checks `data` first.

This is enough because `isLoadingError` is true only when the query has no data (query-core sets it to `isError && !hasData`). A failed background refetch therefore no longer replaces what is on screen, and a failed first load, or a failed new filter, page or range (`placeholderData` applies only while pending), still shows the error.

**Verified:**
- [js] `tests/js/components/resolve-query-load.test.ts`: 4 tests. "keeps the loaded data when a background refetch fails" fails on `dev` and passes with the fix. All 43 js tests pass. tsc and eslint are clean. PHP unit: 158 tests OK (no PHP changed).
- Browser, same repro (4 s delay plus 504 on GET while a cookie is set, then a simulated tab return) on all 22 admin screens. Every screen keeps its content, with 1–8 failed queries per screen and no "Could not load" screen. The one exception is the reward create form, which shows the inline "Could not load the tiers." on purpose.
- Campaign edit and Reward edit both keep the typed "… EDITED-UNSAVED" name after the refetch fails.
- A first load that fails on Customers still shows "Could not load customers. Try again".

**Left open (backlog, kind=decision from B-7):**
- Whether a 404 on a refetch should drop an open editor's edits.
- Whether screens should signal `isRefetchError`.
- Whether the reward tier controls should follow `isLoadingError`.
