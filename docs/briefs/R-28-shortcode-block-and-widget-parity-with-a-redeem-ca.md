---
item: R-28
title: Shortcode, block and widget parity with a redeem card block
status: ready
lang: en
author: Trace Bui
created: 2026-12-04
---
# R-28 Shortcode, block and widget parity with a redeem card block

<!-- yay:links -->
[R-28](../roadmap/sprint-4.md#r-28-shortcode-block-and-widget-parity-with-a-redeem-card-block)
<!-- /yay:links -->

## In one line
A placement is a YayLoyalty element the merchant puts on a page themselves. Each works the same everywhere: as a shortcode, a WordPress block, or an Elementor, Bricks or Divi widget, with the same options and the same result.

## Problem
- The redeem card has a shortcode and Elementor, Bricks and Divi widgets, but no WordPress block, so block-theme stores can't place it without a shortcode block.
- No placement takes any options today: shortcodes take no attributes, blocks have no settings, and the widgets have no controls. A merchant can't change or hide a heading.
- Once merchants can switch off built-in spots in 1.1.1, placements become the main way to position YayLoyalty. Requested by the product owner on 2026-12-04.

## What the user sees
1. In the block editor, the YayLoyalty category now lists four blocks: Points balance, Ways to earn, Ways to redeem and Redeem card (new).
2. Selecting any of them shows two options: "Show title" (on) and "Title" (empty uses the heading each shows today).
3. The editor shows a live preview, as the three existing blocks do today.
4. The same two options appear as controls on the Elementor, Bricks and Divi widgets, and as two attributes on every shortcode (a title text and a show-title yes/no).
5. A merchant who places the redeem card block on the cart or checkout page sees the same card as the built-in one, and applying points works there.
6. The YayLoyalty readme lists every shortcode with its attributes.

## Rules and edge cases
- The same placement with the same options renders the same markup in a shortcode, a block and each builder widget.
- With no options set, every placement renders exactly as it does today, so existing pages don't change.
- An unknown or misspelled attribute is ignored, never printed.
- Placements show nothing when the program is off or Pro has no active key, and guests see what they see today.
- Options apply only to placed elements, never to the built-in card on cart and checkout.
- A placed redeem card on a page without cart items shows nothing. Two redeem cards on one page show the same state, and applying 100 points in either gives one 100-point discount.
- Placements ignore the new visibility switches: a placed element always shows.
- Lite gets all four placements and both options.

## Out of scope
- New placements: the referral link and tier progress come in 1.1.2.
- Style options (colours, spacing) in blocks or widgets; Custom CSS covers styling in Pro.
- Widgets for Elementor 4's new widget system.

## Done when
- [ ] A Redeem card block exists in the editor with a preview, and applying points through it on the cart and checkout pages works.
- [ ] Each of the four placements offers Show title and Title as a shortcode, a block and an Elementor, Bricks and Divi widget. They change the output the same way in all five.
- [ ] A page built before 1.1.1 with any placement looks the same after upgrade.
- [ ] With two redeem cards on one page, applying 100 points gives one 100-point discount and both cards show it.
- [ ] The readme lists all four shortcodes with their attributes.

## Open questions
None

## For developers
- Shortcodes and blocks: `includes/Engine/Storefront/Placements.php`, blocks in `includes/Engine/Storefront/blocks/`; the redeem card shortcode is in `RedeemCard.php`.
- Widgets: `includes/Integrations/PageBuilders/{Elementor,Bricks,Divi}/`; `PlacementWidget.php` notes "the shortcodes take no attributes", which this changes.
- A Bricks licence for checking is still an open question (BL-2). Elementor 4 widgets: BL-3. Related: R-27 switches, R-30 placements.
- Shortcodes: `yayloyalty_balance`, `yayloyalty_ways_to_earn`, `yayloyalty_ways_to_redeem`, `yayloyalty_redeem`. Attributes `title`, `show_title` (`yes`/`no`) (e.g. `[yayloyalty_ways_to_earn title="How to earn" show_title="yes"]`).
