---
id: BL-97
title: Stop checkout when the points rate changes after the page is drawn
kind: deferred
status: planned:P-56
from: P-56
affects: []
default: 
decision:
created: 2026-12-28
settled: 2026-12-28
---
# BL-97 Stop checkout when the points rate changes after the page is drawn

<!-- yay:links -->
[P-56](../plans/stop-checkout-when-the-points-discount-changed-and.md)
<!-- /yay:links -->

P-56 stops a checkout once when the number of points differs from the points the page showed. When a merchant changes the points rate while a shopper is on the checkout page, the points stay the same but their value changes, so the order is placed at the new discount without a notice. When the points change too, the notice prices the old points at the new rate.

**Where it would go:** `RedemptionService::refuse_checkout()`, the classic hidden field and the block's `shown_points`: send the value and its currency beside the points, and compare the value only when the currency is the same.

**Why it waited:** it takes a rate change within the minutes a page is open, and WooCommerce doesn't stop for a changed product price either. Comparing money without the currency could stop every order of a store whose checkout runs in another currency than the page.
