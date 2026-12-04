---
item: R-27
title: Storefront display settings
status: ready
lang: en
author: Trace Bui
created: 2026-12-04
---
# R-27 Storefront display settings

<!-- yay:links -->
[R-27](../roadmap/sprint-3.md#r-27-storefront-display-settings)
<!-- /yay:links -->

## In one line
Merchants in Lite and Pro turn each YayLoyalty element on the storefront on or off from Design › Visibility. They can hide what they don't want, or replace it with their own placement.

## Problem
- Today a merchant can only switch off the product-page earning line and the thank-you points, and limit where the launcher shows (pages, mobile, roles).
- They can't turn the launcher off or keep the redeem card off the cart or checkout. They can't hide the new points notice or any part of My Account › My Points.
- A merchant who places our blocks or widgets on their own pages shows the same thing twice, and needs CSS to hide ours.
- Lite goes to WordPress.org next, where stores use every kind of theme. WPLoyalty and WP Swings both offer display controls. Requested by the product owner on 2026-12-04, for both editions.

## What the user sees
1. In YayLoyalty › Settings › Design › Visibility, switches are grouped by where they show:
2. Rewards launcher: "Show the rewards launcher" (new). When off, the existing Show on, Hide on mobile and Hide for roles fields are greyed out but kept.
3. Launcher panel: "Show new points notice" (new), the "You earned 40 new points." line at the top of the panel.
4. Product pages: "Show earning line on product pages" (moved here, unchanged).
5. Cart and checkout: "Show the redeem card on the cart page" and "Show the redeem card on the checkout page" (new), for classic and block cart and checkout.
6. Thank-you page: "Show points on the thank-you page" (moved here, unchanged).
7. My Account: "Show the My Points tab" (new). Under it, one switch per section: Your tier (Pro, with tiers on), Ways to earn, Ways to redeem, Claim an order, Points history. The points card always shows while the tab is on.
8. After Save changes, the storefront follows on the next page load.
9. Turning off both redeem card switches shows a warning under them: "Customers can't spend points at checkout unless you place a redeem card yourself." Saving is still allowed.
10. Turning off the My Points tab shows: "Customers lose their points history and the claim-an-order form. Placements you've added still show." Saving is still allowed.

## Rules and edge cases
- Every new switch defaults to on, so an upgraded store looks the same.
- Switches control only the built-in spots. A shortcode, block or page builder widget the merchant placed always shows, whatever the switches say.
- With the My Points tab off, its menu item is gone and its address redirects to the My Account dashboard.
- The launcher's own lists follow the launcher, not the My Points switches. With the launcher off, its new points notice is gone too.
- Hiding the redeem card keeps points already applied; the shopper can still remove them as a coupon.
- The Referrals tab keeps following the referral program's switch, and the program switch in General still hides everything.
- The redeem card switches affect only the card on the cart and checkout pages, not the launcher.
- Switching to Lite and back keeps every saved switch; Reset all Design settings turns them all back on.

## Out of scope
- Conditions per shopper (by tier, role or segment) for each element; only the launcher keeps its role setting.
- Moving elements to other positions on the page.

## Done when
- [ ] Each new switch, when off, removes its element: launcher, new points notice, redeem card on cart, redeem card on checkout, My Points tab, each My Points section.
- [ ] The redeem card switches work on both classic and block cart and checkout.
- [ ] A store upgraded from 1.1.0 shows the same storefront before anyone changes a switch.
- [ ] With the redeem card off on checkout, a redeem card block placed by the merchant on the checkout page still works.
- [ ] Turning off both redeem card switches, or the My Points tab, shows its warning and still saves.
- [ ] Opening the My Points address with the tab off lands on the My Account dashboard.
- [ ] Lite and Pro both show the switches; the Your tier switch appears only in Pro with tiers on, and is hidden otherwise.

## Open questions
None

## For developers
- The two existing switches keep their stored keys; only their place on screen moves. New switches read as on when nothing is stored, so no migration. Existing fields live in Design settings `visibility` (`DesignSchema.php`); keep every new field declared in both editions so a downgrade keeps it (hard rule 6).
- Admin: `DesignVisibilitySection.tsx`, copy in `design-settings.copy.ts`.
- Storefront spots: `Launcher.php`, `NewPointsNotice.php`, `ClassicCheckoutAdapter.php` (cart and checkout totals rows), `assets/storefront/redeem-blocks.js` (block cart and checkout), `AccountMyPoints.php` and `templates/account-rewards.php` (sections).
