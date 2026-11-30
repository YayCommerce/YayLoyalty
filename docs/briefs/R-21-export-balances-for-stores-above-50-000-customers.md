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
Tools → Export balances, and the Customers page's Export CSV, build one complete CSV in the background at any store size. The admin gets an email with a download link when it's ready.

## Problem
- Tools → "Export balances" fails on stores with more than 50,000 loyalty customers. It shows "This selection matches too many customers to process in the browser (over 50000). Narrow the filters and try again."
- On Tools there are no filters to narrow, so the largest stores can't export their balances at all.
- This limit was found while building the Tools page and logged for later.

## What the user sees
1. The admin opens YayLoyalty → Tools and clicks "Export CSV" under "Export balances".
2. A notice says "Your export has started. We'll email a download link to you@example.com when it's ready." The admin can leave the page.
3. While it runs, the card shows "Export in progress: 40,000 of 100,000 customers" and the button is disabled.
4. When it's done, the admin gets an email "Your loyalty balances export is ready" with a "Download CSV" link. The card shows the same link with the finish time.
5. The file has the same columns as today's export, one row per customer.
6. On the Customers page, "Export CSV" with filters set starts the same background export for the matching customers.

## Rules and edge cases
- The export runs in the background and emails the admin who started it a download link (decided 2026-11-30).
- There's no upper size limit. One export runs at a time per site; a second click while it runs shows "An export is already running".
- The download link works only for a signed-in user who can view customers.
- Every customer appears exactly once. A customer who joins after it starts may be left out, and each balance is the one when that row was read.
- If the export fails, the admin gets an email "Your loyalty balances export failed. Try again from Tools." and the card shows the same.
- The columns, their order and their number format stay as today. A store with no customers gets "No customers to export." and no email.
- Bulk "Adjust points" on Customers keeps its 50,000 limit and message; only exports lose it.
- Lite and Pro behave the same.

## Out of scope
- Scheduled or repeating exports.
- Raising the 50,000-row limit of Import balances.
- New columns or a choice of columns.

## Done when
- [ ] On a store with 100,000 loyalty customers, Tools → Export balances starts an export and the admin can leave the page. An email with a download link arrives when it's done.
- [ ] The downloaded CSV has 100,000 rows and the header. On a store with no activity meanwhile, each customer's email appears once and the balances match the Customers list.
- [ ] While it runs, Tools shows its progress and a second export can't start.
- [ ] On the Customers page, filtering to more than 50,000 customers and clicking Export CSV emails a link to all matching rows.
- [ ] Opening the download link signed out, or as a user who can't view customers, doesn't give the file.
- [ ] Bulk Adjust points on more than 50,000 customers still shows today's limit message.

## Open questions
- How long does the file and its link last? Leaning: 7 days, then the file is deleted and the link says "This export has expired. Start a new one from Tools."

## For developers
- Settles BL-20 (deferred from P-8).
- Today the export walks the customers list page by page in the browser and stops at 500 pages of 100 rows. The same walk serves bulk adjust, which must keep its cap.
- Background work depends on Action Scheduler, as the daily loyalty jobs do; without it no export finishes.
- A sort by a changing value (such as balance) can skip or repeat rows while customers change; a stable order avoids it.
