---
area: admin-spa
updated: 2026-12-28
updated_ref: cac9f8a8
covers: [apps/admin/, includes/Engine/Admin/Settings.php, includes/Engine/Register/, includes/Helpers/LocalizeHelper.php]
---

# Admin SPA

> Update when: how wp-admin loads the SPA, the API client, the edition gate, routing, the query/form pattern or the build configs change.

React 18, TypeScript, Vite, react-router (hash router), TanStack Query, react-hook-form + zod, Radix primitives wrapped shadcn-style in `src/components/ui/`, Tailwind v4. HTTP goes through ky, not `@wordpress/api-fetch`.

## How wp-admin loads it

- The menu comes from the shared AdminShell: `YayLoyaltyPluginAdapter` registers slug `yayloyalty` under the `yaycommerce` parent and prints `<div id="yayloyalty">`, which `src/main.tsx` mounts.
- `Engine/Admin/Settings.php` enqueues only on hook suffix `yaycommerce_page_yayloyalty` and adds body class `yay-ui` on that screen only.
- `Engine/Register/RegisterFacade.php` picks `RegisterDev` (`http://localhost:3030/main.tsx` + React refresh preamble) when `YAYLOYALTY_IS_DEVELOPMENT === true`, else `RegisterProd` (`assets/dist/admin/js/main.js`). The dev port lives in both `RegisterDev.php` and `apps/admin/vite.config.ts`. Release builds delete `RegisterDev.php`.
- Handles are in `Engine/Register/ScriptName.php`. Any handle containing `yayloyalty/module/` gets `type="module"`; rename it and the bundle stops loading.
- PHP localizes `window.yayLoyaltyMeta` (WP URLs, REST root and nonce, plugin meta, WooCommerce currency/countries) and `window.yayLoyaltyAdmin` (settings, design, the user's capabilities) — `Helpers/LocalizeHelper.php`, typed in `src/types/localize.type.ts`. Both are filterable; Pro adds `segments` and `has_subscriptions` (WooCommerce Subscriptions is active). **There is no Pro flag in localized data.**
- The localized `segments` only seed `useSavedSegments()` (`src/pro/customers/customer-segments.queries.ts`), the one list the Customers picker and the Delete tier dialog read; a save or remove stores the server's answer there. The page works out by itself that a chosen tier was deleted, by its absence from the loaded `GET /tiers`.
- Script translations are served from the plugin's MO file (`pre_load_script_translations` in `RegisterFacade.php`), with its `Plural-Forms` rule and each text's context, so `_n` follows the language. `src/lib/untranslated-plurals.ts` keeps an untranslated `_n` on the English rule.

## API bridge

`src/lib/api/api.ts`: ky with `prefixUrl` = `restRoot`, header `X-WP-Nonce`, 20 s timeout.
- With plain permalinks (`?rest_route=`) `createApi` returns `UglyApi`, which moves the path into the query string. Never build REST URLs by hand.
- The nonce is `currentNonce()` (`src/lib/api/session.ts`), renewed from each answer's `X-WP-Nonce` header and WordPress's heartbeat. A 403 `rest_cookie_invalid_nonce` fetches a new one (`admin-ajax.php?action=rest-nonce`) and sends the request again once; the page never reloads. A 401 counts as logged out only when `rest-nonce` says so (plugins that close the REST API to visitors); otherwise it keeps its own message.
- Logged out, the request throws `SessionExpiredError`. A save also opens WordPress's own login popup (`wp-auth-check`) and shows one lasting message with a Log in link (`src/lib/api/session-notice.tsx`); a read shows it only on its own screen, unless it is the first step of a save (Adjust points), which calls `announceExpiredSave()`. A POST that only reads (a preview) must pass `context: READ_ONLY`, or it counts as a save.
- The save message says nothing was lost, so a screen must keep its input on a `SessionExpiredError`: Approvals keeps the unsent rows and the Reject dialog, the CSV import goes back to its preview. A bulk action finds it in the `errors` of `settleInChunks()`.
- `keepUsableOverDialogs()` keeps the popup and that message usable over an open Radix dialog, which would otherwise take the focus back or close.
- An HTML 4xx throws `BlockedRequestError` (a 404 keeps its status); a success that isn't JSON throws `UnreadableAnswerError`, since it may have been saved. Their messages are ready to show: pass the query's `error` to `ErrorState`.
- A 403 `yayloyalty_forbidden` is toasted once by the `afterResponse` hook.
- Casing is not converted: item and settings bodies are snake_case, the paginated envelope is camelCase (`currentPage`, `totalPages`, `totalItems`, `perPage`, `data`; `src/lib/api/paginated.ts`).
- Responses are parsed with zod (`reward.api.ts`); `settings.api.ts` still casts with `.json<Settings>()`.

## Editions

- `IS_PRO_BUILD` (`src/lib/is-pro-build.ts`) is `import.meta.env.VITE_IS_PRO === 'true'`, set by `vite.config.ts` from `BUILD_TYPE` (anything but `lite` is Pro). It's an env var, not a `define`, because the dev server doesn't substitute `define`.
- Lite drops `src/pro/` by Rollup dead-code elimination. `apps/admin/vite.lite-without-pro.ts` (Lite builds only, not the dev server) marks those files free of side effects, so top-level `__()` texts and zod schemas go too, and fails the build with the file names when any still has code. An `if (IS_PRO_BUILD)` inside a `try` isn't folded: pick the Pro function in a module-level ternary (`pages/settings/DesignSettingsPage.tsx`). `src/main.tsx` reads `import.meta.env.VITE_IS_PRO` directly around `registerPro()` (same-file comparison folds most reliably) with a static import (a dynamic one would make a side chunk the validator doesn't scan).
- `src/pro/index.ts` is the only import surface for Pro code and exports `PRO_BUNDLE_SENTINEL`, which `scripts/validate-build.php` requires absent from Lite and present in Pro.
- `<ProGate>` (`src/components/pro/ProGate.tsx`, ships in both) is only the upsell overlay. JSX evaluates children eagerly, so Pro JSX must be guarded with a ternary: `{IS_PRO_BUILD ? <FraudLimitsSection /> : <FraudLimitsUpsellCard />}` (`pages/settings/GeneralSettingsPage.tsx`). The customer drawer's Referrals tab does the same with both its trigger and its body (`pages/customers/drawer/CustomerDrawerTabs.tsx`); a Pro trigger renders the shared `tabs/DrawerTab.tsx` with a count from its own query.
- Pro values must still parse in Lite: `lib/schema/reward.schema.ts` keeps `ALL_KNOWN_REWARD_TYPES`.

## Structure

| Path | What |
|---|---|
| `src/router.tsx` | Hash routes: dashboard, customers, ledger, campaigns, rewards, referral (Pro: referrals, approvals and settings, with the customer drawer nested under referrals and approvals), tools (`CAP.RUN_TOOLS`: import balances, plus links to the Customers export and bulk adjust), settings (general, expiry, design, emails). Each wrapped in `guarded(CAP.X, …)`, which must match the `HeaderMenu` item's cap. A Pro-only item is behind `IS_PRO_BUILD` in `HeaderMenu`, and its route renders a Lite-safe wrapper in `pages/` that 404s in Lite (`LedgerPage`, `ReferralPage`) |
| `src/lib/api/<x>.api.ts` | HTTP calls |
| `src/lib/schema/<x>.schema.ts` | zod schemas; TypeScript copies of PHP shapes, each with a "Mirrors X" docblock naming the PHP source |
| `src/lib/queries/<x>.queries.ts` | `X_QUERIES` `queryOptions` + `useXQuery` / `useXMutation`; keys `['<domain>', 'list'|'detail', params]`; mutations invalidate by prefix; one that moves points calls `invalidatePointsViews()` (`customer.queries.ts`) instead of listing the screens to refresh |
| `src/pages/<area>/` | Pages; per-page `<name>.form.ts` (schema, defaults, `build…Update` sending dirty fields only) and `<name>.copy.ts` (functions returning `__()` strings) |
| `src/components/ui/` | Design-system primitives; `cn()` in `src/lib/utils.ts` |
| `src/pro/` | Pro-only screens and sections |
| `src/blocks/` | Editor-only blocks (`ServerSideRender` preview, `save: () => null`); the Settings panel's switches come from PHP, `PlacementOptions::controls()` inlined as `window.yayloyaltyBlockOptions` by `Placements::register_block()`. A block with no entry there isn't registered, so Lite doesn't offer Pro's two, whose icons and empty-preview lines still ship in the script |

- `QueryClient`: `retry: false`, `staleTime` 5 min. The settings and design queries are seeded from `window.yayLoyaltyAdmin` and kept until the browser reloads (`gcTime: Infinity`, `lib/queries/settings.queries.ts`, `design.queries.ts`): a save doesn't update that copy, so dropping the data would bring the page-load values back.
- The settings reach the page in the **site** language (`LocalizeHelper::settings_in_site_language()`), as the REST answers do; everything else PHP localizes is in the admin's. The default point names are translated, so never send one back untouched: once stored it stops following the site language.
- Capabilities in `src/lib/access.tsx` (`CAP`, `Can`, `useCapability`) are cosmetic; the server re-checks.
- The setup wizard shows from `AppLayout.tsx` while `setupCompleted` is false and the user can manage settings. It suggests the point names from `window.yayLoyaltyAdmin.settings` and sends only those the merchant changed (`toSetupPayload()`).
- i18n: `__` from `@wordpress/i18n`, domain `yayloyalty`. Terser keeps `__ _n _nx _x` and `translators:` comments.

## Builds

`pnpm build` (`apps/admin/package.json`) = `tsc --noEmit` → `vite build` into `assets/dist/admin/` → `vite.storefront.config.ts` (launcher CSS into `assets/dist/storefront/`, theme tokens moved off `:root`, rem → px so shop themes don't restyle it) → `vite.blocks.config.ts` (IIFE `assets/dist/blocks/editor.js`, same for both editions, so a Pro-only option is decided in PHP). In production `react`, `react/jsx-runtime` (WordPress 6.6+ `react-jsx-runtime`), `react-dom` and `@wordpress/*` are externals.

## Recipes

- **Settings field:** add it to `SettingsHelper` (defaults, `validate`) → mirror in `lib/schema/settings.schema.ts` → form schema, defaults and `build…Update` in `pages/settings/general-settings.form.ts` → copy in `general-settings.copy.ts` → render with `Controller` + `Field` like the cards in `GeneralSettingsPage.tsx`.
- **Page:** `pages/<x>/XPage.tsx` → route in `router.tsx` with `guarded(CAP.…)` → matching `components/layout/HeaderMenu.tsx` item → `use…Query` + `resolveQueryLoad` → `PageLayout`. Copy the rewards routes.
- **API call:** zod schema → `lib/api/<x>.api.ts` (`api.get(path, { searchParams }).json()` then `.parse`) → `lib/queries/<x>.queries.ts`. Copy `reward.api.ts` and `reward.queries.ts`.

## Counts

A string with a count uses `_n()`, and the copy function takes the number and formats it itself, since `_n()` can't pick a form from "1,200". A sentence with a second count takes the points as `pointsPhrase()` ("500 points").

## The emoji script

`Settings::admin_enqueue_scripts()` takes WordPress's emoji script off the app's page: it swaps emoji for images inside React's markup, and React then crashes on the missing node.

## Tests and lint

- SPA tests live in `tests/js/` at the repo root (see [testing.md](testing.md)). Mock `@/lib/api/api` in a test, because the real client reads `window` at import.
- Lint: `eslint . && prettier --check .`; Prettier config (print width 120, import order, Tailwind class sort) is in `apps/admin/package.json`.
