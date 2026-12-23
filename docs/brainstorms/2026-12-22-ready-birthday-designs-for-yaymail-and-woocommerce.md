---
id: BS-19
title: Ready birthday designs for YayMail and WooCommerce
status: decided
from: R-31
decision: Stock YayMail elements, with YayLoyalty shortcodes for the gaps
picture: confirmed 2026-12-22
mockup:
created: 2026-12-22
---
# BS-19 Ready birthday designs for YayMail and WooCommerce

<!-- yay:links -->
[R-31](../roadmap/v1.1.2.md#r-31-pre-designed-birthday-points-email-in-the-yaymail-template-library) · [R-31 brief](../briefs/R-31-pre-designed-birthday-points-email-in-the-yaymail.md)
<!-- /yay:links -->

## Problem
The Pro Birthday points email opens in YayMail as four plain paragraphs, and WooCommerce sends it just as plain without YayMail. The product owner wants it to start from a ready design, with 7 Figma designs to choose from. The R-31 brief is ready and settles the behaviour; this brainstorm settles how, and what the brief leaves out.

**Checked in the code and in Figma (read, not run, unless said):**
- **"Never saved" is not "nothing stored".** YayMail stores the default layout as soon as it needs the template: `YayMailTemplate::__construct()` inserts it, also on a real send (`BaseEmail::load_template()`). Changing the default alone would leave those stores on the plain layout. Seen on the local site: a `yayloyalty_birthday_points` row, inactive, never saved, 5 plain elements.
- **The library hook exists** in the local YayMail 4.4.8 and 4.4.9 copies (`yaymail_register_template_library`). The library card draws its preview from the design's elements, so no thumbnails are needed.
- **The greeting is not first name only.** `LoyaltyEmail::greeting_name()` falls back to the display name, often a username; the brief wants "Hi there,".
- **The balance value can be empty**, while the discount reward is not live (`LoyaltyEmail::points_worth_html()`).
- **Stock elements are enough.** YayMail's editor renders a shortcode's HTML inside a Text element (`useShortcode`). A new element would need its own React bundle in the editor, as the YayMail add-ons have.
- **Some Figma copy may be untrue for a store:** the "+100 bonus points" offer, "valid for 30 days", and Unsubscribe, Preferences and View in browser. YayLoyalty has no page for those three links.

**Answers given (2026-12-22):** the designs follow Figma and drop nothing; use YayMail's own elements, no new ones; the bonus bar shows the points for buying the products shown (BL-67); the three footer links open My Account for now, and merchants set their own later (BL-68).

**Narrowed (the user, 2026-12-23):** P-29 builds the first 2 of the 7 designs, and the first 2 Points earned designs (R-32). The others wait in BL-70.

## Picture
```
Preview: Birthday points email with 7 ready designs, as in Figma (proposed, nothing built)
Rests on: brief R-31 (ready). As the brief says: its steps, rules and done when.

Design 1 "Printed Card" (the default):
  [Shop logo]
  Cream background with gift boxes:  Happy birthday!  /  ( +150 BIRTHDAY POINTS )
  Hi Anna, To celebrate your birthday, we added 150 Points to your account.
  | CURRENT BALANCE 300 Points | REWARD VALUE $3.00 |
  [ Spend your Points -> ]
  The birthday edit
  [ Buy both styles in one order.   Earn 45 Points ]   (the store's real points for these 2 products)
  [image] Product name            price / original price   (2 rows)
  Shop the birthday edit ->
  Purple footer:  You're receiving this as a rewards member.   Contact us
The other 6, with every section of their Figma design: Lavender Card, Accessories, Red velvet,
  Red Invitation, Retro Olive, Kids Shop

Adds:
  - A store where YayMail already stored the old plain layout keeps it. The merchant presses Reset in
    YayMail, or picks a design from the library.
  - "Hi Anna,", or "Hi there," when the customer has no first name. Designs already saved don't change.
  - "Valid for N days" (Red velvet) takes the store's expiry setting, and hides while expiry is off.
  - Without YayMail: WooCommerce's own email header and footer, with design 1's sections between them.
  - Unsubscribe, Preferences and View in browser stay, and open My Account until the merchant sets
    their own links.
  - The bonus bar, in every design that has one, shows the points the customer would earn for buying the
    products in the email together, instead of Figma's fixed "+100 bonus points". No points to earn
    or no products: the bar hides.
Data: nothing new stored.
Small differences from Figma:
  - Design 1's product rows show the newest products; to choose products, the merchant swaps in
    YayMail's Featured Products (a grid).
  - The link under each product has one shared text ("Shop now ->").
  - While the points discount is off, the reward value's label and amount both hide, leaving that half
    of the card empty.
Assumption: decorative titles are images with alt text, as Gmail loads no web fonts. Changing or
  translating one means replacing the image.
Assumption: the designer puts the images on images.wpbrandy.com before release.
```

## Direction
**Stock YayMail elements, with YayLoyalty shortcodes for the gaps.**

1. **Library.** YayLoyalty registers its designs on `yaymail_register_template_library`, each a `YayMail\Abstracts\BaseTemplate` for `yayloyalty_birthday_points`. The registration is shared Lite code beside `YayMailIntegration`, behind its version and licence check, with a seam Pro uses to add the birthday designs. The design classes stay in `includes/Pro/Integrations/YayMail/`. They extend YayMail's class, so they are named only inside YayMail's hooks.
2. **Default layout.** `BirthdayPointsYayMailEmail::get_default_elements()` returns design 1, from the same source as the library's copy. YayMail's Reset then gives design 1 too. A YayMail without the library keeps today's plain layout.
3. **Elements.** Column Layout (background image, border, inner radius) with Text for the panels, pill and balance card; Heading or Image for titles; Featured Products for the product grids; Button and Footer.
4. **New shortcodes**, in `LoyaltyEmailShortcodes` so R-32 reuses them: the greeting with its "Hi there," fallback, the reward value with its label, the points as number tiles, the newest products as rows, the expiry sentence, and the points for buying the products shown. `customer_name` keeps its meaning.
5. **Points for the products shown.** Scored by the points engine for that customer, as one order holding all the products, because summing `ContextFactory::from_product()` estimates would round each one and miss order conditions. The shortcode gets YayMail's render data with the template, so a design with Featured Products can score the products it lists, also after the merchant changes them.
6. **Layouts already stored stay as they are** (the user, 2026-12-22), the untouched old one too: few stores have one, and Reset or the library gives the new design. No migration and no option.
7. **Without YayMail.** `yayloyalty-birthday-points.php` gets design 1's sections as inline-styled tables between WooCommerce's header and footer. The variables it has today stay, so theme overrides keep working. The plain-text template doesn't change.

Size: **L**. Seven designs are most of it.

Why this one: it matches the Figma designs closely, merchants edit them with the tools they know, and there is no editor script to keep in step with YayMail.

What would change my mind: merchants needing to pick the products in design 1's rows, or to style the number tiles. Those would need a real element.

## Discarded
- **B. New YayLoyalty elements for YayMail** (points card, product list): closest to Figma and fully editable, but needs a React bundle in the editor, checked against each YayMail release. The user preferred YayMail's own elements.
- **C. Each design as a few large images:** the exact Figma look, but the text can't be edited and the email is empty when images are blocked, against the brief.

## Risks and edge cases
- **Some stores still see the plain layout** where YayMail had already stored it, until the merchant presses Reset or picks a design. The release note must say so.
- **Lite and a downgrade:** Lite has no birthday email, so its zip holds the shared parts only. A saved birthday design stays stored for a return to Pro.
- **Outlook on Windows** may not show background images; each panel needs a background colour that keeps its text readable.
- **Images blocked:** titles need alt text, and points, balance and button stay real text.
- **A store with few or no products:** the product rows, and the product section without YayMail, must hide cleanly.
- **The points in the bonus bar are an estimate** at sending time: prices, campaigns or the customer's tier can change before they buy. A variable product has no single price, and Featured Products sorted at random may list other products than the ones scored.
- **Point labels and long amounts:** "+150" uses the merchant's label, and tiles must hold 5 or more digits on a phone.
- **Right-to-left stores and the email's language:** column order and the new strings need a check.
- **Shortcode HTML passes YayMail's `wp_kses`:** check that the tiles' and rows' inline styles survive a real send, not only the editor.
- **PHP 7.4+** for all of it.

## Open questions
None
