---
id: P-23
title: Export every customer balance however many
status: in-progress
from: BL-20
roadmap: R-33
design:
picture:
mockup:
type: feat
branch: feat/p-23-export-every-customer-balance-however-many
pr:
editions: [pro, lite]
created: 2026-12-15
---
# P-23 Export every customer balance however many

<!-- yay:links -->
[BL-20](../backlog/export-balances-on-tools-fails-above-50-000-custom.md) · [R-33](../roadmap/later.md#r-33-export-balances-for-stores-above-50000-customers)
<!-- /yay:links -->

## Goal
A store with more than 50,000 customers gets one CSV holding every customer's balance from Tools › Export balances, and the same from Export on Customers. A store with no customers gets a CSV with only the header.

## Decisions
- The export asks once for the matching customers' ids in the list's order, then reads their rows 1,000 at a time. The old walk paged through the live list, 100 rows a page and at most 500 pages, so a balance that changed midway could also repeat or skip a customer. Developer, 2026-12-15.
- The order, columns and filters of the file stay as they are. Developer.
- The file is still built in the browser. A file streamed by one PHP request would hit the time limit on shared hosts. Developer.
- **Keeps working:** Adjust points for a selection keeps its 50,000 limit, since it changes balances. No data, option or migration.
- **Not in this plan:** the ledger exports (Pro's Ledger page, the customer drawer), which have the same limit on rows of history.

## Tasks
- [ ] T1 Two reads for the export: the matching ids, and the rows for up to 1,000 ids — `includes/Controllers/CustomerExportRestController.php` (new), `includes/Controllers/CustomerListFormatter.php`, `includes/Repositories/CustomerRepository.php`, `includes/Engine/RestAPI.php`, `tests/php/integration/Controllers/CustomerExportRestControllerTest.php` (new) [size: M]
- [ ] T2 The export buttons use them, and an empty export saves the header — `apps/admin/src/lib/api/customer.api.ts`, `apps/admin/src/lib/schema/customer.schema.ts`, `apps/admin/src/hooks/useCsvExport.ts`, `apps/admin/src/pages/customers/customers-page.export.ts`, `apps/admin/src/pages/customers/customers-page.bulk-actions.ts`, `apps/admin/src/pages/customers/components/CustomersExportButton.tsx`, `tests/js/pages/customers/customers-page.export.test.ts` [size: M]

## Verify
- The ids follow the list's filters and order, and the rows come back in the order asked, without ids that are gone (integration)
- A user who can't view customers gets neither (integration)
- An export of 50,001 customers returns every one once, in order; a selection returns only its customers (js)
- On a site with 60,000 customers, Tools › Export balances saves a CSV with 60,000 rows and no duplicate
- On a site with no customers, it saves a CSV with only the header

## Risks
- A very large store sends one long list of ids. At 60,000 customers the check above measures it.
- Roll back by reverting the PR: nothing is stored.
