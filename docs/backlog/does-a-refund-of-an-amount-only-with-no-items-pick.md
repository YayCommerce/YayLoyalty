---
id: BL-72
title: Does a refund of an amount only, with no items picked, lower the points of an order completed after it
kind: decision
status: decided
from: R-36
affects: []
default: Yes: the amount is spread over the whole order. After completion it still takes nothing back, as today
decision: Yes, before completion only: the amount is spread over the whole order (the user, 2026-12-23)
created: 2026-12-23
settled: 2026-12-23
---
# BL-72 Does a refund of an amount only, with no items picked, lower the points of an order completed after it

<!-- yay:links -->
[R-36](../roadmap/v1.1.2.md#r-36-refunds-made-before-an-order-completes-still-earn-points) · [R-36 brief](../briefs/R-36-refunds-made-before-an-order-completes-still-earn.md)
<!-- /yay:links -->

The brief says points follow every refund made before the award, "items and amounts alike". After completion, a refund with no items picked takes nothing back today unless it leaves nothing to refund (`Reversal::refund()`), and the brief keeps that out of scope. So the same $40 refund lowers the points before completion and not after it.

Options: count it before completion only (the default, as the brief reads), or ignore it in both cases. The user chose the default on 2026-12-23.
