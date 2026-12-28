---
id: BL-92
title: Repair a points balance that is already over 9 digits
kind: deferred
status: open
from: P-46
affects: []
default: No repair path; a balance in the billions needs several adjustments, a wrapped one can't be corrected in the admin
decision:
created: 2026-12-28
---
# BL-92 Repair a points balance that is already over 9 digits

<!-- yay:links -->
[P-46](../plans/adjust-points-and-grant-points-refuse-numbers-abov.md)
<!-- /yay:links -->

Before P-46 an amount of any length was saved, so undoing a mistake meant sending the opposite amount. That opposite amount is now refused as well, and Import balances has the same 9-digit limit.

- **Where it would go:** let `POST /customers/{id}/adjust` pass a larger amount when it brings the balance back towards zero, or add a "set the balance to" action. The first needs the check to see the balance and the raw number, since a value past 19 digits is already wrong after the cast.
- **Why it waited:** the R-56 brief refuses every amount over 9 digits, and no store is known to have such a balance.
