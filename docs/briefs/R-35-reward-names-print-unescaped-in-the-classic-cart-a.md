---
item: R-35
title: Reward names print unescaped in the classic cart and checkout totals
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-35 Reward names print unescaped in the classic cart and checkout totals

<!-- yay:links -->
[R-35](../roadmap/v1.1.2.md#r-35-reward-names-print-unescaped-in-the-classic-cart-and-checkout-totals)
<!-- /yay:links -->

## In one line
Reward and campaign names are saved as plain text, and reward names always print as text in the classic Cart and Checkout totals. A shop manager can no longer plant script there.

## Problem
- Anyone who may edit rewards (administrators, and shop managers by default) can type HTML into a reward's name. The classic Cart and Checkout totals print that name as it is. A script in it runs for every shopper and admin who applies the reward.
- A shop manager normally can't post script on the store, so this lets them act as an administrator.
- It hits the Lite points discount ("Name" on its editor) and every Pro reward ("Reward name"). Campaign names are stored as typed too.
- How others do it: WPLoyalty cleans reward and campaign names to plain text on save and allows HTML only in descriptions; WP Swings cleans level names; YayLoyalty already cleans tier names.
- How we know: code review of v1.1.1, 2026-12-18. Not yet reproduced on a site.

## What the user sees
1. In YayCommerce › YayLoyalty › Rewards, a shop manager types a reward name holding a bold tag and an image tag with a script, and saves.
2. The saved name keeps only its words; the tags are gone.
3. A shopper applies that reward on the classic Cart page: the totals row shows the plain name and no script runs.
4. The same on the classic Checkout page, and for an administrator testing the reward.
5. A campaign name typed with tags is saved the same way, as plain text.
6. A reward with a normal name, such as "10% off", looks exactly as before.

## Rules and edge cases
- Reward and campaign names are cleaned to plain text when saved, the same way tier names already are.
- The name is also always shown as text where it is printed, so nothing in a name can run as script.
- The block Cart and Checkout and the redeem card already show it as text and stay the same.
- Names with ampersands, quotes or accented letters are kept and still show correctly, never as escape codes.
- Same in Lite and Pro, for every reward type.
- The rule holds whichever role saved the name, administrator included.
- Reward and campaign descriptions are not changed.

## Out of scope
- Removing the edit-rewards permission from shop managers.
- Cleaning reward or campaign descriptions.

## Done when
- [ ] Reward and campaign names are saved as plain text, and a reward name shows as plain text in the classic cart and checkout totals with no script running, for every role that can edit rewards.
- [ ] A reward named Tom & Jerry's "deal" is saved and shows exactly that in the classic Cart totals.
- [ ] The Lite points discount, renamed with HTML, is saved and shown as plain text in the classic Cart totals.
- [ ] A campaign named with HTML is saved as plain text.
- [ ] The block Cart and Checkout show the same names as before the fix.

## Open questions
- None.

## For developers
- Cause: `CouponProvider::label()` and `display_label()` return `Reward::get_name()` raw to `woocommerce_cart_totals_coupon_label`, which WooCommerce echoes (`includes/Engine/Redemption/CouponProvider.php:110-126`).
- The name is saved with `trim()` only (`includes/Controllers/RewardRestController.php:162`, `:310`; schema `:505`). Campaigns: `CampaignRestController.php:164`.
- Fix: `sanitize_text_field` on save for reward and campaign names (as tiers do), and `esc_html()` in `label()` / `display_label()`.
