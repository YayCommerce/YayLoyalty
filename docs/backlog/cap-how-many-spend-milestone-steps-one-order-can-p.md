---
id: BL-46
title: Cap how many spend milestone steps one order can pay?
kind: decision
status: decided
from: P-13
affects: []
default: No cap; spend_amount min 0.01, so a tiny step with Repeat writes one row, note and email per step crossed
decision: Cap at 100 steps of one campaign per order (MilestoneSteps::MAX_PER_ORDER); steps past the cap are not paid. Chosen by the user before the P-13 PR.
created: 2026-12-04
settled: 2026-12-04
---
# BL-46 Cap how many spend milestone steps one order can pay?

<!-- yay:links -->
[P-13](../plans/milestone-campaigns-pay-first-order-order-count-sp.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-46.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->

Measured before the P-13 PR (e2e site, WP-CLI): with `spend_amount` 1 and Repeat on, a $500 order wrote 500 milestone rows in 6 s and a $1,500 order 1,500 rows in 19 s, about 13 ms a row. A $5,000 order would pass PHP's usual 30 s limit when it completes. Options: cap steps per order (e.g. 100), raise the minimum `spend_amount`, or leave it to the merchant. Left open on 2026-12-04.
