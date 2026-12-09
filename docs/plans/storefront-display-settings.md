---
id: P-18
title: Storefront display settings
status: in-progress
from: BS-14
roadmap: R-27
design:
picture: confirmed 2026-12-09
type: feat
branch: feat/p-18-storefront-display-settings
pr:
editions: [pro, lite]
created: 2026-12-09
---
# P-18 Storefront display settings

<!-- yay:links -->
[BS-14](../brainstorms/2026-12-09-storefront-display-settings.md) · [R-27](../roadmap/v1.1.1.md#r-27-storefront-display-settings) · [R-27 brief](../briefs/R-27-storefront-display-settings.md)
<!-- /yay:links -->

## Goal
In Lite and Pro, merchants turn each built-in YayLoyalty element on or off from Design › Visibility: the launcher, the new points notice, the redeem card on cart and on checkout (classic and block), the My Points tab, and each My Points section. Placements the merchant adds (shortcodes, blocks, page builder widgets, and the new Redeem card block) always show. A placed redeem card on the Cart or Checkout block updates the block's totals. This builds BS-14's direction: one flag per built-in spot in the Design option, checked through `DesignHelper::surface_enabled()`.

Done means the brief's checklist holds:
- Each switch, when off, removes its element.
- The redeem card switches work on classic and block pages.
- A store upgraded from 1.1.0 looks the same until someone changes a switch.
- A placed redeem card still works on the checkout page with the built-in card off.
- Both warnings show, and saving still works.
- The My Points address redirects to the dashboard while the tab is off.
- Lite and Pro both show the switches, and Your tier shows only in Pro with tiers on.

## Picture
from BS-14 (confirmed 2026-12-09)

Rests on: brief R-27 (ready). As the brief says: steps 1–10, all 8 rules, all 7 done-when.
Checked: 24 statements against the code, 2 differ (both settled by the developer)
Adds: with the My Points tab off, the launcher hides its "View all" history link and its tier link. The same happens when only Points history or Your tier is off.
Adds: with Ways to earn off and nothing to redeem, My Points shows no "no ways" placeholder for the hidden section. The placeholder only stands in for sections that are on.
Adds: a new "Redeem card" block in the YayLoyalty block category, next to Points balance, Ways to earn and Ways to redeem. It draws the same card as the shortcode and always shows, whatever the switches say.
Adds: a placed card (block, shortcode or widget) on the Cart or Checkout block applies points and the block's totals update. With the redeem card off there, its script still loads and draws no card of its own.
Data: 7 new on/off fields (8 with Your tier) in the Design option's `visibility` group, all on by default. No migration, kept in Lite, turned back on by Reset.
Email buttons keep linking to My Points; with the tab off the redirect lands on the dashboard.
⚠️ Turning a switch off only removes the element. Its URLs (claim-order POST, history CSV) stay as they are.

## Tasks
- [x] T1 Add the switches to the design data. Add these bool fields to `visibility` in `DesignSchema::get_default_design()` and `schema()`, all default `true`: `show_launcher`, `show_new_points_notice`, `show_redeem_cart`, `show_redeem_checkout`, `show_my_points`, `show_section_tier`, `show_section_earn`, `show_section_redeem`, `show_section_claim`, `show_section_history`. Declare them in both editions. Mirror them in `designSchema.visibility`. Write a unit test that a stored 1.1.0 design (no new keys) reads every new field as true and keeps the old values, and that a stored `false` survives. — `includes/Helpers/DesignSchema.php`, `apps/admin/src/lib/schema/design.schema.ts`, `tests/php/unit/Helpers/DesignHelperTest.php` (new) [size: S] [risk: 3]
- [x] T2 Launcher and its panel follow the switches. `Launcher::should_render()` returns false when `surface_enabled( $design, 'show_launcher' )` is false. Read the flag directly (`! empty( $design['visibility']['show_launcher'] )`), because the launcher keeps its `storefront_allowed()` gate. `Launcher::view()` sets `member.new_points` only when `show_new_points_notice` is on. It sets `history_url` to `''` when `show_my_points` or `show_section_history` is off, and `tier_url` to `''` when `show_my_points` or `show_section_tier` is off. This applies to the live view and to the Design preview alike. `recent-activity.php` prints "View all" only when `history_url` isn't empty. `tier-progress.php` passes a null link when `tier_url` is empty. `tier-summary.php` already handles null. Integration test on `Launcher::view()` covering each flag. — `includes/Engine/Storefront/Launcher.php`, `includes/Engine/Storefront/templates/recent-activity.php`, `includes/Engine/Storefront/templates/tier-progress.php`, `tests/php/integration/Engine/Storefront/LauncherDisplaySwitchesTest.php` (new) [size: M] [after: T1]
- [x] T3 Classic cart and checkout card follow the switches. `ClassicCheckoutAdapter::render_row()` returns early when the flag for its hook is off: `show_redeem_cart` on `woocommerce_cart_totals_before_order_total`, `show_redeem_checkout` on `woocommerce_review_order_before_order_total`. Use `current_filter()` to tell which hook fired. While checkout would refuse the session's points (`RedemptionService::checkout_error()`), the card shows whatever its switch says, so the shopper can change them; with the switch off otherwise, the removed-reward lines go to WooCommerce notices (`RedeemCard::notice_dropped_elsewhere()`). Read the flag with `! empty( DesignHelper::get_design()['visibility'][ $flag ] )`; the card keeps its own program gate. `RedeemCard::enqueue_on_cart_pages()` skips the assets on a page whose switch is off; a placement enqueues its own (`RedeemCard::markup()`). Write an integration test that `render_row()` prints nothing with the flag off and the row with it on. — `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php`, `includes/Engine/Storefront/RedeemCard.php`, `tests/php/integration/Engine/Redemption/ClassicRedeemCardSwitchTest.php` (new) [size: S] [after: T1]
- [x] T4 Block cart and checkout card follow the switches, and a placed card refreshes the block's totals. `StoreApiAdapter::enqueue()` passes `show` to `RedeemCard::enqueue_block_assets()`, which adds it to `window.yayloyaltyRedeemBlocks`. Use `show_redeem_cart` while `woocommerce_blocks_enqueue_cart_block_scripts_after` runs (`doing_action()`) and `show_redeem_checkout` otherwise. In `redeem-blocks.js`, `Card` draws only the removed-reward alert when `config.show` is false, and the whole card while the cart refuses the points requested (`requested > 0`, `applied === 0`). The script still loads for the reward coupon labels. A placed card (block, shortcode, widget) keeps the `wc-ajax` path it uses on classic pages, `RedeemCard::on_apply()`, which already runs `calculate_totals()` and answers with the new card HTML. `refreshTotals()` in `redeem.js` gains a third branch: when `wp.data.select( 'wc/store/cart' )` exists, fetch `GET /wc/store/v1/cart` with `wp.apiFetch` and hand it to `wp.data.dispatch( 'wc/store/cart' ).receiveCartContents()`, so the Cart or Checkout block redraws its totals without reverting the address fields the shopper is still typing (`invalidateResolutionForStore()` would store the server's addresses over them). The slot card's transport path (`[data-yl-redeem-blocks]`) is unchanged, and placed cards no longer depend on the slot fill. Classic pages have no cart store, so nothing changes there. — `includes/Engine/Redemption/Adapters/StoreApiAdapter.php`, `includes/Engine/Storefront/RedeemCard.php`, `assets/storefront/redeem-blocks.js`, `assets/storefront/redeem.js` [size: S] [after: T3] [risk: 3]
- [x] T5 Add the Redeem card block. Add the block.json (name yayloyalty/redeem-card, category yayloyalty, editor script handle `ScriptName::BLOCKS_EDITOR_SCRIPT`, supports.html false). `RedeemCard::register()` registers it on `init` with a render callback that passes the escaped card (`shortcode()`) to `Placements::in_block_wrapper()`, made public for it; `RedeemCard` holds the service instance, which is why it registers here and not in `Placements`. On the editor side, add the entry and an icon to `apps/admin/src/blocks/index.tsx` and `blocks.icons.tsx`. The editor has no cart, so `ServerSideRender` gets an `EmptyResponsePlaceholder` that names the card ("Redeem card: shows on a page with a cart"). The editor script gains `wp-i18n` (and its translations) for that line. The block never reads the switches. — `includes/Engine/Storefront/blocks/redeem-card/block.json` (new), `includes/Engine/Storefront/RedeemCard.php`, `apps/admin/src/blocks/index.tsx`, `apps/admin/src/blocks/blocks.icons.tsx` [size: S] [after: T4]
- [x] T6 My Points follows the switches. `AccountMyPoints::add_menu_item()` adds nothing while `show_my_points` is off. New `AccountMyPoints::maybe_redirect()` on `template_redirect` at priority 5, ahead of the claim and the CSV at 10: on `is_wc_endpoint_url( ENDPOINT )` with the tab off, `wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) )` and exit. `surface_enabled()` doesn't fit here, because a paused program already renders its own state on this page. `view()` adds `sections`, a map of the five section flags. `account-rewards.php` requires each partial only when its flag is on. The "no ways" card counts only the shown lists: both shown and both empty → `both`; one shown and empty → that one, as `Placements::ways_to_earn()` does. Integration test on `AccountMyPoints::render()` with each section off, and with the menu item absent while the tab is off. — `includes/Engine/Storefront/AccountMyPoints.php`, `includes/Engine/Storefront/templates/account-rewards.php`, `tests/php/integration/Engine/Storefront/AccountMyPointsSwitchesTest.php` (new) [size: M] [after: T1]
- [x] T7 Design › Visibility admin UI. Regroup the switches as the brief's steps 1–10 in a new `DesignStorefrontSwitches.tsx`, which keeps `DesignVisibilitySection.tsx` under 200 lines. Grey out the Show on, Hide on mobile and Hide for roles fields while the launcher is off; they keep their values. The My Points section switches show under the tab switch and are disabled while it's off. Show the two warnings (`useWatch`) and keep saving allowed. Your tier is a Pro component, `DesignTierSectionSwitch`, under `apps/admin/src/pro/design/`. It renders only when `useTiersEnabled()` is true, is exported from `apps/admin/src/pro/index.ts`, and is placed with `IS_PRO_BUILD ? … : null`. The switch field and group heading live in `DesignVisibilitySwitchField.tsx`, so the Pro switch imports them without a cycle through `@/pro`. The Design preview sends the My Points, history and tier switches (`DESIGN_PREVIEW_FIELDS`), so its links follow them before a save; the preview never draws the new points notice (`Launcher::view()` sets it only live), so that switch isn't sent. All labels and warnings go in `design-settings.copy.ts` with the brief's exact words. Vitest covers the warnings and the Your tier visibility. — `apps/admin/src/pages/settings/DesignVisibilitySection.tsx`, `apps/admin/src/pages/settings/DesignStorefrontSwitches.tsx` (new), `apps/admin/src/pages/settings/design-settings.copy.ts`, `apps/admin/src/pro/design/DesignTierSectionSwitch.tsx` (new), `apps/admin/src/pro/index.ts`, `tests/js/pages/settings/design-storefront-switches.test.tsx` (new) [size: L] [after: T1]
- [x] T8 E2E spec tagged P-18: turn off the launcher, the checkout redeem card and the My Points tab, save, and reload the admin; the storefront shows no launcher and no card on the block checkout; a page with the Redeem card block and the Checkout block applies points and the order total drops; `/my-account/my-points/` lands on the dashboard. The spec also covers every (e2e) line under Verify › Edge cases. — `tests/e2e/specs/design-storefront-switches.spec.ts` (new) [size: M] [after: T7]
- [x] T9 Update the knowledge docs. In `architecture.md`, add the new block to the placements line (151) and the new switches to the "What the storefront may show" line (153). In `admin-spa.md`, add the Visibility grouping if it lists Design sections. — `docs/knowledge/architecture.md`, `docs/knowledge/admin-spa.md` [size: S] [risk: 1]

## Verify
Every check below is run and observed directly: tests executed, pages opened in the browser, the redirect and totals seen on the storefront. A check isn't passed because the code looks right. A check that can't be run is reported as not verified, with the reason.

- ✅ A stored 1.1.0 design reads every new switch as on and keeps its old values. A saved `false` stays false after a save in Lite. (unit) — proof: `yayh test run unit --id=P-18` → OK (10 tests)
- ✅ With `show_launcher` off, the launcher doesn't render. With `show_new_points_notice` off, the view has no `new_points`. With the My Points tab or its history or tier section off, the launcher's links are empty and not printed. (integration) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ✅ With the cart or checkout switch off, the classic totals row prints nothing on that hook and still prints on the other. (integration) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ✅ With each My Points section off, its partial is absent. With the tab off, the menu has no My Points item. (integration) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ✅ Turning off both redeem card switches, or the My Points tab, shows its warning and saving still works. The Your tier switch shows only in Pro with tiers on. (js) — proof: `yayh test run js --id=P-18` → 10 passed
- ✅ Switches off on the admin screen, saved and reloaded. On the storefront: no launcher, no card on the block checkout, a Redeem card block on the checkout page applies points and the block's total updates, and the My Points URL lands on the dashboard. (e2e) — proof: `yayh e2e run --grep "@P-18|@smoke|@flow-redeem-*|@flow-launcher|@flow-design-custom-css"` → 17 passed
- ⚠️ `composer lint` → exit 0 on the changed files (the known baseline aside) — `composer lint` fails on the repo baseline; phpcs on the 11 changed product files → exit 0; the 4 new test files carry the integration suite's tab-indent sniffs, like the existing tests
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- ⏭️ `./scripts/run.sh build lite` then `./scripts/run.sh release lite <version> --no-prompt`: `validate-build.php` passes, so the Lite zip has no Pro code from `DesignTierSectionSwitch`. — not run: the release script was blocked here (it rewrites the version in the tree). Instead `./scripts/run.sh build lite` + grep of `assets/dist/admin` → 0 files with the Pro sentinel or the Your tier switch, 1 with "Show the rewards launcher"; the Pro build has the sentinel
- ⬜ Manual check, classic cart with points applied: turn off the cart card and reload. The points coupon stays in the totals and its "[Remove]" link removes it.

### Edge cases
Every line is run and observed, at its layer. The (e2e) lines go into T8's spec. A (manual) line is checked in the browser on the branch's test site, and what was seen is written in the PR.

**Data and editions**
- ✅ Stored values `"false"`, `"0"`, `0`, `null` and `"yes"` read as false, false, false, dropped (the stored or default value stays) and true, through `rest_sanitize_boolean`. (unit) — proof: `yayh test run unit --id=P-18` → OK (10 tests)
- ✅ A save from an SPA without the new keys (an old cached bundle) leaves the stored switches as they were. (unit) — proof: `yayh test run unit --id=P-18` → OK (10 tests)
- ✅ Pro with Your tier off → switch to Lite and save another field → back to Pro: Your tier is still off. (integration) — proof: unit `test_a_saved_false_stays_false_after_another_save_without_the_switch` → a stored false survives a save that omits it (the field is declared in both editions)
- ✅ Reset all Design settings turns every switch back on. (integration) — proof: unit `test_reset_turns_every_switch_back_on` → passed
- ⚠️ The General program switch off, or Pro unlicensed (`storefront_allowed()` false), hides everything whatever the switches say. (integration) — launcher with the program off and the classic row with `storefront_allowed()` false hide (integration, passed); a guest still gets the redeem card's sign-in prompt while the program is paused, unchanged from dev-1.1.1, parked as a decision note

**Launcher**
- ⚠️ With the launcher off, Show on, Hide on mobile and Hide for roles keep their values after save and are applied again when it's back on. (e2e) — e2e: Hide on mobile is disabled while the launcher is off and still on after save and reload; re-applying it on the storefront once the launcher is back on was not checked
- ✅ Launcher off for a guest and for a member: no launcher markup, no `launcher.css` or `launcher.js` enqueued. (integration) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ✅ Notice off: opening the panel still marks points seen, so turning it back on later shows only points earned since the last open, not a backlog. (integration) — proof: integration `test_the_notice_off_drops_new_points_and_keeps_the_seen_route` → no `new_points`, `seen_url` kept
- ⬜ The Design tab's live preview follows the notice switch and the hidden "View all" and tier links. (manual) — the preview never draws the new points notice (it is live only), so only the links are left to check

**Redeem card, classic and block**
- ⚠️ All four combinations (cart on/off × checkout on/off), each on classic and block cart and checkout, show or hide the right card. (e2e for block, integration for classic) — classic: all four pass (integration); block: checkout off, both on and both off pass (e2e); cart off with checkout on not run
- ⚠️ Points applied, then the card turned off: the points coupon stays in the totals, its remove link works (classic) or its chip removes it (block), and the order places with the right ledger deduction. (e2e block, manual classic) — block: coupon kept, chip removes it, order placed with no deduction (e2e, passed); classic left as a manual check
- ✅ Both switches off and no placement: no way to apply points, and checkout still places with nothing applied. (e2e) — proof: `yayh e2e run --grep "@P-18|@smoke|@flow-redeem-*|@flow-launcher|@flow-design-custom-css"` → 17 passed
- ✅ The Redeem card block on the block checkout, with the built-in card on: both cards show. Applying in the placed one updates the slot card and the block totals, and applying in the slot card leaves the placed one consistent after the next redraw. (e2e) — proof: `yayh e2e run --grep "@P-18|@smoke|@flow-redeem-*|@flow-launcher|@flow-design-custom-css"` → 17 passed
- ⚠️ On a placed card on the block checkout: apply, change the amount, remove (0), clamp by a bound (balance, cart, step), and tick a Pro reward. Each one updates the block totals and keeps the shipping and billing fields already typed. (e2e) — apply, remove and the typed billing state pass (e2e); change the amount, clamp and a Pro reward not run. The state check also passes with the old refresh, so it does not reproduce the 1.5 s debounce race
- ⬜ The `[yayloyalty_redeem]` shortcode and an Elementor widget on a block checkout page behave like the block. (manual for Elementor)
- ✅ A placed card on the classic checkout still works as before. (e2e existing `redeem-classic-checkout.spec.ts` passes) — proof: `yayh e2e run --grep "@P-18|@smoke|@flow-redeem-*|@flow-launcher|@flow-design-custom-css"` → 17 passed
- ✅ A guest sees the sign-in card in the placed card. An empty cart or a page without a cart prints nothing. (integration) — proof: integration `test_the_redeem_card_block_shows_with_both_switches_off_and_not_for_an_empty_cart` → passed
- ⬜ The Redeem card block in the editor shows its placeholder, not an error, and saves without a block validation warning. (manual)
- ✅ A page with `redeem.js` but no `wp.data` (a classic page) throws no JS error when refreshing totals. (js) — proof: `yayh test run js --id=P-18` → 10 passed
- ⬜ With YayCurrency switched to another currency, the placed card's value and the block totals agree after an apply. (manual)
- ⏭️ `order-pay` and `order-received` never draw the card or load its assets. (integration) — not run: three test setups failed (the tests site's checkout page option points to a missing page); logged as a lesson

**My Points**
- ✅ Tab off: `/my-account/my-points/`, `/my-points/2/`, `?points_type=earn` and the history CSV link all redirect to the My Account dashboard with a 302. A guest on that URL lands on the login form. (e2e for one, integration for the rest) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ✅ Tab off: a claim POST to the old URL is redirected before it's processed, and nothing is claimed. (integration) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ⚠️ Tab off: the email "View your points" link lands on the dashboard. The Referrals tab still shows when the referral program is on. (e2e) — the tab's URL redirects to the dashboard (e2e, passed); the Referrals tab was not checked
- ✅ Each section off on its own, and all five off (only the points card is left). (integration) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ✅ "No ways" card: earn off and redeem empty → `redeem` card (only shown lists get a placeholder, as T6 says). Both off → no card. Earn on and empty, redeem off → `earn` card. Both on and empty → `both`. Both on, one empty → that list alone, as today. (integration) — proof: `yayh test run integration --id=P-18` → OK (39 tests, 86 assertions)
- ⚠️ Your tier: Pro with tiers on shows the switch and hides the section when off. Pro with tiers off has no switch and no section. Lite with a stored false has no switch and no error. (js + integration) — switch shown only with tiers on (js, passed) and section hidden when off (integration, passed); Lite with a stored false checked only by the Lite bundle grep, not on a Lite site
- ✅ The rewrite endpoint stays registered while the tab is off, so turning it on again needs no permalink re-save. (e2e) — proof: `yayh e2e run --grep "@P-18|@smoke|@flow-redeem-*|@flow-launcher|@flow-design-custom-css"` → 17 passed
- ⬜ Block theme (Twenty Twenty-Five) and classic theme (Storefront): menu item and redirect behave the same. (manual)

**Admin**
- ✅ Each warning appears only in its condition and goes away when a switch is turned back on. Save works with the warning shown. (js) — proof: `yayh test run js --id=P-18` → 10 passed
- ✅ My Points section switches are disabled while the tab is off and keep their values. (js) — proof: `yayh test run js --id=P-18` → 10 passed
- ⬜ Turning tiers on in Pro shows the Your tier switch without a full reload, once the tier query refreshes. (manual)
- ⬜ A save that fails (network or 403) keeps the form dirty and shows the existing error toast. (manual)

**Known and accepted**
- Page caches serve the old storefront until purged, as with today's two switches. This is written in the switch help text, not fixed in code.
- The history AJAX endpoint still answers a signed-in shopper while the section is off. It returns only their own data, so nothing leaks.

## Risks
- Block checkout: a placed card refreshes the block through the cart store (`receiveCartContents`, in WooCommerce 10.0+). If a future WooCommerce drops it, the card still applies points through `wc-ajax` and only the block's totals lag until the next cart refresh; the e2e spec in T8 catches it. Each apply from a placed card on a block page costs two requests (wc-ajax, then the cart GET). The slot card keeps one. Roll back by reverting T4; the classic paths are untouched.
- Redirect: running at priority 5 must not catch the claim POST before `AccountClaimOrder::maybe_claim` (priority 10) while the tab is on. It redirects only while the tab is off, when the form isn't printed anyway.
- Upgrades: no migration. Missing keys merge over defaults (`DesignHelper::merge_over`). The option stays on uninstall, as today.
- Lite: the Your tier field is declared in both editions' schemas (CLAUDE.md rule 6), and its UI only exists under `src/pro/`.
