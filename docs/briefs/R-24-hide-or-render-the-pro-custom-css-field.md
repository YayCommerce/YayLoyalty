---
item: R-24
title: Apply the Pro custom CSS safely on the storefront
status: ready
lang: en
author: Trace Bui
created: 2026-12-04
---
# R-24 Apply the Pro custom CSS safely on the storefront

<!-- yay:links -->
[R-24](../roadmap/v1.1.1.md#r-24-apply-the-pro-custom-css-safely-on-the-storefront)
<!-- /yay:links -->

## In one line
The Custom CSS box Pro already shows under Design starts working. What a merchant types there styles YayLoyalty on the storefront, and it can't load content from other sites.

## Problem
- Pro merchants see YayLoyalty › Settings › Design › Custom CSS today, can type and save, and the box itself says "Saved, not yet applied to the storefront".
- Pro is sold with launcher styling, so this is a feature merchants pay for that does nothing.
- It was held back on purpose: CSS can leak page data to another site. For example, a rule can load an outside image only when a field holds a certain value. Raised in the 1.1.1 review of 2026-12-04.

## What the user sees
1. A Pro merchant opens YayLoyalty › Settings › Design and scrolls to Custom CSS.
2. The help text now says the CSS applies to the rewards launcher and the other YayLoyalty elements on the storefront.
3. They type CSS, for example a rule that moves the launcher higher on the page, and click Save changes.
4. The CSS reaches every YayLoyalty element on the storefront: the launcher and its panel, the My Points and Referrals tabs, and the redeem card. Placed shortcodes, blocks and widgets get it too.
5. If the CSS loads something from another site, Save keeps the rest and saves the cleaned CSS. A notice under the box lists each removed line, until the page is reloaded.
6. Lite merchants still see the Pro upsell card in place of the box.

## Rules and edge cases
- The CSS loads on every page where any YayLoyalty element shows, the launcher included, and on no other page. Merchants may write any selector; we don't limit it to YayLoyalty.
- Removed on save: every import of another stylesheet, and every declaration that points at a file (image, font) on another domain. Files on the store's own domain, relative paths and inline images stay. Everything else is kept as typed.
- Text that would close the style tag is removed on save, so the CSS can't add HTML to the page.
- An empty box adds nothing to the page.
- CSS saved before 1.1.1 is cleaned the same way before it is printed, so it applies after upgrade without saving again.
- Downgrading to Lite keeps the saved CSS but doesn't apply it; upgrading back applies it again.
- Pro with no active licence key applies nothing, like the rest of the storefront.

## Out of scope
- CSS for the admin screens or YayLoyalty emails.
- A live preview of the CSS in the admin.
- Separate CSS boxes per page or per element.

## Done when
- [ ] CSS saved in Design › Custom CSS changes how the launcher and a placed redeem card look on the storefront, on a classic theme and on a block theme.
- [ ] The help text no longer says the CSS isn't applied.
- [ ] Saving CSS that imports a stylesheet or points at a file on another site keeps the other rules, removes those, and lists what was removed.
- [ ] A page with no YayLoyalty element loads none of the CSS.
- [ ] Lite shows the upsell card, and a downgrade keeps the saved CSS for a later upgrade.
- [ ] Pro with no active licence key prints none of the CSS.

## Open questions
None

## For developers
- The field is already stored in Design settings (`custom_css.custom_css` in `DesignSchema.php`, with a `TODO(custom-css)` to remove when this ships).
- Admin: `apps/admin/src/pro/design/DesignCustomCssSection.tsx`, copy `CUSTOM_CSS_FIELD_DESCRIPTION` in `design-settings.copy.ts`.
- Example the merchant might type: `.yayloyalty-launcher { bottom: 96px; }`. Remove `@import` and any `url(…)` that isn't `data:` or same-origin.
- Drop the whole declaration, not the rule block. Match `</style` case-insensitively. Handle CSS escapes and comments when finding `url(` and `@import`.
