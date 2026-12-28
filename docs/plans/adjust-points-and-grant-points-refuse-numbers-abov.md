---
id: P-46
title: Adjust points and Grant points refuse numbers above 9 digits
status: done
from: BS-35
roadmap: R-56
design:
picture: skipped brief R-56 covers it
mockup:
type: fix
branch: fix/p-46-adjust-points-and-grant-points-refuse-numbers
pr: 359
editions: [pro, lite]
created: 2026-12-28
---
# P-46 Adjust points and Grant points refuse numbers above 9 digits

<!-- yay:links -->
[BS-35](../brainstorms/2026-12-28-manual-points-are-refused-above-9-digits-before-th.md) · [R-56](../roadmap/v1.1.2.md#r-56-adjust-points-accepts-numbers-too-large-to-store) · [R-56 brief](../briefs/R-56-adjust-points-accepts-numbers-too-large-to-store.md)
<!-- /yay:links -->

## Goal
A number a merchant types or pastes by mistake can no longer turn into a wrong points balance ([R-56 brief](../briefs/R-56-adjust-points-accepts-numbers-too-large-to-store.md)). Same in Free and Pro. Done means:
- Adjust points and Grant points refuse a number above 9 digits and show the limit.
- Adjust points still accepts 999,999,999 and -999,999,999.
- Bulk Adjust points with a 10-digit number changes no customer.
- No adjustment or grant leaves a customer with a large negative balance it wasn't given.

## Decisions
- **The limit is 9 digits, checked in the form and again on the server; Grant points still needs at least 1** (brief R-56).
- **The server checks it as a REST argument range, before the value is cast** (BS-35). Later is too late: 18446744073709555712 is already 4096 by then.
- **One PHP constant, `PointsMath::MAX_MANUAL_POINTS` (999999999)** (developer). Both route args and the order box read it, and `customer.schema.ts` keeps the SPA's copy with a "Mirrors" note.
- **Never set `max` on the amount fields** (BS-35 for the dialog, developer for the order box). In the dialog it would silently change the number to 999,999,999 on blur. In the order box, which sits inside WooCommerce's own order form, it could make the browser refuse to save the order.
- **Wording** (developer, from the brief): the dialog shows "Points must be at most 999,999,999 (or -999,999,999)." and the order box "Points must be at most 999,999,999.", with the store's own separators.
- **The message shows as soon as the amount passes the limit** (developer), not only on submit, because the submit button is off by then.

**Keeps working:** clients that send no `run_id`; the "Enter a whole number of points above 0." message; retrying a bulk run for the customers that failed.

**Not in this plan:** a cap on a customer's total balance and any change to Import balances (brief R-56); repairing a balance already damaged this way.

## Tasks
- [x] T1 Refuse out-of-range points on the server. Add `MAX_MANUAL_POINTS`; `CustomerRouteArgs::adjust()` gets it as `minimum` (negative) and `maximum`, `OrderPointsRouteArgs::grant()` as `maximum`. Integration tests for both routes — `includes/Utils/PointsMath.php`, `includes/Controllers/Schemas/CustomerRouteArgs.php`, `includes/Controllers/Schemas/OrderPointsRouteArgs.php`, `tests/php/integration/Controllers/CustomerRestControllerTest.php`, `tests/php/integration/Controllers/OrderPointsRestControllerTest.php` (new) [size: S]
- [x] T2 Show the limit in the Adjust points dialog, single and bulk. Add the SPA's copy of the limit and use it as the range of `adjustPointsSchema`; `submitBlockers()` gets a new key for an amount over it, adding or removing; `AdjustPointsAmountField` shows the message under the field and marks the input invalid. No footer hint, since the message is already on the field — `apps/admin/src/lib/schema/customer.schema.ts`, `apps/admin/src/pages/customers/components/customers-adjust-points.form-state.ts`, `apps/admin/src/pages/customers/components/customers-adjust-points.copy.ts`, `apps/admin/src/pages/customers/components/adjust-points/AdjustPointsAmountField.tsx`, `tests/js/pages/customers/adjust-points-limit.test.ts` (new) [size: S]
- [x] T3 Show the limit in the order's Loyalty points box. `OrderMissingPoints::enqueue()` passes the limit and its message; the script checks it before sending — `includes/Engine/Admin/OrderMissingPoints.php`, `assets/admin/order-missing-points.js`, `tests/js/admin/order-missing-points.test.ts` (new) [size: S] [after: T1]
- [x] T4 Prove the dialog in a browser: two tests in the existing spec, one customer and bulk — `tests/e2e/specs/customer-adjust-points.spec.ts` [size: S] [after: T2]
- [x] T5 Name the new constant in the `PointsMath` line — `docs/knowledge/helpers.md` [size: S]

## Verify
- ✅ `POST /customers/{id}/adjust` answers 400 and writes no ledger row for 1000000000, -1000000000, 15000000000000000000, -15000000000000000000 and 18446744073709555712, sent as raw JSON (integration) — proof: `yayh test run integration --id=P-46` → 10 tests OK, 8 of them red without the limit
- ✅ The same route saves 999999999 and -999999999, and the balance moves by exactly that (integration) — proof: `yayh test run integration --id=P-46` → 10 tests OK, 8 of them red without the limit
- ✅ `POST /orders/{id}/grant-points` answers 400 and grants nothing for 1000000000 and 15000000000000000000; 999999999 is granted; 0 is still refused (integration) — proof: `yayh test run integration --id=P-46` → 10 tests OK, 8 of them red without the limit
- ✅ `submitBlockers()` blocks 1,000,000,000 when adding and when removing, and lets 999,999,999 through both ways (js) — proof: `yayh test run js` → 162 passed
- ✅ The order box shows the limit and sends no request for 1000000000, still shows "Enter a whole number of points above 0." for 0, and sends 999999999 (js) — proof: `yayh test run js` → 162 passed
- ✅ One customer: type 9999999999 and leave the field. The number stays as typed, the message shows, the submit button is off and the balance is unchanged. Change it to 25 and it saves (e2e) — proof: `yayh e2e run --grep "@P-46"` → 4 passed
- ✅ Bulk: tick two customers, type 9999999999, acknowledge the total. The submit button stays off and neither balance changes (e2e) — proof: `yayh e2e run --grep "@P-46"` → 4 passed
- ✅ `yayh test run integration` → exit 0
- ✅ `yayh test run js` → exit 0
- ✅ `yayh e2e run --grep "@flow-customer-adjust-points|@smoke"` → exit 0
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- ✅ `pnpm --filter @yayloyalty/admin-page exec eslint src/lib/schema/customer.schema.ts src/pages/customers/components/customers-adjust-points.form-state.ts src/pages/customers/components/customers-adjust-points.copy.ts src/pages/customers/components/adjust-points/AdjustPointsAmountField.tsx` → exit 0
- ✅ `pnpm --filter @yayloyalty/admin-page exec prettier --check src/lib/schema/customer.schema.ts src/pages/customers/components/customers-adjust-points.form-state.ts src/pages/customers/components/customers-adjust-points.copy.ts src/pages/customers/components/adjust-points/AdjustPointsAmountField.tsx` → exit 0
- ✅ `vendor/bin/phpcs includes/Utils/PointsMath.php includes/Controllers/Schemas/CustomerRouteArgs.php includes/Controllers/Schemas/OrderPointsRouteArgs.php includes/Engine/Admin/OrderMissingPoints.php` → exit 0
- ✅ `./scripts/run.sh build lite` → exit 0
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ Paste a 25-digit number in the dialog: the message stays and the layout holds at 375px wide (manual) — proof: Playwright at 375px with 25 digits → message shown, dialog no wider than its box (a 19-digit amount makes the disabled submit button 15px too wide)
- ✅ On a completed order that earned no points, type 10 digits in the Loyalty points box: the limit shows in the box, and the order itself can still be saved with Update (manual) — proof: Playwright screenshot → the limit in the box, then "Order updated." after Update

## Risks
- **Someone's own script sends more than 9 digits to these routes:** it now gets a 400. Intended by the brief; the response's details name the allowed range.
- **A balance already over 9 digits can't be undone in one adjustment any more.** A few billion takes several; one that wrapped to a huge number can't realistically be corrected in the admin. Accepted, because the brief leaves no exception and the plugin has few users; the repair is BL-92.
- **The two copies of the limit drift apart:** the server still refuses, but the dialog would then show only WordPress's "Invalid parameter(s): points". The "Mirrors" note is the guard.
- **Roll back:** revert the PR. Nothing is stored, so there is nothing to undo.
