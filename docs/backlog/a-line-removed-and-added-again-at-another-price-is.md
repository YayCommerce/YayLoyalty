---
id: BL-89
title: A line removed and added again at another price is refunded by amount
kind: deferred
status: open
from: P-43
affects: []
default: the refunded amount counts as it is, up to what the line was scored on; a line repriced in place takes its share
decision:
created: 2026-12-25
---
# BL-89 A line removed and added again at another price is refunded by amount

<!-- yay:links -->
[P-43](../plans/a-refund-takes-back-points-by-what-the-award-count.md)
<!-- /yay:links -->

A $50 line that earned 50 points is removed after the award and the same product is added again at another price. Refunding half of a new $100 line takes all 50 points, not 25. Refunding all of a new $25 line takes 25, not 50, unless no product is left on the order.

Work left: in `Reversal::bases()` (`includes/Engine/Earning/Reversal.php`), share by what the product's new lines are worth now. A refund made before the line was removed may already be in the new price, so that case needs a rule first (`test_a_refunded_line_put_back_at_what_is_left_is_not_taken_twice`).

Why it waited: it needs a line removed, added again and repriced, all after the award, and the order doesn't say which of the two readings is right.
