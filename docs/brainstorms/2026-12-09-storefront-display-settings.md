---
id: BS-14
title: Storefront display settings
status: decided
from: R-27
decision: One flag per built-in spot in the Design option
picture: confirmed 2026-12-09
created: 2026-12-09
---
# BS-14 Storefront display settings

<!-- yay:links -->
[R-27](../roadmap/v1.1.1.md#r-27-storefront-display-settings) · [R-27 brief](../briefs/R-27-storefront-display-settings.md)
<!-- /yay:links -->

## Problem
Merchants in Lite and Pro can switch off only the product-page earning line and the thank-you points (`includes/Helpers/DesignSchema.php:22-29`). The launcher, the new points notice, the redeem card on cart and checkout, and My Account › My Points and its sections always show. A merchant who places our shortcodes, blocks or widgets shows the same thing twice and needs CSS to hide ours. The brief R-27 (ready) binds what customers see.

What I checked in the code:
- The brief says merchants place a "redeem card block" on the checkout page, but no redeem card Gutenberg block exists. The card is placed with the `[yayloyalty_redeem]` shortcode, the `yayloyalty_redeem_card` action or the Elementor/Bricks/Divi widgets (`includes/Engine/Storefront/RedeemCard.php:63-64`, `includes/Integrations/PageBuilders/PlacementWidgets.php:27`). Answer (developer, 2026-12-09): add the block in this work.
- A placed card on the Cart or Checkout block doesn't refresh the block's totals. `redeem.js` uses the Store API transport only inside its own slot (`assets/storefront/redeem.js:243-248`), and `refreshTotals()` knows only the classic forms (`assets/storefront/redeem.js:208-219`). Answer (developer, 2026-12-09): fix it in this work.
- Email buttons ("View your points", "View points history") link to My Points (`includes/Engine/Emails/LoyaltyEmail.php:237`, `PointsExpiredEmail.php:65`, `PointsAdjustedEmail.php:82`). With the tab off they follow the redirect to the dashboard. No product owner decision is needed (developer, 2026-12-09).
- The launcher's "View all" link and its tier link point into My Points (`templates/recent-activity.php:25`, `templates/tier-progress.php:15`).

## Picture
Rests on: brief R-27 (ready). As the brief says: steps 1–10, all 8 rules, all 7 done-when.
Checked: 24 statements against the code, 2 differ (both settled by the developer below)
Adds: with the My Points tab off, the launcher hides its "View all" history link and its tier link. The same happens when only Points history or Your tier is off.
Adds: with Ways to earn off and nothing to redeem, My Points shows no "no ways" placeholder for the hidden section. The placeholder only stands in for sections that are on.
Adds: a new "Redeem card" block in the YayLoyalty block category, next to Points balance, Ways to earn and Ways to redeem. It draws the same card as the shortcode and always shows, whatever the switches say.
Adds: a placed card (block, shortcode or widget) on the Cart or Checkout block applies points and the block's totals update. With the redeem card off there, its script still loads and draws no card of its own.
Data: 7 new on/off fields (8 with Your tier) in the Design option's `visibility` group, all on by default. No migration, kept in Lite, turned back on by Reset.
Email buttons keep linking to My Points; with the tab off the redirect lands on the dashboard.
⚠️ Turning a switch off only removes the element. Its URLs (claim-order POST, history CSV) stay as they are.

## Direction
**A. One flag per built-in spot in the Design option.** Size **L**.
- `DesignSchema` gets the new bool fields in `visibility`, default true and declared in both editions: launcher, new points notice, redeem card on cart, on checkout, My Points tab, and one per section. `DesignHelper::surface_enabled()` (`includes/Helpers/DesignHelper.php:30`) is the one check every built-in spot calls, as `ProductEarnMessage.php:122` and `ThankYouPoints.php:70` do today.
- Launcher: `Launcher::should_render()` checks the launcher switch. `Launcher::view()` leaves out `new_points` when the notice is off, and leaves out `history_url` / `tier_url` when the tab or that section is off.
- Redeem card, classic: `ClassicCheckoutAdapter::render_row()` checks the cart or checkout switch. `RedeemCard::enqueue_on_cart_pages()` skips its assets when the switch for that page is off (a placement enqueues its own).
- Redeem card, blocks: `StoreApiAdapter::enqueue()` still loads `redeem-blocks.js` and passes a `show` flag, so the slot fill draws nothing when off but the transport stays. `redeem.js` uses the transport for any card on a page with the Cart or Checkout block, and stops limiting it to the slot.
- New `yayloyalty/redeem-card` block under `includes/Engine/Storefront/blocks/`, registered in `Placements::register_blocks()` with a render callback that prints `RedeemCard`'s markup and enqueues its assets.
- My Account: `AccountMyPoints::add_menu_item()` and `render()` check the tab switch. A `template_redirect` sends the endpoint to the dashboard when it's off, ahead of `AccountHistoryCsv::maybe_send`. `account-rewards.php` checks each section's flag.
- Admin: `DesignVisibilitySection.tsx` regroups the switches as the brief's steps 1–10, greys the launcher's fields while it's off, and shows the two warnings. Your tier shows only when `IS_PRO_BUILD` is true and tiers are on.

**Why this one:** the brief puts it in Design › Visibility, and the Design option already gives defaults-on, Lite round-trips and Reset. Placements stay untouched because they never call `surface_enabled()`.

**What would change my mind:** "off" meaning off everywhere, placements included. That contradicts the brief's rule.

## Discarded
- B. A separate "storefront display" option outside Design: the brief puts it in Design › Visibility, and Reset and the Lite round-trip come free in the Design option.
- C. Hide with CSS: assets still load, the redirect can't be done this way, and screen readers still reach the hidden elements.

## Risks and edge cases
- Upgrades: a stored design without the new keys merges over defaults (`DesignHelper::merge_over`), so every switch reads on. No migration is needed.
- Block checkout: the slot fill must still register (and keep the transport) when the card is hidden. Otherwise a placed card on the Checkout block can't apply points.
- Applied points with the card hidden: the coupon stays in totals and is removable on classic and blocks.
- The My Points redirect must not loop and must run before the history CSV handler on the same URL. The rewrite endpoint stays registered so the redirect can catch it.
- Lite: the Your tier switch is stored in both editions but only drawn in Pro with tiers on. Rule 2 of CLAUDE.md applies to the SPA field.
- Page caches: switch changes reach shoppers on the next uncached load, the same as the existing two switches.

## Open questions
None
