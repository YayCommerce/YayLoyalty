---
id: BL-17
title: Block checkout sign-up discount lowers the order total after an express wallet authorised the full amount
kind: decision
status: decided
from: P-6
affects: []
default: The referral coupon is added in woocommerce_store_api_checkout_order_processed, before payment; the customer pays the lower total, as classic checkout already does
decision: Accepted as it works today, not tested with a real wallet (product owner, 2026-12-15)
created: 2026-11-19
settled: 2026-12-15
---
# BL-17 Block checkout sign-up discount lowers the order total after an express wallet authorised the full amount

<!-- yay:links -->
[P-6](../plans/my-account-referrals-tab-and-ways-to-earn-row.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-17.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
