---
id: BL-77
title: Does the tier review fix also cover ended manual tiers in Lifetime mode
kind: decision
status: decided
from: R-41
affects: []
default: Yes: an ended manual tier on a deleted or erased customer is cleared in every mode; the rest of Lifetime stays the same
decision: Yes, an ended manual tier on a gone customer is cleared in every mode; the rest of Lifetime stays the same (the user, 2026-12-24)
created: 2026-12-24
settled: 2026-12-24
---
# BL-77 Does the tier review fix also cover ended manual tiers in Lifetime mode

<!-- yay:links -->
[R-41](../roadmap/v1.1.2.md#r-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased-customers) · [R-41 brief](../briefs/R-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased.md)
<!-- /yay:links -->

The brief leaves Lifetime unchanged, but the manual tier step of `TierRunner::run()` runs in every mode, so 100 ended manual tiers on gone customers cause the same endless loop there.

Options: fix it in every mode (the default), or leave Lifetime as in 1.1.1, loop included. The user chose the default on 2026-12-24, without waiting for the product owner.
