---
item: R-32
title: Pre-designed Points earned email in the YayMail template library
status: ready
lang: en
author: Trace Bui
created: 2026-12-08
---
# R-32 Pre-designed Points earned email in the YayMail template library

<!-- yay:links -->
[R-32](../roadmap/v1.1.2.md#r-32-pre-designed-points-earned-email-in-the-yaymail-template-library)
<!-- /yay:links -->

## In one line
The Points earned email looks like a ready design instead of plain text, with or without YayMail, in Lite and Pro. With YayMail, Pro merchants can switch between 6 designs in its template library.

## Problem
- Points earned is the email shoppers get most often, in Lite and Pro. In YayMail its starting layout is four plain paragraphs: greeting, earned message, balance, balance value. Without YayMail it is plain too.
- The Birthday points email is getting ready designs in this same version. Points earned should look as good.
- Requested by the product owner on 2026-12-08, with 6 Figma designs.

## What the user sees
1. A merchant with YayMail active opens the YayMail editor and picks the Points earned email.
2. A store that has never clicked Save on this email in YayMail sees the first Figma design as the starting layout, not the plain text. This is the same in Lite and Pro.
3. A Pro merchant opens YayMail's template library for this email and sees the 6 designs, each with its name and preview, next to any templates they saved themselves.
4. They pick another design. It replaces the layout in the editor, the same way picking a template does for YayMail's order emails.
5. They edit and save; customers get that design.
6. They send a test email. The customer name, earned message, points earned, balance and balance value fill in, and the images load.
7. A Lite merchant sees only the first design in the library.
8. A store that had already customised and saved this email before the update still has its own design.

## Rules and edge cases
- The starting layout is the first of the 6 designs, in Lite and Pro, for every store that has never clicked Save on this email in YayMail.
- Designs 2 to 6 are Pro only. A Pro store that downgrades to Lite keeps the design it saved, even if it came from designs 2 to 6.
- A design the merchant saved in YayMail is never replaced by the update, by deactivating and reactivating, or by switching plans.
- Every design uses the Points earned email's existing shortcodes. When the customer has no first name, the greeting reads "Hi there,", as for the Birthday points email.
- The designs' images are hosted by Yay, as for the Birthday points email. If an image can't load, the email still reads correctly.
- The designs show wherever YayLoyalty already shows its emails in YayMail. A YayMail without the template library keeps today's plain layout.
- Without YayMail, the HTML Points earned email WooCommerce sends looks mostly like the first design: same sections, order and feel, in Lite and Pro. The plain-text version keeps its layout. A theme that overrides the template still wins.
- Designs use only YayMail elements the merchant can edit, never custom CSS. Where YayMail can't match a Figma section exactly, a simpler version that still looks good is fine.

## Out of scope
- Designs for Points adjusted, Points expired, Points expiring soon and Reward claimed.
- When or to whom the Points earned email is sent, or its subject line.
- Hosting the images inside the plugin.
- Showing designs 2 to 6 as locked upsells in Lite.

## Done when
- [ ] On a fresh Lite store and a fresh Pro store with YayMail, the Points earned email opens in YayMail with the first Figma design as its layout.
- [ ] On Pro, YayMail's template library for Points earned lists all 6 designs, each close to its Figma design. On Lite it lists only the first.
- [ ] Picking any design and sending a test fills in every value, and every image loads.
- [ ] A store that saved its own Points earned design before the update still has it after updating.
- [ ] For a customer with no first name, every design's greeting reads "Hi there,".
- [ ] Without YayMail, the HTML Points earned email looks mostly like the first design, in Lite and Pro.

## Open questions
None

## For developers
- Design: https://www.figma.com/design/KACVzP3Z58LGqKpYk7hkSn/Yay_extra-swatches-pricing-review-yayboost?node-id=4472-4015 (6 variants; the first is the default).
- Builds on R-31 (brief: `docs/briefs/R-31-pre-designed-birthday-points-email-in-the-yaymail.md`): reuse its library registration, its YayLoyalty YayMail elements and its "Hi there," fallback. Same rules for names (Figma frame names, confirmed by the designer), images (designer exports to the YayLoyalty folder) and library detection (the `yaymail_register_template_library` hook, not a version number).
- Design 1 is registered in Lite code (`includes/Integrations/YayMail/`); designs 2 to 6 in Pro (`includes/Pro/Integrations/YayMail/`), so the Lite build, which deletes `includes/Pro/`, ships only design 1.
- The email: `includes/Integrations/YayMail/PointsEarnedYayMailEmail.php` (`default_body()`), shortcodes `PointsEarnedShortcodes.php`. Without YayMail: `includes/Engine/Emails/templates/emails/yayloyalty-points-earned.php`; how it gets the first design's look is for the brainstorm.
