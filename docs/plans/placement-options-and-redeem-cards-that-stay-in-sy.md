---
id: P-19
title: Placement options and redeem cards that stay in sync
status: done
from: BS-15
roadmap: R-28
design:
picture: confirmed 2026-12-10
mockup:
type: feat
branch: feat/p-19-placement-options-and-redeem-cards-that-stay
pr: 286
checked: e276d432
editions: [pro, lite]
created: 2026-12-10
---
# P-19 Placement options and redeem cards that stay in sync

<!-- yay:links -->
[PR #286](https://github.com/YayCommerce/YayLoyalty/pull/286) · [BS-15](../brainstorms/2026-12-10-placement-options-and-redeem-cards-that-stay-in-sy.md) · [R-28](../roadmap/v1.1.1.md#r-28-shortcode-block-and-widget-parity-with-a-redeem-card-block) · [R-28 brief](../briefs/R-28-shortcode-block-and-widget-parity-with-a-redeem-ca.md)
<!-- /yay:links -->

## Goal
In Lite and Pro, a merchant changes or hides the title of any placement, and shows or hides its parts. The options are the same, with the same result, in the shortcode, the block and the Elementor, Bricks and Divi widgets. Every redeem card a merchant places keeps its options and follows the cart without a reload.

Done means the brief's checklist holds:
- The Redeem card block works on the cart and checkout pages (shipped in P-18; must keep working).
- Show title and Title exist on all four placements in all five forms, and change the output the same way. So do the nine part options.
- A page built before 1.1.1 looks the same after upgrade.
- With two redeem cards on one page, applying 100 points gives one 100-point discount and both cards show it.
- The readme lists all four shortcodes with their attributes.

## Decisions
- D1 The server renders every option from one definition, and placed cards refetch themselves (BS-15).
- D2 The nine part options are fixed scope, with no note for the product owner (user, 2026-12-10).
- D3 open (BL-55): does the Redeem card block need a live preview in the editor? The plan keeps the one-line placeholder.
- D4 Option names are the same in all five forms: `title` and `show_title` everywhere, then
  - points-balance: `show_pending`, `show_worth`, `show_button`, `show_expiry`, `show_image`
  - ways-to-earn: `show_limit`
  - ways-to-redeem: `show_discount`, `show_rewards`
  - redeem-card: `show_balance`

  One set of names needs no mapping between forms (developer).
- D5 Only `no` (any case, trimmed) or `false` hides; anything else shows, so a missing or misspelled value never hides a part (BS-15). Each builder turns its own "off" value into `no`.
- D6 `show_worth` hides the whole line under the balance, so also "Earn 40 Points more to unlock…", because both fill the same slot. `show_button` covers "Use points at checkout" and "Start earning". A guest's sign-in link always shows (developer).
- D7 Lite knows all nine names but offers six. Pro adds `show_limit`, `show_discount` and `show_rewards` through the filter `yayloyalty_placement_options` (an internal seam). `show_limit` is Pro only because the daily limit is a Pro feature, so its switch did nothing in Lite (user, 2026-12-10). A name that isn't offered reads as shown, so a site that goes from Pro to Lite never has a blank Ways to redeem (hard rules 1 and 6).
- D8 A placed redeem card gets a wrapper element carrying its options and a version. This is the one change to the markup of a placement with no options set (developer).
- D9 Refreshing has its own `wc-ajax` endpoint that never calls `SessionIntent::apply()`, because `apply( null, null )` sets the points to 0 (BS-15).
- D10 In Bricks each show option is a Yes/No select, not a checkbox, so an element saved before 1.1.1 reads as shown (BS-15).

**Keeps working:** My Points, the launcher, the built-in cart and checkout cards and the `yayloyalty_redeem_card` action print what they print today (the action gains D8's wrapper).
**Not in this plan:** the referral link and tier progress placements (R-30), style options, Elementor 4 atomic widgets (BL-3), hiding the redeem card's discount or reward rows.

## Picture
from BS-15 (confirmed 2026-12-10)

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

## Tasks
- [x] T1 Add `PlacementOptions`, the one definition of every option (D4, D5, D7): the known names per placement with their labels, the offered ones (filtered), reading raw values into a clean set, the block attributes, and the editor's control list. The four placement keys move here; `PlacementWidgets`' constants point to them. Pro adds its two names in `RewardsPanel::register()`. Shortcodes pass `''` when they have no attributes, so the reader accepts a non-array. — `includes/Engine/Storefront/PlacementOptions.php` (new), `includes/Integrations/PageBuilders/PlacementWidgets.php`, `includes/Pro/Storefront/RewardsPanel.php`, `tests/php/unit/Engine/Storefront/PlacementOptionsTest.php` (new) [size: M]
- [x] T2 Points balance, Ways to earn and Ways to redeem follow their options, as shortcode and block (D6). `Placements`' callbacks take attributes; the blocks register `PlacementOptions`' attributes. Options whose value sits in the payload clear it there; the titles, worth line, button and image need the templates. — `includes/Engine/Storefront/Placements.php`, `includes/Engine/Storefront/templates/points-card.php`, `includes/Engine/Storefront/templates/ways-to-earn.php`, `includes/Engine/Storefront/templates/ways-to-redeem.php`, `tests/php/integration/Engine/Storefront/PlacementsTest.php` (new) [size: M]
  - The templates are shared with My Points and the launcher, which pass no options: a missing option means shown.
  - The limit line stays when it stands in for the whole list (no rows). Ways to redeem with nothing left after its options prints nothing; with nothing to list in the first place it still prints the "No ways" card.
- [x] T3 The Redeem card follows its options, as shortcode and block (D8). `heading()` and `markup()` take the options; the shortcode, block and action print the wrapper, while `on_apply()`, `StoreApiAdapter::cart_data()` and the classic row keep the bare card. A title and pill both hidden print no `<h3>`. — `includes/Engine/Storefront/RedeemCard.php`, `includes/Engine/Storefront/templates/redeem-card.php`, `includes/Engine/Redemption/Adapters/StoreApiAdapter.php`, `tests/unit/Engine/Storefront/RedeemCardViewTest.php`, `tests/php/integration/Engine/Storefront/RedeemCardPlacementTest.php` (new) [size: M] [after: T1]
  - The version is a hash of the card's HTML without its `wp_unique_id()` id, which changes on every render.
- [x] T4 Placed cards stay in sync (D9). New read-only endpoint `yayloyalty_redeem_cards`: given every placed card's options (at most 20) and the card's nonce, it answers each one's HTML and version. It runs the totals, for the prices plugins set there, and never saves the session. `send()` posts the acting card's options so its answer keeps them. `redeem.js` refetches after an apply from any card, and on `updated_checkout`, `updated_cart_totals`, `wc_cart_emptied`, `added_to_cart`, `removed_from_cart`, their `wc-blocks_*` events, and a change of the block cart store. — `includes/Engine/Storefront/RedeemCard.php`, `assets/storefront/redeem.js`, `tests/php/integration/Engine/Storefront/RedeemCardRefreshTest.php` (new), `tests/js/storefront/redeem-placed-cards.test.ts` (new) [size: L] [after: T3] [risk: 3] [tier: deep]
  - A refresh redraws a card only when its version changed, never calls `refreshTotals()` or `send()`, skips a busy card, and drops a stale answer. The wrapper stays when its card empties. A failed refresh leaves the page as it is.
- [x] T5 The block editor shows the options. A settings panel on all four blocks, built from the list PHP prints for the editor script (so Pro's two appear only in Pro), and the preview sends the attributes. The script gains `wp-components`. — `apps/admin/src/blocks/index.tsx`, `apps/admin/vite.blocks.config.ts`, `includes/Engine/Storefront/Placements.php` [size: M] [after: T3]
- [x] T6 Elementor, Bricks and Divi show the options (D5, D10). The three base classes draw a text field and one yes/no control per offered option, and hand the values to `PlacementWidgets::output()`, which calls the shortcode's callback with an array instead of building shortcode text (a title may hold quotes or brackets). — `includes/Integrations/PageBuilders/PlacementWidgets.php`, `includes/Integrations/PageBuilders/Elementor/PlacementWidget.php`, `includes/Integrations/PageBuilders/Bricks/PlacementElement.php`, `includes/Integrations/PageBuilders/Divi/PlacementModule.php`, `tests/php/unit/Integrations/PageBuilders/PlacementWidgetsTest.php`, `tests/php/integration/Integrations/PageBuilders/PlacementWidgetsTest.php` [size: M] [after: T3]
  - `output()` also runs on sites where another plugin replaced the shortcode, so it takes the callback from WordPress's registered shortcodes.
- [x] T7 Browser specs tagged P-19: two placed redeem cards, and Elementor options. The existing Elementor spec keeps passing. — `tests/e2e/specs/placement-options.spec.ts` (new), `tests/e2e/specs/page-builder-elementor.spec.ts` [size: M] [after: T6]
- [x] T8 Docs: the readme's shortcodes with their attributes, and the knowledge docs this makes wrong (placements and the redeem card's endpoints, the builders printing shortcodes, the test map, the e2e map). — `readme.txt`, `docs/knowledge/architecture.md`, `docs/knowledge/integrations.md`, `docs/knowledge/helpers.md`, `docs/knowledge/testing.md`, `docs/knowledge/e2e.md` [size: S] [after: T6] [risk: 1]

## Verify
Every check is run and observed; one that can't be run is reported as not verified, with the reason.

**Options**
- ✅ `no`, ` NO ` and `false` hide; `yes`, an empty value, `0`, `off` and a missing one show; an unknown name is dropped; a title loses its HTML. (unit) — proof: `yayh test run all` → exit 0
- ✅ Lite offers six part options and Pro nine; in Lite `show_discount="no"` still shows the discount. (unit) — proof: `yayh test run all` → exit 0
- ✅ On each of the four placements, Title replaces the heading and Show title off removes it; each of the nine parts disappears alone when off, and all others stay. (integration) — proof: `yayh test run all` → exit 0
- ✅ With no options, and with every option at its default, the output is the same. The launcher and My Points are unchanged. (integration) — proof: `yayh test run all` → exit 0
- ✅ `[yayloyalty_balance titel="x"]` prints nothing of the attribute. (integration) — proof: `yayh test run all` → exit 0
- ✅ Ways to redeem with both parts off prints nothing; with no reward live it prints the "No ways" card whatever the options. The limit line shows once the daily limit is used up, even when off. (integration) — proof: `yayh test run all` → exit 0
- ✅ Placements print nothing while the program is off and, in Pro, with no active key; a guest sees the sign-in link or card with the title options applied. (integration) — proof: `yayh test run all` → exit 0
- ✅ A title of `Say "hi" [now] <b>x</b>` prints as escaped text with no tag, from the shortcode callback, the block and `PlacementWidgets::output()`. (integration) — proof: `yayh test run all` → exit 0

**Redeem cards**
- ✅ With 100 points applied, the refresh endpoint leaves 100 applied and the rewards picked. A bad nonce is refused. (integration) — proof: `yayh test run all` → exit 0
- ✅ The apply endpoint answers with the acting card's own title and parts. (integration) — proof: `yayh test run all` → exit 0
- ✅ After an answer with the same version the typed points stay; with a new version the card is redrawn; a card that emptied comes back; a refresh sends no further request; an older answer is dropped; a failed one changes nothing. (js) — proof: `yayh test run all` → exit 0
- ✅ `composer test` → exit 0
- ✅ Two placed cards on a classic cart page and on the block checkout: 100 points in either gives one 100-point discount, both cards show it and keep their titles, and removing the coupon resets both. (e2e) — proof: `yayh e2e run --grep "@P-19|@smoke|@P-18|@flow-page-builder|@flow-redeem"` → 22 passed
- ✅ The built-in card and a placed card on the block checkout: applying in the built-in one updates the placed one without a reload. (e2e) — proof: `yayh e2e run --grep "@P-19|@smoke|@P-18|@flow-page-builder|@flow-redeem"` → 22 passed

**Builders and editor**
- ✅ An Elementor page with a title and parts off matches the shortcode with the same options; one saved before 1.1.1 (no settings) shows everything. (e2e) — proof: `yayh e2e run --grep "@P-19|@smoke|@P-18|@flow-page-builder|@flow-redeem"` → 22 passed
- ✅ Manual, block editor: each block's panel changes its preview, and the values are still there after save and reload with no block validation warning. The Redeem card shows its note. — proof: Playwright in the editor on the test site → every panel changed its preview, values survived save and reload, no validation warning, the note showed
- ✅ Manual, Bricks 2.4.5 on the branch's test site, from the developer's licensed zip (never committed; the default theme goes back on afterwards, because the browser specs need it): the options change the preview and the live page; an element saved without options shows everything; No hides, Yes shows. — proof: Bricks on the test site → No hid, Yes and unset showed everything, the builder preview redrew
- ✅ Manual, Divi 4 (local site): the same, and a title with quotes and brackets prints as typed. — proof: Divi 4.27.1 on the test site, not the local one → off hid, on and unset showed, the title printed as typed, the Visual Builder render returned the saved options; its settings window was not opened

**Upgrade and build**
- ✅ Manual: the HTML of the four shortcodes on `dev-1.1.1` and on this branch is the same, apart from the redeem card's wrapper, ids and nonces. — proof: 16 renderings on e276d432 and the branch → same apart from whitespace, the wrapper, ids and nonces
- ⏭️ Manual, a page saved in Pro with Show rewards off, opened in Lite: the page still shows Ways to redeem and the editor opens the block without an error. — not run: needs a Lite install
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- ✅ `yayh test run all` → exit 0
- ⏭️ Manual: `./scripts/run.sh build lite`, then a Lite release zip → `validate-build.php` passes. — not run: the Lite build passes, but the release command was refused by the permission check
- ✅ Manual: `readme.txt` lists the four shortcodes with their attributes. — proof: `grep yayloyalty_ readme.txt` → four shortcodes with their attributes

## Risks
- **A shopper loses applied points** if a refresh ever reaches `SessionIntent::apply()`. D9 keeps it apart, and the integration test on the endpoint guards it.
- **Extra requests:** each cart change on a page with a placed card costs one more. Pages without one send none.
- **Page cache:** a cached page's nonce may be refused; the card then stays as printed, as today.
- **Late release:** the release notes list R-28's options as the first thing to cut. T5 and T6 can't ship without T1–T3.
- Roll back by reverting the PR: the attributes left in pages are then ignored.
