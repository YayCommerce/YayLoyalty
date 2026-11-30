---
item: R-22
title: Elementor 4 atomic widgets for the loyalty placements
status: draft
lang: en
author: Trace Bui
created: 2026-11-30
---
# R-22 Elementor 4 atomic widgets for the loyalty placements

## In one line
Merchants using Elementor 4's new editor can add the four YayLoyalty elements: Points balance, Ways to earn, Ways to redeem and Redeem card. Each shows exactly what its shortcode shows.

## Problem
- The Elementor elements we ship today are classic Elementor widgets.
- Elementor 4 adds a new editor whose elements are built differently ("atomic" elements), and it doesn't offer our classic widgets there.
- A merchant on that editor has to fall back to a Shortcode element and type the code, which few know.
- This was left out when the page builder elements were built, and logged for later.

## What the user sees
1. On a site with Elementor 4 and its new editor turned on (Elementor's own switch), the merchant edits a page with Elementor.
2. The elements panel shows a "YayLoyalty" group with "Points balance", "Ways to earn", "Ways to redeem" and "Redeem card".
3. They drag "Ways to earn" onto the page. The editor preview shows the store's ways to earn, as the shortcode would.
4. Where an element has nothing to show in the preview, it shows the same placeholder the classic widgets show: its title and a one-line hint.
5. On the live page, each element prints exactly what its shortcode prints, for guests and signed-in customers.
6. Other path: on Elementor 3, or Elementor 4 with the new editor off, the merchant sees the classic widgets as today.

## Rules and edge cases
- Each new element shows its shortcode's output and nothing more. The loyalty design settings style it, as with the shortcodes.
- The elements offer no content settings of their own, matching the classic widgets. Elementor's own spacing and layout controls still apply.
- Pages built with the classic widgets keep working on Elementor 4, untouched.
- When the loyalty programme is paused or a placement is turned off, the element shows on the live page whatever the shortcode shows (usually nothing).
- Lite and Pro both offer the elements, as with the classic widgets.
- Without Elementor, or with Elementor below 4, nothing new loads.

## Out of scope
- Divi 5 and Bricks changes.
- Converting pages from classic widgets to the new elements.
- New placements beyond the four.

## Done when
- [ ] In Elementor 4's new editor, the elements panel lists the four YayLoyalty elements in a "YayLoyalty" group.
- [ ] Each one added to a page renders on the live page exactly as its shortcode does, for a guest and for a signed-in customer.
- [ ] In the editor preview, an element with nothing to show displays its placeholder with title and hint.
- [ ] On an Elementor 3 site, the classic widgets show and work as today, and no new elements appear.
- [ ] A page built with the classic widgets before the upgrade still renders after it.

## Open questions
- Does Elementor 4's new editor really hide classic widgets? When the page builder elements were planned, it still ran them. Leaning: confirm on the current Elementor 4 release first (this machine has 4.2.4). If they still show and work, the item becomes a tested note in the integration docs that the classic widgets work there.
- Should the new elements offer style controls (colours, fonts) in Elementor? Leaning: no; the loyalty design settings stay the one place to style them.
- Which Elementor 4 version is the minimum? Leaning: the current stable release when work starts, recorded in the integration notes.

## For developers
- Settles BL-3 (deferred from P-2).
- Every element prints through the shared placement output, which already handles the preview placeholder.
- A partner class may be named only inside the partner's own hooks; loading an adapter without Elementor active is fatal.
