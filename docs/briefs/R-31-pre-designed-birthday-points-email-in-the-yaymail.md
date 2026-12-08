---
item: R-31
title: Pre-designed Birthday points email in the YayMail template library
status: draft
lang: en
author: Trace Bui
created: 2026-12-08
---
# R-31 Pre-designed Birthday points email in the YayMail template library

<!-- yay:links -->
[R-31](../roadmap/v1.1.2.md#r-31-pre-designed-birthday-points-email-in-the-yaymail-template-library)
<!-- /yay:links -->

## In one line
The Pro Birthday points email looks like a ready birthday design instead of plain text, with or without YayMail. With YayMail, merchants can switch between 7 designs in its template library.

## Problem
- The Birthday points email (Pro) already appears in YayMail, but its starting layout is four plain paragraphs: greeting, birthday message, balance, balance value.
- YayMail's own WooCommerce order emails already come with ready designs in its template library. YayLoyalty's emails have none.
- Requested by the product owner on 2026-12-08, with 7 Figma designs.

## What the user sees
1. A Pro merchant with YayMail active opens the YayMail editor and picks the Birthday points email.
2. A store that has never clicked Save on this email in YayMail sees the first Figma design as the starting layout, not the plain text.
3. The merchant opens YayMail's template library for this email and sees the 7 birthday designs, each with its name and preview, next to any templates they saved themselves.
4. They pick another design. It replaces the layout in the editor, the same way picking a template does for YayMail's order emails.
5. They edit and save; customers get that design.
6. They send a test email. The customer name, birthday message, points balance and balance value fill in, and the birthday images load.
7. A store that had already customised and saved this email before the update still has its own design. The 7 designs are in the library if they want one.

## Rules and edge cases
- Only the Birthday points email gets designs in this item. The other YayLoyalty emails keep their current layouts.
- The starting layout is the first of the 7 designs, for every store that has never saved this email in YayMail.
- A design the merchant saved in YayMail is never replaced by the update, by deactivating and reactivating, or by switching plans.
- Every design uses the Birthday points email's existing shortcodes (customer name, birthday message, balance, balance value). When the customer has no first name, the greeting reads "Hi there,", never "Hi ," or a raw shortcode.
- The designs' images are hosted by Yay, like the images in YayMail's own templates. If an image can't load, the email still reads correctly.
- The designs show wherever YayLoyalty already shows its emails in YayMail (YayMail 4.4.7 or later, with its licence active). A YayMail without the template library keeps today's plain layout.
- Without YayMail, the HTML Birthday points email WooCommerce sends looks mostly like the first design: same sections, order and feel. The plain-text version keeps its layout. A theme that overrides the template still wins.
- Designs use only YayMail elements the merchant can edit, never custom CSS. Where YayMail can't match a Figma section exactly, a simpler version that still looks good is fine.

## Out of scope
- Library designs for the other YayLoyalty emails (Points earned, Points adjusted, Points expired, Points expiring soon, Reward claimed).
- When or to whom the birthday email is sent, or its subject line.
- Hosting the images inside the plugin.
- The Birthday points email in Lite (Lite has none).

## Done when
- [ ] On a fresh Pro store with YayMail, the Birthday points email opens in YayMail with the first Figma design as its layout.
- [ ] YayMail's template library for the Birthday points email lists all 7 designs, each close to its Figma design (simpler sections allowed where YayMail can't match exactly).
- [ ] Picking any of the 7 designs and sending a test fills in the customer name, birthday message, balance and balance value, and every image loads.
- [ ] A store that saved its own Birthday points design before the update still has it after updating.
- [ ] For a customer with no first name, every design's greeting reads "Hi there,".
- [ ] Without YayMail, the HTML Birthday points email a customer receives looks mostly like the first design.

## Open questions
- The name and one-line description of each design in the library. Leaning: use the Figma frame names; the designer confirms them before release.
- Who exports and uploads the birthday images, and where. Leaning: the designer exports them into a YayLoyalty folder where YayMail's template images already live.

## For developers
- Design: https://www.figma.com/design/KACVzP3Z58LGqKpYk7hkSn/Yay_extra-swatches-pricing-review-yayboost?node-id=4472-4019 (7 variants; the first is the default).
- YayMail (free and Pro) exposes `yaymail_register_template_library`. Each template is a `YayMail\Abstracts\BaseTemplate` with an `email_type` and elements; see `yaymail-pro/src/TemplateLibrary/Templates/Completed/Classic.php`. No other Yay plugin registers library templates yet, so YayLoyalty is the first.
- Empty name: `LoyaltyEmail::greeting_text()` returns '' today; the designs need a "Hi there," fallback (a new translatable string).
- No custom CSS in the designs. When YayMail has no element for a section, create a new YayMail element for YayLoyalty in the YayLoyalty source (registered from YayLoyalty, not added to YayMail).
- How the email without YayMail gets the first design's look is for the brainstorm. Template: `includes/Pro/Emails/templates/emails/yayloyalty-birthday-points.php`.
- Detect the library with `did_action`/`has_action` on `yaymail_register_template_library`, not a version number.
- The email and its starting layout: `includes/Pro/Integrations/YayMail/BirthdayPointsYayMailEmail.php` (`default_body()`), registered through `yayloyalty_yaymail_register_emails`. Shortcodes: `BirthdayPointsShortcodes.php`.
