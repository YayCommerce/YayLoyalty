---
item: R-21
title: Export balances for stores above 50,000 customers
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-21 Export balances for stores above 50,000 customers

## In one line
Tools → Export balances, and the Customers page's Export CSV, produce one complete CSV however many customers the store has, instead of failing above 50,000.

## Problem
- Tools → "Export balances" fails on stores with more than 50,000 loyalty customers. It shows "This selection matches too many customers to process in the browser (over 50000). Narrow the filters and try again."
- On Tools there are no filters to narrow, so the largest stores can't export their balances at all.
- This limit was found while building the Tools page and logged for later.

## What the user sees
1. The admin opens YayLoyalty → Tools and clicks "Export CSV" under "Export balances".
2. The button turns to "Exporting…" and a progress line shows "Exporting… 40,000 of 100,000 customers".
3. When it finishes, one CSV file downloads, with the same columns as today's export and one row per customer.
4. On the Customers page, "Export CSV" with filters set does the same for the matching customers, at any size.
5. If the admin leaves the page before it finishes, the export stops and nothing downloads.
6. If the export fails partway, today's message "Could not export customers." shows and no partial file downloads.

## Rules and edge cases
- Every customer appears exactly once, even if balances change or customers join while the export runs. A customer who joins after it starts may be left out.
- A balance is the one at the moment that customer's row was read; the file is not a single-moment snapshot.
- The columns, their order and their number format stay as today, so existing spreadsheets still open the file.
- A store with no customers still gets "No customers to export."
- Only users who can view customers can export, as today.
- Bulk "Adjust points" on Customers keeps its 50,000 limit and message; only exports lose it.
- Lite and Pro behave the same.

## Out of scope
- Exporting in the background and emailing a download link.
- Raising the 50,000-row limit of Import balances.
- New columns or a choice of columns.

## Done when
- [ ] On a store with 100,000 loyalty customers, Tools → Export balances downloads one CSV with 100,000 rows and the header. No timeout or error appears.
- [ ] On a store with no activity during the export, every customer's email appears exactly once, and the balances match the Customers list.
- [ ] The progress line counts up while the export runs, and the button can't start a second export meanwhile.
- [ ] On the Customers page, filtering to more than 50,000 customers and clicking Export CSV downloads all matching rows.
- [ ] Leaving the page mid-export downloads nothing.
- [ ] Bulk Adjust points on more than 50,000 customers still shows today's limit message.

## Open questions
- Does the admin wait on the page with a progress line, or get the file later by email? Leaning: wait on the page, as today, if 100,000 rows finish in a few minutes on a typical host. Measure that before choosing email.
- Is there any upper size where we stop and say so? Leaning: no hard limit; progress shows, and the admin can leave to cancel.

## For developers
- Settles BL-20 (deferred from P-8).
- Today the export walks the customers list page by page in the browser and stops at 500 pages of 100 rows. The same walk serves bulk adjust, which must keep its cap.
- A sort by a changing value (such as balance) can skip or repeat rows across pages while customers change; a stable order avoids it.
