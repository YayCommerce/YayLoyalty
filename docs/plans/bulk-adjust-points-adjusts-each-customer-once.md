---
id: P-40
title: Bulk Adjust points adjusts each customer once
status: in-progress
from: R-44
roadmap: R-44
design:
picture: confirmed 2026-12-25
mockup:
type: fix
branch: fix/p-40-bulk-adjust-points-adjusts-each-customer-once
pr:
editions: [pro]
created: 2026-12-25
---
# P-40 Bulk Adjust points adjusts each customer once

<!-- yay:links -->
[R-44](../roadmap/v1.1.2.md#r-44-bulk-adjust-points-can-adjust-a-customer-twice-and-skip-another) · [R-44 brief](../briefs/R-44-bulk-adjust-points-can-adjust-a-customer-twice-and.md)
<!-- /yay:links -->

## Goal
Bulk Adjust points in Customers (Pro) adjusts every selected customer exactly once, even when balances change while it runs ([R-44 brief](../briefs/R-44-bulk-adjust-points-can-adjust-a-customer-twice-and.md)). Done means:
- Every customer matching at the final click gets one Ledger row, also one whose balance then leaves the filter.
- Customers ticked across pages are each adjusted once, even when one no longer matches the filter.
- When the number changed, the merchant sees "N customers match now (M before). Continue?" and nothing runs until they confirm again.
- Running it again on the customers that failed never pays one whose adjustment was saved but whose answer was lost.

## Decisions
- **No largest number per run** (the user, 2026-12-25): the 50,000 block goes away. The browser tab must stay open during a long run.
- **Pro only** (the user, 2026-12-25): Lite can't select customers in the list, and gets no new bulk feature. The brief says Lite and Pro.
- **A lost answer is fixed here** (the user, 2026-12-25): each run has an id, sent with every adjustment as `run_id`, and the ledger row's idempotency key holds it.
- **The key ignores the row type** (developer): `adjust:{user}:run:{run id}:bulk` also for a balance-only `correction` row, so unticking "lifetime" before a retry can't pay twice.
- **Reference columns stay NULL** (developer): the row reads as any manual adjustment everywhere. Only the key differs.
- **The run id is remembered per failed customer** (developer, after review) until that customer succeeds or the merchant leaves the Customers page, whatever is ticked in between.
- **A retry with another amount says so** (developer, after review): when the first adjustment had been saved, a warning tells the merchant the new one was not applied.
- **A repeat answers with the saved row and sends no second email** (developer).

**Keeps working:** single adjustments and REST calls without `run_id` stay unkeyed, so staff may grant the same bonus twice; erased records are never adjusted; the CSV export.

**Not in this plan:** undoing a bulk adjustment, new dialog fields, bulk actions in Lite.

## Picture
Rests on: brief R-44 (ready). Adds, confirmed by the user on 2026-12-25:
- **Select all matching:** the final button reads the full customer list once, then adjusts each customer once.
- **Ticked customers:** exactly those are adjusted, even if a balance change moved one out of the filter.
- **The count changed:** "243 customers match now (240 before). Continue?". M is the number the dialog showed. The dialog now shows 243, and the merchant ticks "I understand…" and clicks again.
- **Some failed:** only the failed customers stay selected, as today.
- **Data:** no new table or setting. Each run's ledger rows carry a run key.

## Tasks
- [x] T1 Accept an optional `run_id` on `POST customers/{id}/adjust` and write that row keyed on it: `IdempotencyKey::for_adjust_run()`, `LedgerService::adjust_once()` through `write_keyed()`, and a duplicate answers with the saved row and queues no email — `includes/Engine/Earning/IdempotencyKey.php`, `includes/Services/LedgerService.php`, `includes/Controllers/CustomerRestController.php`, `includes/Controllers/Schemas/CustomerRouteArgs.php`, `tests/php/unit/Engine/Earning/IdempotencyKeyTest.php`, `tests/php/integration/Services/LedgerServiceTest.php`, `tests/php/integration/Controllers/CustomerRestControllerTest.php` [size: S]
- [x] T2 Read the ids to adjust once (`GET customers/export` for "select all", the ticked ids otherwise), send one run id per run and keep it for a retry, reword the changed-count message, and remove the 50,000 block — `apps/admin/src/pages/customers/customers-page.matching-customers.ts`, `apps/admin/src/pages/customers/customers-page.bulk-actions.ts`, `apps/admin/src/lib/queries/customer.queries.ts`, `apps/admin/src/lib/api/customer.api.ts`, `apps/admin/src/pages/customers/components/customers-adjust-points.bulk.copy.ts`, `apps/admin/src/pages/customers/components/customers-adjust-points.use-bulk-adjust-counts.ts`, `apps/admin/src/pages/customers/components/customers-adjust-points.form-state.ts`, `apps/admin/src/pages/customers/components/adjust-points/AdjustPointsBulkPanels.tsx`, `apps/admin/src/pages/customers/components/CustomersAdjustPointsDialog.tsx`, `apps/admin/src/pages/customers/customers-page.export.ts` (`fetchCustomerRows()`), `tests/js/pages/customers/bulk-adjust-once.test.tsx` (new), `tests/js/vitest.config.mjs` [size: M]
- [x] T3 Say in the docs that a bulk run's rows are keyed, and list the tests — `docs/knowledge/architecture.md`, `docs/knowledge/decisions.md`, `docs/knowledge/helpers.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- The run key names the user and the run, whatever the row type, and refuses a run id below 1 (unit)
- The same run twice for one customer writes one row and moves balance, lifetime and lots once, also when the lifetime choice changed in between; another run writes again (integration)
- `POST customers/{id}/adjust` with the same `run_id` twice answers 200 with the same row and queues one email; without `run_id` it writes twice (integration)
- "Select all" reads the ids once and adjusts each once, past 50,000, without the unticked ones; a ticked customer outside the filter is adjusted and an erased one is not (js)
- A changed count adjusts nobody until it is confirmed again (js)
- A retry of the failed customers sends the same run id, and the next run sends a new one (js)
- `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- On a Pro site with several pages of customers sorted by balance: "Select all N matching these filters", Adjust points, +5. The toast says "Adjusted points for N customers." and each customer's Ledger has one new row.

## Risks
- A retry after leaving or reloading the Customers page starts a new run, so a customer whose answer was lost before that can still be paid twice.
- A very large run takes long and stops when the tab closes; customers not reached are not adjusted.
- Roll back by reverting the PR: keyed rows stay valid ledger rows.
