---
id: BL-78
title: Do erased customers stay hidden in Customers unless Show erased customers is on
kind: decision
status: decided
from: R-41
affects: []
default: Yes: the list keeps working as it does today
decision: Yes, the list keeps working as it does today (the user, 2026-12-24)
created: 2026-12-24
settled: 2026-12-24
---
# BL-78 Do erased customers stay hidden in Customers unless Show erased customers is on

<!-- yay:links -->
[R-41](../roadmap/v1.1.2.md#r-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased-customers) · [R-41 brief](../briefs/R-41-the-daily-tier-job-gets-stuck-on-deleted-or-erased.md)
<!-- /yay:links -->

The brief says a deleted or erased customer "stays in the Customers list". Deleted customers do, but erased records are hidden unless the "Show erased customers" filter is on (`CustomerRepository::where_fragments()`).

Options: keep the list as it is (the default), or always list erased records. The user chose the default on 2026-12-24, without waiting for the product owner.
