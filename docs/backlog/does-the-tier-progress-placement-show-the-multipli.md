---
id: BL-65
title: Does the Tier progress placement show the multiplier, which the My Points card lacks?
kind: decision
status: decided
from: R-30
affects: []
default: Show it in the placement when above 1x; My Points stays as it is
decision: Show the multiplier in the new placement only, when above 1x; My Points stays as it is (user, 2026-12-22)
created: 2026-12-22
settled: 2026-12-22
---
# BL-65 Does the Tier progress placement show the multiplier, which the My Points card lacks?

<!-- yay:links -->
[R-30](../roadmap/v1.1.2.md#r-30-referral-link-and-tier-progress-shortcodes-and-blocks) · [R-30 brief](../briefs/R-30-referral-link-and-tier-progress-shortcodes-and-blo.md)
<!-- /yay:links -->

The brief for R-30 asks for "their tier, its multiplier and progress, the same card as at the top of My Points". That card has no multiplier: it prints only in the All tiers table (`includes/Engine/Storefront/templates/account-tier.php:67`). Found in BS-18; the brief is the product owner's to settle.

- Show it only in the new placement (default).
- Show it on My Points and the launcher too, so the cards stay identical.
- Leave it out everywhere.
