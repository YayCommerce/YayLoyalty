---
id: BL-90
title: A refund before the award plus a later price edit skews the next refund's share
kind: deferred
status: open
from: P-43
affects: []
default: the refund still takes points, but too many or too few; staff can correct them with Adjust points
decision:
created: 2026-12-25
---
# BL-90 A refund before the award plus a later price edit skews the next refund's share

<!-- yay:links -->
[P-43](../plans/a-refund-takes-back-points-by-what-the-award-count.md)
<!-- /yay:links -->

Found in review of P-43, by reading; not reproduced. Each needs a refund made before the points were awarded, then an edit of the order, then another refund:
- That first refund is deleted and another line is repriced: the price rise counts as money given back. A $100 and B $50, $20 of A refunded before the award, B raised to $100: refunding all of B takes 30 points, not 50.
- After a second refund of the same line, an ERP sets the line to $0: the second refund's share is worked out from more than the line was worth.
- The first refund was an amount without lines and a product is added after the award: the amount is spread over a larger order, so the other lines look repriced.

Work left: store in the award's record what each line's total was, and on each refund what was left of the line, then use those in `Reversal::bases()` (`includes/Engine/Earning/Reversal.php`) instead of `KeptLines::after()` on the order as it is now.

Why it waited: three rare steps in a row, on a plugin with few users.
