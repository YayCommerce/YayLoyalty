---
item: R-30
title: Referral link and tier progress shortcodes and blocks
status: ready
lang: en
author: Trace Bui
created: 2026-12-04
---
# R-30 Referral link and tier progress shortcodes and blocks

<!-- yay:links -->
[R-30](../roadmap/v1.1.2.md#r-30-referral-link-and-tier-progress-shortcodes-and-blocks)
<!-- /yay:links -->

## In one line
Pro merchants can place a shopper's referral link and their VIP tier progress anywhere on the store with a shortcode or block, not only inside My Account.

## Problem
- The referral link with its Copy link button lives only in My Account › Referrals, and tier progress only in My Points and the launcher panel.
- Merchants who build a rewards page or turn off built-in spots can't show either one where they want.
- WP Swings ships a "User Level" block.

## What the user sees
1. In the block editor's YayLoyalty category, a Pro merchant finds two new blocks: Referral link and Tier progress. Each has a live preview. Each has the Show title and Title options the other placements have.
2. Or they add the matching Referral link or Tier progress shortcode, listed in the readme.
3. A signed-in shopper who has a My Account › Referrals tab sees their link and a Copy link button, as on that tab. Clicking it copies the link and shows "Copied".
4. A signed-in member sees their tier, its multiplier and progress to the next tier, the same card as at the top of My Points, without the all-tiers table.

## Rules and edge cases
- Referral link shows nothing when the referral program is off, to guests, and to customers with no Referrals tab.
- Tier progress shows nothing when tiers are off, to guests, and to customers with no tier.
- Both show nothing when the program is off or Pro has no active key.
- In Lite the shortcodes print nothing (never the raw shortcode text) and the blocks aren't offered.
- Both ignore the visibility switches, like every placement.
- Both blocks can be on the same page as the built-in tabs.

## Out of scope
- Elementor, Bricks and Divi widgets for these two.
- Sharing buttons for social networks.
- A referral link for guests.

## Done when
- [ ] A Pro merchant places the Referral link and Tier progress blocks and shortcodes on any page, and a signed-in eligible shopper sees their own link and tier.
- [ ] Copy link copies the shopper's link and shows "Copied".
- [ ] A guest, a customer with no Referrals tab, a store with the feature off, or Pro with no active key shows nothing.
- [ ] In Lite the shortcodes print nothing.

## Open questions
None

## For developers
- Referral link markup: `includes/Pro/Storefront/templates/account-referrals.php`; tier card: `templates/tier-summary.php` (used by `tier-progress.php`).
- Pro code attaches through filters only (hard rule 1). Shortcode names: `yayloyalty_referral_link`, `yayloyalty_tier_progress`. Options `title`, `show_title` as in R-28; copy button reuses the Referrals tab's script.
