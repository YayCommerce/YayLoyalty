---
id: BL-88
title: Deleting a refund restores only what that refund took
kind: deferred
status: open
from: P-43
affects: []
default: as in 1.1.1: when the last refund took points an earlier one hadn't, deleting the earlier one gives nothing back
decision:
created: 2026-12-25
---
# BL-88 Deleting a refund restores only what that refund took

<!-- yay:links -->
[P-43](../plans/a-refund-takes-back-points-by-what-the-award-count.md)
<!-- /yay:links -->

`Reversal::refund_deleted()` restores the rows keyed on the deleted refund. A refund that wrote no row restores nothing, though a later refund of the rest took every point. It happens after an amount-only refund, and after a product was exchanged and the new one refunded. Staff can correct the balance with Adjust points.

Work left: after a refund is deleted, work out what the remaining refunds owe (`Reversal::bases()`, `ClawbackMath::owed()`) and restore the difference, in `includes/Engine/Earning/Reversal.php`.

Why it waited: 1.1.1 does the same after an amount-only refund, and it needs a change to how restores are keyed in the ledger.
