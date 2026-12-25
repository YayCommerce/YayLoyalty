---
id: BL-81
title: Read the order again before an award stores its order meta
kind: deferred
status: open
from: P-37
affects: []
default: mark_awarded() writes from the order the request already loaded
decision:
created: 2026-12-24
---

# Read the order again before an award stores its order meta

<!-- yay:links -->
[P-37](../plans/a-partial-refund-during-the-hold-keeps-the-referra.md)
<!-- /yay:links -->

`PendingPoints::mark_awarded()` writes `_yayloyalty_points_earned` and `_yayloyalty_counted_refunds` from the order `wc_get_order()` gives it, and doesn't drop the order from the cache after the commit. With a persistent object cache, an award running at the same time as another write on that order could lose one of them. `record_counted_refunds()` (P-37) and `change()` (P-36) already read the order again and drop it after the commit.

It was like this before P-37. The method runs for every purchase award, so change it in its own branch.
