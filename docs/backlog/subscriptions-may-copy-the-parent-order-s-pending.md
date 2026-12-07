---
id: BL-51
title: Subscriptions may copy the parent order's pending/earned points meta onto renewals
kind: deferred
status: open
from: P-16
affects: []
default: Unchanged; check on a real WooCommerce Subscriptions site and, if so, drop _yayloyalty_points_pending, _yayloyalty_points_earned and _yayloyalty_campaign_id from wc_subscriptions_*_data as OrderTierSnapshot::without_snapshot() does
decision:
created: 2026-12-07
---
# BL-51 Subscriptions may copy the parent order's pending/earned points meta onto renewals

<!-- yay:links -->
[P-16](../plans/feature-harmony-tier-and-renewal-awards.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm BL-51.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
