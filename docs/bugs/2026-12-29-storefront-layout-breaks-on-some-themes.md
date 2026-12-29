---
id: B-25
title: Storefront layout breaks on some themes
status: fixed
severity: medium
editions: [pro, lite]
found_in: 1.1.2-rc.1
fixed_in:
branch: fix/b-25-storefront-layout-breaks-on-some-themes
pr: 375
created: 2026-12-29
---
# B-25 Storefront layout breaks on some themes

## Symptoms
1. Brandy at 390px: My Points is 218px wider than the screen.
2. Elementor at 767px and below: about 300px of blank space under the Points balance widget.
3. Bricks: the Points balance element is only as wide as its button, with one word per line.
4. Divi: "Ways to earn" and "Ways to redeem" lose their right padding and gain 23px at the bottom.
5. Twenty Twenty-One: hints, the pending line and labels in My Account are 1.5 to 2 times too big, the launcher, Copy link and Claim points buttons take the theme's colours, sections gain 32px on top, and the order-received card loses its bottom padding.
6. Right-to-left languages: text, dividers and the current tier's marker stay on the left; a friend's email row is mirrored.
7. Bricks: the launcher button covers the builder's own panels.
8. Referrals on a phone: the Copy link text isn't centred in its full-width button.

## Environment
1.1.2-rc.1 zips, WordPress 7.2, WooCommerce 11.3.1, PHP 8.2; Brandy, Divi 4, Bricks, Twenty Twenty-One, Hello Elementor with Elementor. All were there in 1.1.1.

## Repro steps
1. Open My Account, My Points and Referrals at 390px on each theme.
2. Place the four loyalty elements with Elementor, Bricks and Divi.
3. Open Edit with Bricks on a page.

## Root cause
1. `assets/storefront/account/account-tier.css:166`: the tier table's `min-width: 560px` counts toward the width of its scrolling wrapper, and Brandy's content column is a flex item that grows to it.
2. and 3. `assets/storefront/account/points-card.css:14`: `container-type: inline-size` gives the card no width of its own. Elementor measures its widget at that width; Bricks shrinks the element to it.
4. `assets/storefront/account/rule-list-item.css:6`: Divi's `#left-area ul` has an id, so it beats 0,2,0.
5. WooCommerce's `twenty-twenty-one.css` sizes `.woocommerce-account .woocommerce-MyAccount-content p` at 0,2,1 and pads `.woocommerce section`; the theme colours `button:not(:hover):not(:active):not(.has-background)` at 0,3,1.
6. Physical `left` and `right` in the hand-written CSS; `dir="ltr"` on the whole email cell in `includes/Pro/Storefront/templates/account-referrals.php:109`.
7. `includes/Engine/Storefront/Launcher.php:124`: Bricks prints `wp_footer` in its builder window as well as in the page preview.
8. `assets/storefront/account/referral-link.css:41`: an inline-flex button at full width starts its text at the edge.

Confidence: high, each traced to the winning rule in the browser.

**Why now:** the first test of rc.1 across themes and builders.
**Blast radius:** every storefront surface on every theme: My Points, Referrals, the launcher, placements, the points card at checkout, the product line and the order-received card.

## Fix options
1. (recommended) Logical properties for direction; just enough specificity to beat each named theme; full width for the builders' elements.

## Regression test proposal
- none: CSS, and one check of a Bricks function. Manual check: the symptoms above at 390px and wide, compared with Twenty Twenty-Five.

## Fix
1. The tier table's wrapper has `contain: inline-size`, so the table scrolls inside it and never widens the page.
2. and 3. The loyalty elements are full width in Elementor (Points balance) and Bricks (all four), unless the merchant sets a width.
4. and 5. `account/theme-fixes.css` sets what Divi and Twenty Twenty-One override, on those two themes only, so a merchant's Custom CSS still wins on every other theme. Sections set their own padding everywhere.
6. Logical properties throughout, the points field at checkout included, a mirrored marker for the current tier, and `dir="ltr"` on the email only.
7. The launcher isn't printed in Bricks' builder window; the page preview still shows it.
8. The Copy link text is centred.

Verified on the rc.1 test site with the fix: My Points, Referrals, the placements page and a product page on Twenty Twenty-Five, Twenty Twenty-One, Divi, Brandy, Storefront and Bricks at 390px and 1100px, and My Points right-to-left, with no overflow; the order-received card and the checkout block; Elementor at 390, 700, 767 and 1100px; the Elementor, Divi and Bricks editors; Lite on three themes.
Divi still sets its own, tighter padding on table cells; nothing breaks, so it stays.
