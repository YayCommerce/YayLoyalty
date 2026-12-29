---
id: BL-99
title: YayMatik template Thanks for your review, after Points earned can hand over per source
kind: deferred
status: dropped
from: P-14
affects: []
default: 
decision: Covered by the Points earned for an action template (BS-45): an if/else on trigger.source with a review branch
created: 2026-12-25
settled: 2026-12-25
---
# BL-99 YayMatik template Thanks for your review, after Points earned can hand over per source

<!-- yay:links -->
[P-14](../plans/yaymatik-upgrade-points-expiring-email.md)
<!-- /yay:links -->

## The work
A YayMatik template "Thanks for your review": trigger `yayloyalty_points_earned`, condition `trigger.source` = Review, then `send_email` to the customer (thanks, `{{ trigger.points }}`, balance, shop button). It came up in the YayMatik triggers and templates brainstorm (BS-45, planned), which adds the `source` fact it needs. It goes in `includes/Integrations/YayMatik/Declarations.php` beside the other templates.

## Why it waits
- The WooCommerce "Points earned" email already goes out for review points. With the template active, the customer gets two emails.
- A merchant can't switch that email off for reviews only. It covers every earn source.
- The fix is the P-14 hand-over for "Points earned" (P-14 D3), but per source: a workflow on `source = Review` replaces the email for review points only. That needs a feature per source, or a guard that reads the ledger row's source, and P-14 D3 left "Points earned" to its own decision.

## Done when
"Points earned" can be handed over for review points alone, and the template ships with a draft that emails every customer who earned for a review.
