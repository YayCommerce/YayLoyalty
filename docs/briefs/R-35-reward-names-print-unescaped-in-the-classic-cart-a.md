---
item: R-35
title: Reward names print unescaped in the classic cart and checkout totals
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-35 Reward names print unescaped in the classic cart and checkout totals

<!-- yay:links -->
[R-35](../roadmap/v1.1.2.md#r-35-reward-names-print-unescaped-in-the-classic-cart-and-checkout-totals)
<!-- /yay:links -->

## In one line
A reward's name shows as plain text in the classic Cart and Checkout totals. A shop manager can no longer plant script that runs for every shopper and admin who uses that reward.

## Problem
- Anyone who may edit rewards (administrators, and shop managers by default) can type HTML into a reward's name. The classic Cart and Checkout totals print that name as it is. A script in it runs for every shopper and admin who applies the reward.
- A shop manager normally can't post script on the store, so this lets them act as an administrator.
- It hits the Lite points discount ("Name" on its editor) and every Pro reward ("Reward name").
- How we know: code review of v1.1.1, 2026-12-18. Not yet reproduced on a site.

## What the user sees
1. In YayCommerce › YayLoyalty › Rewards, a shop manager types a reward name holding a bold tag and an image tag with a script, and saves.
2. A shopper applies that reward on the classic Cart page.
3. The totals row reads the name as typed, with the angle brackets visible, and no script runs.
4. The same on the classic Checkout page, and for an administrator testing the reward.
5. A reward with a normal name, such as "10% off", looks exactly as before.

## Rules and edge cases
- The name is shown as text everywhere it appears to shoppers; the block Cart and Checkout and the redeem card already do this and stay the same.
- Names with ampersands, quotes or accented letters still show correctly, never as escape codes.
- Same in Lite and Pro, for every reward type.
- The rule holds whichever role saved the name, administrator included.
- Rewards already saved with HTML in their name show that HTML as visible text after the update; 1.1.2 does not rewrite stored names.

## Out of scope
- Cleaning or blocking HTML in the name field when it is saved.
- Campaign names: they are stored as typed too, but the review found no place that prints them unescaped.
- Removing the edit-rewards permission from shop managers.

## Done when
- [ ] A reward named with HTML shows as plain text in the classic cart and checkout totals, and no script runs, for every role that can edit rewards.
- [ ] A reward named Tom & Jerry's "deal" shows exactly that in the classic Cart totals.
- [ ] The Lite points discount, renamed with HTML, shows as plain text in the classic Cart totals.
- [ ] The block Cart and Checkout show the same names as before the fix.

## Open questions
- Should saving also strip HTML from reward and campaign names, as tier names already are? Leaning: yes for 1.1.2 if it is a small change, since names are never meant to hold markup; stored names stay as they are.

## For developers
- Cause: `CouponProvider::label()` and `display_label()` return `Reward::get_name()` raw to `woocommerce_cart_totals_coupon_label`, which WooCommerce echoes (`includes/Engine/Redemption/CouponProvider.php:110-126`).
- The name is saved with `trim()` only (`includes/Controllers/RewardRestController.php:162`, `:310`; schema `:505`). Campaigns: `CampaignRestController.php:164`.
- Fix hint: escape in `label()` with `esc_html()`; consider `sanitize_text_field` on save as tiers do.
