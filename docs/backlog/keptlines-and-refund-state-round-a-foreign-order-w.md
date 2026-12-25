---
id: BL-87
title: KeptLines and refund_state round a foreign order with the store's decimals
kind: deferred
status: open
from: P-43
affects: []
default: as in 1.1.1: only a store whose currency has fewer decimals than the order's is affected
decision:
created: 2026-12-25
---
# BL-87 KeptLines and refund_state round a foreign order with the store's decimals

<!-- yay:links -->
[P-43](../plans/a-refund-takes-back-points-by-what-the-award-count.md)
<!-- /yay:links -->

In a store whose currency has no decimals (JPY, VND), an order in USD can be read in whole dollars. `Reversal::refund_state()` calls it fully refunded once less than 0.50 is left, and `KeptLines::after()` treats up to 1.00 a line between a refund's amount and its lines as rounding. Both round with `wc_get_price_decimals()`, the store's own setting.

Work left: use the order's decimals in both, as `Reversal::decimals()` does (`includes/Engine/Earning/Reversal.php`, `KeptLines.php`). `refund_state()` follows WooCommerce's own remaining amount on purpose, so check what WooCommerce shows for such an order first.

Why it waited: 1.1.1 behaves the same, and P-43 is about what an award counted.
