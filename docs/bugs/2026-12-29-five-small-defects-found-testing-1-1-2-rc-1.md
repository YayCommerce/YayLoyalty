---
id: B-24
title: Five small defects found testing 1.1.2-rc.1
status: fixed
severity: medium
editions: [pro, lite]
found_in: 1.1.2-rc.1
fixed_in:
branch: fix/b-24-five-small-defects-found-testing-1-1-2-rc-1
pr: 374
created: 2026-12-29
---
# B-24 Five small defects found testing 1.1.2-rc.1

## Symptoms
1. A processing order is partly refunded: My Points still says "+222 points pending", though it awards 181 when completed.
2. Checkout block: the "Points & rewards" card touches the borders of the Order summary; the other rows are inset 16px.
3. Classic cart, narrow screen: a stray ":" sits before "Points & rewards".
4. Customers, bulk Adjust points: a submit that recounts 60 customers as 61 shows 61, while Before and After keep the total of the 60.
5. Tools, Import balances: 1234567890 is refused with "Points must be a whole number other than 0", which it is.

## Environment
1.1.2-rc.1 zips, WordPress 7.2, WooCommerce 11.3.1, PHP 8.2, HPOS, Twenty Twenty-Five.

## Repro steps
1. Order with two products, Processing, points pending. Refund one product. Open My Account, My Points.
2. Open the Checkout block with points to spend.
3. Open a page with `[woocommerce_cart]` at 390px.
4. Select all matching customers, open Adjust points, add a customer elsewhere, submit.
5. Import a CSV whose points are 1234567890.

## Root cause
1. `includes/Engine/Earning/Listeners/OrderReversalListener.php:50`: `on_order_refunded()` reverses redeemed and earned points and never touches the staged figure. `PendingPoints::stage()` is a no-op while one exists.
2. `assets/storefront/redeem.css:28`: the card has `padding: 0`, and WooCommerce pads its slot at the top and bottom only. WooCommerce insets the summary rows (`.wc-block-components-totals-item`) where it draws a box round them: on a wide page, and in the summary above Place Order.
3. WooCommerce prints `attr(data-title) ": "` before every cell of a responsive table; the card's cell has no title, so only the colon shows.
4. `apps/admin/src/pages/customers/customers-page.bulk-actions.ts:96`: the mismatch stores the new count only; the preview query that holds the outstanding points is not read again.
5. `includes/Controllers/ToolsImportRestController.php:161`: a number over 9 digits fails the same pattern as a non-number, so both get the reason `invalid_points`.

Confidence: high, each seen on the site and read in the code.

**Why now:** 1.1.2 QA was the first run with all of these on at once.
**Blast radius:** pending points of orders that are refunded, refunded in full, or have a refund deleted; the Cart block, which shows the same card; the classic checkout, which shows it in a table that isn't responsive.

## Fix options
1. (recommended) Stage the figure again after a refund or its deletion; inset the card in the checkout summary; drop the cell's `::before`; refetch the preview on a recount; give too-large numbers their own reason.

## Regression test proposal
- [integration] pending points follow a refund and its deletion, and a full refund leaves none.
- [integration] import preview names a number over the limit.
- [js] a recount reads the preview again.
- 2 and 3: none, CSS only; manual check at 1568px and 390px.

## Fix
1. `OrderListener` listens to a refund and its deletion after the reversal, and `PendingPoints::restage()` changes the figure in one step. A figure of 0 stays on the order, so a deleted refund raises it again; a paused program or licence leaves it alone.
2. `redeem.css` insets the card where WooCommerce insets the rows, and nowhere else.
3. `redeem.css` drops the generated title of the card's cell.
4. The bulk recount reads the preview again.
5. The import answers `points_too_large`, shown with the same text as Adjust points.

Verified: the partial refund, import and recount tests fail without the fix; the integration, unit and JS suites pass with it. On the rc.1 test site with the fix: pending 122, 81 after a refund, 122 after its deletion; the card at 390px (both summaries), 800px and 1150px, the Cart block, the classic cart at 390px and the classic checkout; a recount from 214 to 215 customers moved Before from 9,342 to 10,342; the CSV message.
