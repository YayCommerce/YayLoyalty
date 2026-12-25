---
id: P-29
title: Ready Birthday and Points earned email designs, 2 each
status: done
from: BS-19
roadmap: R-31
design:
picture: confirmed 2026-12-23
mockup:
type: feat
branch: feat/p-29-ready-birthday-and-points-earned-email-design
pr: 332
editions: [pro, lite]
created: 2026-12-22
---
# P-29 Ready Birthday and Points earned email designs, 2 each

<!-- yay:links -->
[PR #332](https://github.com/YayCommerce/YayLoyalty/pull/332) · [BS-19](../brainstorms/2026-12-22-ready-birthday-designs-for-yaymail-and-woocommerce.md) · [R-31](../roadmap/v1.1.2.md#r-31-pre-designed-birthday-points-email-in-the-yaymail-template-library) · [R-31 brief](../briefs/R-31-pre-designed-birthday-points-email-in-the-yaymail.md)
<!-- /yay:links -->

## Goal
The Birthday points email (Pro) and the Points earned email (Lite and Pro) each start from a ready design, with or without YayMail, and YayMail's template library offers 2 designs for each: the first 2 of each Figma row. This covers a first part of R-31 and R-32 ([R-31 brief](../briefs/R-31-pre-designed-birthday-points-email-in-the-yaymail.md), [R-32 brief](../briefs/R-32-pre-designed-points-earned-email-in-the-yaymail-te.md)). Done means:
- On a fresh store with YayMail, Birthday points opens with Printed Card (Pro) and Points earned with Transactional (Lite and Pro).
- The library lists Printed Card and Lavender Card for Birthday points, and Transactional and Points Summary for Points earned, each close to its Figma design.
- Any of the 4, picked and test-sent, fills in every value, and every image loads.
- A design the merchant saved before the update is still there after it.
- A customer with no first name is greeted "Hi there," in every design.
- Without YayMail, each HTML email looks mostly like its first design.

Beyond the briefs: the birthday bonus bar shows the points the customer would really earn.

## Decisions
- **Two designs per email, not 7 and 6, and R-32 joins this plan** (the user, 2026-12-23). Narrower than both briefs, so the product owner must be told. The other 9 wait in BL-70.
- **Stock YayMail elements, with shortcodes for the gaps** (BS-19, the user). No new element, no script in YayMail's editor.
- **The products are YayMail's own Featured Products element, so the section needs YayMail Pro** (the user, 2026-12-23): on-sale products in both birthday designs, the newest in both Points earned designs. The free YayMail can't print that element, so there a design is built without the whole section (heading, bonus bar, products, shop link). Everything else uses only elements the free YayMail prints. A design stored on the free YayMail gets the section once the merchant picks it again on YayMail Pro.
- **YayLoyalty chooses the products that block shows** (developer, from code review), through `yaymail_featured_products_layout`: the newest, or those on sale now, that a customer can see and buy. YayMail's own queries also return hidden, sold-out and scheduled-sale products, miss variable products on sale, and return full-price ones when nothing is on sale. With nothing on sale the birthday products hide; the static shop link stays. YayMail's editor still previews with its own query.
- **The birthday email without YayMail shows products on sale too** (developer), so both ways of sending it follow one rule. Points earned keeps the newest.
- **The white card looks laid over the purple hero** (the user, 2026-12-23) in both Points earned designs. Emails can't overlap elements, so the card's first row has the hero's color behind it and the rest the page's.
- **The shop name is a Text element, as in Figma** (the user, 2026-12-23). The Logo element would show WooCommerce's logo until the merchant sets one.
- **Column Layouts are never nested** (developer). A card is one Column Layout, or several stacked with only the outer corners rounded.
- **Follow Figma and drop no section** (the user, 2026-12-22). The Figma file is the design, so there is no `/yay:design` step.
- **Wording that would be untrue changes, its place stays** (the user, 2026-12-23). Points earned is sent once per award, also for sign-ups and reviews, so "Weekly summary" becomes "Points earned", "+50 earned this week" becomes "+50 earned", and "Thanks for shopping with us, Alex" becomes the greeting and the email's own earned message.
- **The next reward bar counts to the next, larger discount** (BL-71, the user, changed 2026-12-23): first the smallest balance the points discount takes, as in the launcher's points card, then each further step worth at least one currency unit. At 100 points per $1, a balance of 150 shows "150 / 200" and "$2.00 off". It is full only at the most one order may take, and hidden while the discount is off.
- **The bonus bar shows the points for buying the products in the email together** (BL-67, the user), in both birthday designs. A variable product counts at its lowest price. The bar hides when any product shown can't be scored (grouped, external, no price), when the grid is sorted at random, with fewer than two products, or at 0 points (developer).
- **Unsubscribe, Preferences and View in browser open My Account for now** (BL-68, the user), and so do Ways to earn and Ways to redeem (developer). The library description of each design that has them tells the merchant to set their own links.
- **"Hi there," comes from a new `greeting` shortcode, by first name only** (brief). `customer_name` keeps falling back to the display name, so saved designs don't change.
- **Tell a YayMail with the library by its `BaseTemplate` class** (developer). The brief suggests `did_action` on the register hook, but YayMail 4.4.9 fires it only when the library is opened, too late to choose the default layout.
- **Each product section's heading is a shortcode too** (`trio_heading`, `grid_heading`, `birthday_heading`; developer, from code review). Static text would stay above an empty section, and would offer points at checkout while the discount is off; it then reads "Fresh picks for you". The merchant can replace it with their own Text.
- **Labels in the designs use a new `points_label_plural` shortcode** (developer, from code review), so a stored design follows a renamed label.
- **The bonus bar never shows more than the daily earning limit leaves today** (developer, from code review), as on the product page, and uses the recipient's own wholesale price.
- **Colours reach a shortcode as attributes** (developer), through YayMail's `[[key]]` placeholders in the editor, as its `text_link` attribute does.
- **A layout YayMail already stored is never touched, not even the untouched old one** (the user, 2026-12-22). The merchant can press Reset or pick a design.
- **The reward value's label and amount are one shortcode** (BS-19), so both hide while the points discount is off.
- **The Printed Card title is live text** in Playfair Display with a Georgia fallback (developer), so it can be translated. So is Lavender Card's, in Caveat with the reader's own handwriting font as the fallback (the user, 2026-12-23).
- **Images use the names the user uploaded, in `https://images.wpbrandy.com/uploads/`** (the user, 2026-12-23):

| Design | Images |
|---|---|
| Printed Card | `printed-card.png` (hosted) |
| Lavender Card | `lavender-card.png` (hosted at 562px high, kept as it is: the user), `birthday-cake.png` (hosted) |
| Transactional | `hero-balance.png` (hosted) |
| Points Summary | `loyalty-points-hero.png` (hosted, the whole panel with its coins), `loyalty-tag.png` (hosted, the tag alone; its circle is CSS) |

**Keeps working:** designs already saved, and every existing shortcode; the other YayLoyalty emails' layouts; the plain-text emails; theme overrides of both HTML templates, which still get today's variables; a YayMail without the library, which keeps today's layouts; the product page's earn message; the launcher's points card.

**Not in this plan:** the other 9 designs (BL-70), with the number tiles and expiry sentence only they need; real unsubscribe or preferences pages; a weekly summary email; choosing the products of an email sent without YayMail.

## Picture
From BS-19, narrowed to 2 birthday designs, plus the Points earned designs. Confirmed by the user on 2026-12-23.

```
Preview: Birthday points and Points earned emails, 2 ready designs each (nothing built)
Changed: 2 birthday designs instead of 7
Changed: Points earned joins, with 2 designs instead of 6
Changed: products come from YayMail Pro's own block, on sale for Birthday and newest for Points earned; hidden in the free YayMail

Birthday points (Pro)
Design 1 "Printed Card" (the default):
  Shop name (as text)
  Cream background with gift boxes:  Happy birthday!  /  ( +150 BIRTHDAY POINTS )
  Hi Anna, To celebrate your birthday, we added 150 Points to your account.
  | CURRENT BALANCE 300 Points | REWARD VALUE $3.00 |
  [ Spend your Points -> ]
  The birthday edit
  [ Buy both styles in one order.   Earn 45 Points ]   (the store's real points for these 2 products)
  2 products on sale (YayMail Pro only: with the free YayMail, no section from the heading to the shop link)
  Shop the birthday edit ->
  Purple footer:  You're receiving this as a rewards member.   Contact us
Design 2 "Lavender Card": the same sections; lavender hero with a handwritten title and a cake,
  the same products.

Points earned (Lite and Pro)
Design 1 "Transactional" (the default):
  Shop name (as text)
  Purple hero:  POINTS EARNED  /  +50  /  Hi Anna, You earned 50 Points for order #123.
  | YOUR BALANCE 150 Points | WORTH IN REWARDS $2 |
  [======----]  50 more Points to your next reward          150 / 200
  [ Explore rewards ]
  Spend your Points on something new  +  3 newest products (YayMail Pro)  +  [ Shop new arrivals ]
  Dark footer:  Ways to earn . Ways to redeem / Unsubscribe . Preferences . View in browser
Design 2 "Points Summary":
  Purple hero with coins:  POINTS EARNED  /  224 Points in your account  /  +50 earned
  NEXT REWARD  $6 off your next order    224 / 300   [=======---]   [ Shop to earn more Points ]
  Treat yourself with your Points  +  4 newest products (YayMail Pro)  +  [ Shop all rewards ]  +  dark footer

Rules:
  - The next reward bar counts to the next, larger discount, is full at the most an order may take, and hides
    while the points discount is off.
  - A store where YayMail already stored the old plain layout keeps it until Reset or a library pick.
  - Without YayMail: WooCommerce's own header and footer, with design 1's sections between them.
Data: nothing new stored.
Small differences from Figma: no "10% OFF" or "New" badges on products; the link under each product
  has one shared text; the white card has a thin border instead of a shadow, and the hero's
  edge meets it below its first row; the "+50 earned" pill is one flat colour.
```

## Tasks
- [x] T1 Score several products as one order: add `ContextFactory::from_products( array $products, ?int $user_id )`, and make `from_product()` build its line the same way. Add `ProductPicks`, with the newest visible, purchasable products (up to a given number, queried once per request) and the points a customer would earn for a list of products, through `EarningService::preview()`; 0 on any failure or unscorable product — `includes/Engine/Points/ContextFactory.php`, `includes/Engine/Emails/ProductPicks.php` (new) [size: M]
- [x] T2 Give every ledger email the values the designs need: the greeting by first name with its "Hi there," fallback, and the next reward (points needed, what it takes off, share reached). Move the unlock figure out of `LauncherPayload::redeem_rule()` into one shared method, which the launcher keeps calling and the email calls in the store's base currency — `includes/Engine/Emails/LoyaltyEmail.php`, `includes/Engine/Emails/LedgerEntryEmail.php`, `includes/Engine/Rewards/Clamp.php`, `includes/Engine/Storefront/LauncherPayload.php` [size: M]
- [x] T3 Add the shortcodes `greeting`, `reward_value`, `next_reward`, `next_reward_offer` (its label, icon and discount, so all three hide together), and `bundle_points`, with colour attributes. One class, `EmailParts`, builds their inline-styled HTML, and T7 and T8 reuse it. `bundle_points` prints the whole bar and scores the products of the design's Featured Products element. Birthday points offers `greeting`, `reward_value` and `bundle_points`; Points earned offers `greeting`, `reward_value`, `next_reward` and `next_reward_offer` — `includes/Integrations/YayMail/LoyaltyEmailShortcodes.php`, `includes/Integrations/YayMail/PointsEarnedShortcodes.php`, `includes/Engine/Emails/EmailParts.php` (new), `includes/Pro/Integrations/YayMail/BirthdayPointsShortcodes.php` [size: M]
- [x] T4 Register the library and build Transactional, the first Points earned design. `YayMailIntegration` listens to `yaymail_register_template_library` behind its version and licence check. `LoyaltyLibraryTemplate` extends YayMail's `BaseTemplate` and holds the shared pieces, and `PointsEarnedDesign` what both Points earned designs share. `PointsEarnedYayMailEmail::get_default_elements()` returns Transactional when YayMail has the library, else today's layout — `includes/Integrations/YayMail/YayMailIntegration.php`, `includes/Integrations/YayMail/LoyaltyLibraryTemplate.php` (new), `includes/Integrations/YayMail/Designs/PointsEarnedDesign.php` (new), `includes/Integrations/YayMail/Designs/Transactional.php` (new), `includes/Integrations/YayMail/PointsEarnedYayMailEmail.php` [size: M]
- [x] T5 Add Points Summary — `includes/Integrations/YayMail/Designs/PointsSummary.php` (new), `includes/Integrations/YayMail/YayMailIntegration.php` [size: S]
- [x] T6 Add the birthday designs, Printed Card (the default) and Lavender Card, through a new `yayloyalty_yaymail_register_library` action that `YayMailIntegration` fires and Pro answers — `includes/Integrations/YayMail/YayMailIntegration.php`, `includes/Pro/Integrations/YayMail/Designs/BirthdayDesign.php` (new), `includes/Pro/Integrations/YayMail/Designs/PrintedCard.php` (new), `includes/Pro/Integrations/YayMail/Designs/LavenderCard.php` (new), `includes/Pro/Integrations/YayMail/ProYayMail.php`, `includes/Pro/Integrations/YayMail/BirthdayPointsYayMailEmail.php`, `includes/Pro/YayLoyaltyPro.php` [size: M]
- [x] T7 Give the Points earned HTML template Transactional's sections between WooCommerce's header and footer, using T3's parts. The product section hides with no products, the reward cell with no value, the bar with no next reward. The case with no award keeps its fallback sentence. Additional content still prints — `includes/Engine/Emails/templates/emails/yayloyalty-points-earned.php` [size: M] [after: T3]
- [x] T8 Give the Birthday points HTML template Printed Card's sections, with the same hiding rules — `includes/Pro/Emails/templates/emails/yayloyalty-birthday-points.php` [size: M] [after: T3]
- [x] T9 Add the free YayMail 4.4.9 from WordPress.org to the e2e dev site, inactive by default as Elementor is, and the browser spec below — `tests/e2e/.wp-env.json`, `tests/e2e/bin/setup-env.sh`, `tests/e2e/specs/yaymail-designs.spec.ts` (new) [size: M] [after: T6]
- [x] T10 Update the docs: the library seam, the shortcodes, `ProductPicks`, `from_products()`, the shared unlock figure and the e2e flow; the readme's email lines — `docs/knowledge/integrations.md`, `docs/knowledge/architecture.md`, `docs/knowledge/helpers.md`, `docs/knowledge/e2e.md`, `readme.txt` [size: S]

## Verify
- [x] Two products score as one order: rounding and a campaign's order conditions apply to both together, a variable product counts at its lowest price, and an opted-out customer, a disabled program or an unscorable product gives 0 (integration) — proof: `yayh test run integration` → 589 tests pass
- [x] The greeting is "Hi Anna," with a first name and "Hi there," without one, even when the display name is set (integration) — proof: `yayh test run integration` → 589 tests pass
- [x] The next reward follows the discount's minimum and step, moves to the next step once reached, is full at the most an order may take, is empty while the discount is off, and until the first discount matches the launcher's figure in the base currency (integration) — proof: `yayh test run integration` → 589 tests pass
- [x] A birthday award sends an HTML email with the greeting, points, balance, reward value, button, two products on sale and the bonus bar; with none on sale or the discount off, those parts are absent and no label is left alone; a theme override still renders (integration) — proof: `yayh test run integration` → 589 tests pass
- [x] An order award and a sign-up award each send a Points earned HTML email with their own earned message, balance, reward value, next reward bar and products, under the same hiding rules; a theme override still renders (integration) — proof: `yayh test run integration` → 589 tests pass
- [x] Both plain-text emails are unchanged (integration) — proof: `yayh test run integration` → 589 tests pass
- [x] With the free YayMail active: fresh emails open with Printed Card and Transactional, the library lists 2 designs for each, and picking and saving Points Summary shows its next reward bar and no products in the editor and in the sent email (e2e) — proof: `yayh e2e run --grep "@P-29"` → 5 pass
- [x] The product block in a loyalty email shows only products on sale now, variable ones included, or the newest a customer can buy; it prints nothing without a sale, and other types and emails are left alone (integration, with stand-ins for YayMail's classes) — proof: `yayh test run integration` → 589 tests pass
- [ ] With a licensed YayMail Pro: each design shows its products, Birthday on sale and Points earned newest, in the editor and the sent email (manual, needs a licence)
- [x] With YayMail active: a layout stored before the update is identical after it, and Reset gives the new default (e2e) — proof: `yayh e2e run --grep "@P-29|@smoke"` → 8 pass
- [x] `yayh test run all` → exit 0 — proof: unit and js passed; integration 576 pass
- [x] `composer test` → exit 0 — proof: 134 tests pass
- [x] `./scripts/run.sh build pro` → exit 0 — proof: exit 0
- [x] `./scripts/run.sh build lite` → exit 0 — proof: exit 0
- [ ] Each of the 4 designs next to its Figma frame, in the editor and in a test send at 600px and 375px: same sections in the same order, nothing scrolls sideways, and the text reads with images blocked (manual) — partly checked: rendered at 640px and 375px and in the editor; YayMail keeps every email 605px wide, so its 4 designs are wider than a 375px screen
- [ ] All 7 image URLs answer 200 (manual, once BL-69 is done) — not yet: the 2 Points Summary images answer 403
- [x] Both emails without YayMail, in WooCommerce > Settings > Emails preview, look mostly like their first design (manual) — proof: opened both in the settings preview, and viewed them at 640px and 375px
- [x] A YayMail without the library class keeps the old default layouts and logs no error (manual) — proof: default elements with the class file removed → logo, heading, text, button, footer; no fatal
- [x] Lite with YayMail active: Points earned opens with Transactional and lists 2 designs, and no birthday design is listed (manual) — proof: a copy without `includes/Pro` → 2 designs, Transactional as the default, no birthday design

## Risks
- **The briefs and the roadmap promise 7 and 6 designs.** R-31 and R-32 aren't complete with this plan, so no commit carries a `Roadmap:` trailer until the product owner accepts 2 each or BL-70 ships.
- **Some stores still see the plain layout:** where YayMail had already stored it, the email doesn't change until the merchant presses Reset or picks a design. The release note must say so.
- **Customers see the new designs without the merchant choosing them** on every store that sends these emails without YayMail. Points earned is the most frequent email, in Lite too. The release note must say so.
- **Unsubscribe opens My Account,** where a customer can't unsubscribe. Merchants must be told to set their own link.
- **The points in the bonus bar are an estimate** at sending time. Prices, campaigns or the customer's tier can change before they buy.
- **Images:** 3 are missing and 1 needs replacing (BL-69). Until then, the title falls back to alt text, and the release waits.
- **YayMail changes its elements:** a design uses only elements and settings that both 4.4.8 and 4.4.9 have. The spec pins 4.4.9.
- **Outlook on Windows** may show panels without background images or rounded corners.
- **Data:** no option, table or meta changes, so upgrade and uninstall have nothing new to handle.
- **Roll back** by reverting the PR. Designs merchants saved from the library stay, but the new shortcodes in them then print nothing.
