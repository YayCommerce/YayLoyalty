---
id: BL-76
title: When does a deleted or erased customer lose their tier
kind: decision
status: decided
from: R-41
affects: []
default: When their hold or manual tier ends, not at the first review after the deletion
decision: When their hold or manual tier ends, not at the first review after the deletion (the user, 2026-12-24)
created: 2026-12-24
settled: 2026-12-24
---
# BL-76 When does a deleted or erased customer lose their tier

<!-- yay:links -->
[R-41](../roadmap/v1.1.2.md#r-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased-customers) · [R-41 brief](../briefs/R-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased.md)
<!-- /yay:links -->

The brief's step 2 reads as "at the next daily review", while its rules and Done when speak of customers "whose hold ended". A customer deleted today with a hold until June would keep the tier on record until June under the default.

Options: clear when the hold or manual tier ends (the default), or clear every gone customer at the next review. The user chose the default on 2026-12-24, without waiting for the product owner.
