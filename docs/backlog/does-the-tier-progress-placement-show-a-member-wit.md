---
id: BL-66
title: Does the Tier progress placement show a member with no tier yet their progress to the first tier?
kind: decision
status: decided
from: R-30
affects: []
default: Follow the brief: show nothing
decision: Show nothing to a member with no tier, as the brief says (user, 2026-12-22)
created: 2026-12-22
settled: 2026-12-22
---
# BL-66 Does the Tier progress placement show a member with no tier yet their progress to the first tier?

<!-- yay:links -->
[R-30](../roadmap/v1.1.2.md#r-30-referral-link-and-tier-progress-shortcodes-and-blocks) · [R-30 brief](../briefs/R-30-referral-link-and-tier-progress-shortcodes-and-blo.md)
<!-- /yay:links -->

The brief for R-30 says a customer with no tier sees nothing. My Points shows the same member "No tier yet" with progress to the first tier (`includes/Engine/Storefront/templates/tier-summary.php:27`). Found in BS-18; the brief is the product owner's to settle.

- Show nothing, as the brief says (default).
- Show "No tier yet" with progress, as My Points does. These members may gain the most from seeing it.
