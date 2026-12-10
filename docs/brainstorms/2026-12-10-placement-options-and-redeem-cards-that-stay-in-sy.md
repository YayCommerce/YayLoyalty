---
id: BS-15
title: Placement options and redeem cards that stay in sync
status: decided
from: R-28
decision: Server renders every option from one place, and placed cards refetch themselves
picture: confirmed 2026-12-10
mockup:
created: 2026-12-10
---
# BS-15 Placement options and redeem cards that stay in sync

<!-- yay:links -->
[R-28](../roadmap/v1.1.1.md#r-28-shortcode-block-and-widget-parity-with-a-redeem-card-block) · [R-28 brief](../briefs/R-28-shortcode-block-and-widget-parity-with-a-redeem-ca.md)
<!-- /yay:links -->

## Problem
A placement is a YayLoyalty element the merchant puts on a page: Points balance, Ways to earn, Ways to redeem or Redeem card. None takes an option today, in any of its five forms (shortcode, block, Elementor, Bricks, Divi). A merchant can't change or hide a heading or a part without CSS. Since R-27 lets merchants switch off the built-in spots, placements are the main way to position YayLoyalty. The brief R-28 (ready) binds what customers see.

What I checked in the code:
- The brief calls the Redeem card block new. P-18 already shipped it (`includes/Engine/Storefront/blocks/redeem-card/block.json`), so it isn't rebuilt.
- The Redeem card's title and its balance pill are separate elements (`includes/Engine/Storefront/RedeemCard.php:325`), so a custom title keeps the balance.
- After points are applied, the endpoint answers with the card's default HTML (`RedeemCard.php:104`), so a placed card would lose its options.
- `replaceCard()` redraws only the card that was clicked (`assets/storefront/redeem.js:201`), so a second placed card goes stale.
- The roadmap acceptance names "which parts show"; the brief has only Show title and Title. Answer (developer, 2026-12-10): build the part options too, as a fixed part of this work and not as an open question for the product owner.

## Picture
Rests on: brief R-28 (ready). As the brief says: steps 2–6, rules, done when. "Which parts show" comes from the roadmap acceptance.
Checked: 23 statements against the code, 4 differ
Adds: nine options that show or hide one part each, all on by default:
- Points balance: pending points, the "Worth…" line, the button, the expiry notice, the illustration. The number always shows.
- Ways to earn: the daily-limit line.
- Ways to redeem (Pro only): the points discount, the rewards.
- Redeem card: the balance pill.

Adds: the Redeem card's Title replaces only the words "Points & rewards" (a guest's "Your rewards"). Every option survives applying points.
Adds: applying or removing points or a coupon anywhere on the page updates every redeem card at once, without a reload.
Data: nothing new is stored; the options live in the page's content.
→ product owner: the editor has no cart, so the Redeem card block shows a one-line note and not a live preview (BL-55). Leaning: keep the note.
⚠️ Once the daily limit is used up its line shows even when switched off, because it then replaces the whole list (`includes/Engine/Storefront/LauncherEarnRules.php:98`).
⚠️ The empty cards ("No ways to earn yet") follow no option. Ways to redeem with both parts off shows nothing.

## Direction
**A. The server renders every option from one place, and placed cards refetch themselves.** Size **L**.
- **Options:** one definition per placement (names, defaults, sanitising) read by all five forms. Shortcodes take `title`, `show_title` and one `show_*` yes/no attribute per part. Anything but a clear "no" counts as yes, and unknown names are dropped.
- **Rendering:** the callbacks in `Placements.php` and `RedeemCard::shortcode()` pass the options to the templates. The My Points tab, the launcher and the built-in cards pass none, so they keep today's output.
- **Blocks and builders:** the blocks declare the options as attributes and draw them in the sidebar (`apps/admin/src/blocks/index.tsx`). The builder bases (`PlacementWidget`, `PlacementElement`, `PlacementModule`) draw controls and hand the values to `PlacementWidgets::output()`.
- **Redeem cards in sync:** a placed card carries its options in its markup. After any cart change, each placed card fetches its own HTML from the server with those options; built-in cards keep WooCommerce's own refresh.

**Why this one:** the same markup in all five forms is the brief's first rule, and one server path gives it for free.

**What would change my mind:** 1.1.1 running late. The release notes cut R-28's options first; without the nine part options the rest is size M.

## Discarded
- B. Change or hide parts with CSS or JS: the old heading flashes before it changes, and screen readers still reach parts that JS hasn't removed.
- C. Only Show title and Title: matches the brief exactly and is size M. The developer chose the parts too.
- Hiding the discount or reward rows of the Redeem card: its button sends points and rewards together (`draftOf()` in `redeem.js`), so a hidden row would clear what the shopper applied.

## Risks and edge cases
Each risk with how the build handles it. None changes the picture.
- **Refreshing must not clear points.** `SessionIntent::apply( null, null )` sets the points to 0 (`includes/Engine/Redemption/SessionIntent.php:101`), so an empty POST to the apply endpoint removes the discount. → A separate endpoint that only returns the card and never calls `apply()`. An integration test: apply 100 points, refresh, still 100.
- **Refresh loops and lost typing.** → A refresh never calls `refreshTotals()`, so it can't trigger another. A placed card carries a version of what the server drew, and is replaced only when the answer's version differs, so an unchanged cart keeps what the shopper is typing. A real change (points applied in another card) redraws it, as the built-in card does today.
- **A card that empties can't come back** (`replaceCard()` with an empty answer removes it). → A placed card keeps its wrapper, so the next refresh can fill it again.
- **The removed-reward notice is sent once** (`RedeemCard::dropped_once()`). → Already handled: `redeem.js` keeps the notice (`shownAlert`) and puts it back on every redraw. Only `send()` may reset it, so the refresh must not go through `send()`.
- **Titles with quotes or brackets.** `PlacementWidgets::output()` builds shortcode text, which they break. → Call the placement's callback with an array. Elementor and Bricks pass plain values; Divi decodes its own `%22`, `%91` and `%93` (`class-et-builder-element.php:2294`). One test with `Say "hi" [now]` through each form.
- **Pages built before 1.1.1 must not lose parts.** Elementor fills a missing key with the control's default (`includes/controls/base-data.php`, `get_value()`). Bricks' own elements use `hide…` and `disable…` controls where a part is on by default, and PHP gets no default for a missing key. → In Bricks every option is a Yes/No select and only a stored `no` hides, so a missing key means shown. In every form, missing means yes.
- **Lite.** The two Ways to redeem options are Pro only and Lite must not name Pro (hard rule 1). → The base list comes from Lite code; Pro adds its two through a filter. A filter is an extension point the plan must name.
- **No options set gives today's markup.** → A test renders all four placements before and after and compares them, except generated ids and nonces and the placed Redeem card's new wrapper.

## Open questions
None that block the plan. BL-55 (live preview of the Redeem card block) waits for the product owner; the work follows its default.
