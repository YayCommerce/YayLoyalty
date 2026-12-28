---
id: P-56
title: Stop checkout when the points discount changed, and small admin fixes
status: done
from: BS-44
roadmap: R-64
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-56-stop-checkout-when-the-points-discount-change
pr: 369
editions: [pro, lite]
created: 2026-12-28
---
# P-56 Stop checkout when the points discount changed, and small admin fixes

<!-- yay:links -->
[BS-44](../brainstorms/2026-12-28-small-admin-fixes-found-in-the-1-1-1-review.md) · [R-64](../roadmap/v1.1.2.md#r-64-small-admin-fixes-found-in-the-111-review) · [R-64 brief](../briefs/R-64-small-admin-fixes-found-in-the-1-1-1-review.md)
<!-- /yay:links -->

## Goal
A shopper is never charged a points discount other than the one on the page, and the small admin faults from the 1.1.1 review are gone.

Done means:
- When the points discount changed after the page showed it, up or down, Place order stops once with a notice and the new total, in classic and block checkout, WooCommerce 10.0 included. The next Place order charges the total shown.
- A balance below the minimum takes the discount off instead of leaving the shopper stuck.
- On WooCommerce 10.x, points changed at the block checkout are debited in full.
- With 120 rewards and 120 campaigns, both lists show every row and count them, and no false "aren't earning points" alert appears.
- Spend amount 0 shows "Enter an amount above 0." and nothing is saved.
- A role with capitals matches in campaign and reward conditions, excluded roles and the launcher's hidden roles, and its picker shows the role's name.
- With one member, Customers reads "1 program member"; every other admin count has a form for one.
- A search followed at once by a filter change keeps both, on Customers and in the drawer's tabs.
- A segment with an emoji in its name can be picked and removed.
- The admin app's lint passes.

## Decisions
- **The page sends the points it showed, and the order stops when they differ, up as well as down** (the user, BS-44).
- **BL-95 is part of this work** (the user, BS-44).
- **Only a request that sends the points gets the new check** (BS-44). A custom client, or an express payment that leaves them out, behaves as today.
- **Rewards are checked first, then the points, in one stop** (BS-44, from the trial). A lost reward keeps its own message. Two separate stops would make the shopper place the order three times.
- **A stop that leaves no points to spend clears the choice, even when the page already showed no discount** (developer). This covers a page reloaded after the balance fell: today it is refused every time.
- **The notice names money, worked out from the points sent** (developer). `Clamp` always keeps the fewest points that buy a discount, so different points always mean different amounts and the two never read the same.
- **Roles are compared after `sanitize_key()` on both sides** (developer). Conditions are stored in lowercase, settings through `sanitize_key()`; this matches both without touching what is stored.
- **A filter change sends the waiting search with it** (BS-44); the hook's `cancelPending()` has no caller left and goes.
- **The Rewards count is of the view shown, before the search** (developer); archived rewards keep their own link.
- **`_n` covers counts written as `%s points` too, not only `%d`** (BS-44, "every count that has a noun and one form"). Left alone: abbreviations ("pts"), limits ("Up to %d can be chosen.") and progress ("Checking rows… 3 of 10").

**Keeps working:** the rule for a retry after a declined payment (`is_short_retry()`) and its message; a picked reward the balance can't cover; the Pay page; a checkout request without the points; stored conditions and settings as they are.

**Not in this plan:** correcting orders already placed on WooCommerce 10.x with too few points debited; search or sorting across pages on the server; other lint warnings and PHP style errors (brief).

## Picture
From BS-44, confirmed 2026-12-28.

```
Checkout, classic and block:
  page shows 600 points, $6 off, total $4.00; the balance is now 100
  Place order -> not placed
    "Your points discount changed from $6.00 to $1.00.
     Check the new total and place your order again."
    total $9.00
  Place order -> placed at $9.00

  balance below the minimum -> the discount is taken off, total $10.00,
                               and the next Place order goes through
  balance went up           -> stopped once as well, with the new amount

Campaigns   125 campaigns   every row loaded, no false "aren't earning" warning
Rewards     121 rewards     a count is added; paging stays in the browser

Spend milestone   Spend amount [0]
                  Enter an amount above 0.        <- nothing saved
Customer role     [Wholesale VIP x]               <- the name, and it matches
Customers         1 program member                search and filter both kept
```

- **Free and Pro:** the lists and Spend amount are Pro. Checkout, counts, lint, search, and the excluded and launcher roles are in both. Role conditions and segments (BL-95) are Pro.
- **Data:** nothing stored changes.
- **Done when:** the Goal's list.

## Tasks
- [x] T1 Debit the points the block checkout shows on WooCommerce 10.x: on `woocommerce_store_api_checkout_update_order_meta`, set the discount and tax of each loyalty coupon line (`Context::is_loyalty_code()`) to the cart's current ones. Its own commit, so the changelog gets its own line — `includes/Engine/Redemption/Adapters/StoreApiAdapter.php`, `tests/php/integration/Engine/Redemption/ShownPointsTest.php` (new) [size: S]
- [x] T2 Let `RedemptionService::refuse_checkout()` take the points the page showed (null when not sent) and answer the reason with its message. It runs today's checks first, then compares `quote()`'s points; with none left it clears the points choice and totals the cart. The removed-rewards, removed-discount and unavailable-reward messages win over the new "changed from … to …" one. Add a public `Clamp` method for what a number of points buys, over its private `value_of()`, and format with `LauncherCopy::money()`. `checkout_error()` stays as it is — `includes/Engine/Redemption/RedemptionService.php`, `includes/Engine/Rewards/Clamp.php`, `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php`, `includes/Engine/Redemption/Adapters/StoreApiAdapter.php`, `tests/php/integration/Engine/Redemption/ShownPointsTest.php` [size: M]
- [x] T3 Send the points from the classic checkout: a hidden `yayloyalty_shown_points` field on `woocommerce_review_order_before_submit`, printed even when the card is hidden and redrawn with the order review; `validate()` reads it with `absint()`. Correct the class docblock, which says the points never ride on the form — `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php` [size: S]
- [x] T4 Send the points from the block checkout: register `shown_points` on `CheckoutSchema::IDENTIFIER` (undeclared data is dropped), read it in `watch_place_order()`, and in the script pass the cart's `applied` to `setExtensionData()` whenever it changes — `includes/Engine/Redemption/Adapters/StoreApiAdapter.php`, `assets/storefront/redeem-blocks.js` [size: S]
- [x] T5 Add a browser test to each checkout spec, tagged `@P-56`: the balance falls after the page is drawn, Place order stops with the notice and the new total, and the second one places the order — `tests/e2e/specs/redeem-classic-checkout.spec.ts`, `tests/e2e/specs/redeem-block-checkout.spec.ts` [size: S]
- [x] T6 Match roles through one new helper that compares both sides after `sanitize_key()`, used by the `USER_ROLE` cases of both evaluators, `member_denial()` and `is_visible()`; the other conditions keep `ConditionCompare::intersects()`. `roleOptions()` returns the same form of the slug, so a stored role shows its name — `includes/Utils/Roles.php` (new), `includes/Pro/Services/ConditionsEvaluator.php`, `includes/Pro/Services/RewardConditionsEvaluator.php`, `includes/Engine/Earning/ProgramGate.php`, `includes/Engine/Storefront/LauncherVisibility.php`, `apps/admin/src/lib/helpers/meta-options.helper.ts`, `tests/php/unit/Utils/RolesTest.php` (new), `tests/php/unit/Pro/Services/ConditionsEvaluatorTest.php`, `tests/php/unit/Pro/Services/RewardConditionsEvaluatorTest.php`, `tests/js/lib/helpers/meta-options.helper.test.ts` (new) [size: S]
- [x] T7 Load every campaign and reward through `fetchAllPages()`: one "all" query each, kept under the `['campaign', 'list']` and `['reward', 'list']` keys and in the `{ data }` shape `setPaginatedRow()` writes to. Use it in both tables, `BuiltInCampaignList` and the drawer's campaign names (whose comment on the first 100 goes), and add the Rewards count — `apps/admin/src/lib/queries/campaign.queries.ts`, `apps/admin/src/lib/queries/reward.queries.ts`, `apps/admin/src/pro/campaigns/CampaignTable.tsx`, `apps/admin/src/pro/rewards/RewardTable.tsx`, `apps/admin/src/pages/campaigns/BuiltInCampaignList.tsx`, `apps/admin/src/pages/customers/drawer/customer-drawer.campaign-names.ts`, `tests/js/lib/queries/all-rows.test.ts` (new) [size: S]
- [x] T8 Refuse a spend milestone of 0 in the form: an error on `config.spend_amount` with Referral settings' message, shown under the field, and a toast that says amount, not link — `apps/admin/src/pro/campaigns/editor/campaign-editor.form.ts`, `apps/admin/src/pro/campaigns/editor/CampaignEditorEarnMilestone.tsx`, `apps/admin/src/pro/campaigns/editor/CampaignEditor.tsx`, `tests/js/pro/campaigns/spend-amount.test.ts` (new) [size: S]
- [x] T9 Commit a waiting search when a filter changes: `useDebouncedSearchCommit` gives `flush()` in place of `cancelPending()`, called before the filter is applied, so "Clear all" and a picked segment still win. Say in `getApiErrorMessage()`'s empty `catch` why it is empty — `apps/admin/src/hooks/useDebouncedSearchCommit.ts`, `apps/admin/src/pages/customers/CustomersPage.tsx`, `apps/admin/src/pages/customers/drawer/customer-drawer.tab-query-state.ts`, `apps/admin/src/lib/api/api.ts`, `tests/js/hooks/useDebouncedSearchCommit.test.tsx` (new) [size: S]
- [x] T10 Give the `%d` counts a form for one with `_n`: members, selected and matching customers, active filters, campaigns and archived campaigns, bulk adjustments, days to expiry, edited campaigns, import summary — `apps/admin/src/pages/customers/CustomersPage.tsx`, `apps/admin/src/pages/customers/components/CustomersBulkActionBar.tsx`, `apps/admin/src/pages/customers/components/CustomersNoMatchState.tsx`, `apps/admin/src/pages/customers/components/customers-adjust-points.bulk.copy.ts`, `apps/admin/src/pages/customers/drawer/customer-drawer.panels.copy.ts`, `apps/admin/src/pages/dashboard/dashboard-page.notice-copy.ts`, `apps/admin/src/pages/dashboard/components/DashboardAnomalyPanel.tsx`, `apps/admin/src/pages/tools/tools-page.copy.ts`, `apps/admin/src/pro/campaigns/CampaignTable.tsx`, `tests/js/pages/counted-copy.test.ts` (new) [size: S]
- [x] T11 Do the same for amounts written as `%s points`, `%s entries`, `%s orders` and `%s months`: the copy functions take the number and format it themselves, with `pointsPhrase()` where the phrase stands alone. Files: the Adjust points copy (single and bulk) and its callers, the drawer's copy, activity, panels and ledger pager, the dashboard's points jump, the wizard's examples, campaign labels and performance, referral approvals, the store ledger and tier months — `apps/admin/src/pages/customers/components/customers-adjust-points.copy.ts`, `apps/admin/src/pages/customers/components/customers-adjust-points.bulk.copy.ts`, `apps/admin/src/pages/customers/components/adjust-points/`, `apps/admin/src/pages/customers/drawer/`, `apps/admin/src/pages/dashboard/`, `apps/admin/src/components/setup-wizard/`, `apps/admin/src/pro/campaigns/`, `apps/admin/src/pro/referral/approvals/approvals.copy.ts`, `apps/admin/src/pro/ledger/store-ledger.copy.ts`, `apps/admin/src/pro/tiers/TierModeCard.tsx`, `tests/js/pages/counted-copy.test.ts` [size: M]
- [x] T12 Keep WordPress's emoji script off the admin app's page: remove `print_emoji_detection_script` from `admin_print_scripts` in `admin_enqueue_scripts()`, after its page check (BL-95) — `includes/Engine/Admin/Settings.php` [size: S]
- [x] T13 Update the docs: the shown points and the 10.x coupon lines, the role helper, the "all" queries, and the flow and coverage tables — `docs/knowledge/architecture.md`, `docs/knowledge/integrations.md`, `docs/knowledge/helpers.md`, `docs/knowledge/admin-spa.md`, `docs/knowledge/e2e.md`, `docs/knowledge/testing.md` [size: S]
- [x] T14 Stop as well when the discount's money changed at the same points, compared only in the currency the request charges in (BL-97, added after the review) — `includes/Engine/Redemption/ShownDiscount.php`, `includes/Engine/Redemption/RedemptionService.php`, `includes/Engine/Redemption/Adapters/`, `assets/storefront/redeem-blocks.js` [size: S]

## Verify
- ✅ Block and classic checkout with 600 points shown: left with 100, or 50 (below the minimum), and 300 shown with 600 now, each stop once with the right notice and total; the second attempt goes through and debits the points of the total charged (integration) — proof: `yayh test run integration --id=P-56` → 14 tests pass
- ✅ With a picked reward as well: a balance that loses the reward and changes the points stops once with the reward's message, and the second attempt goes through (integration) — proof: `yayh test run integration --id=P-56` → 14 tests pass
- ✅ A page that already shows no discount while the points are still chosen is refused once, then goes through (integration) — proof: `yayh test run integration --id=P-56` → 14 tests pass
- ✅ A request without the shown points, and a retry after a declined payment, behave as before (integration) — proof: `yayh test run integration --id=P-56` → 14 tests pass
- ✅ A draft order whose loyalty coupon line holds an old amount takes the cart's discount and tax before the points are debited, prices with and without tax (integration) — proof: `yayh test run integration --id=P-56` → 14 tests pass
- ✅ `Wholesale_VIP` matches the stored `wholesale_vip` in a campaign and a reward condition, "is not" included, and through the helper the gate and the launcher call; another role doesn't, and a currency condition is compared as before (unit) — proof: `yayh test run unit` → 386 pass
- ✅ A stored role shows its name in the picker (js) — proof: `yayh test run js` → 278 pass
- ✅ 125 campaigns and 121 rewards are all loaded, and a status change writes over its row in the loaded list (js) — proof: `yayh test run js` → 278 pass
- ✅ Spend amount 0 gives the field's error and an amount above 0 doesn't; a social campaign's link error stays (js) — proof: `yayh test run js` → 278 pass
- ✅ A search typed just before a filter change is sent with it, once; "Clear all" still empties it (js) — proof: `yayh test run js` → 278 pass
- ✅ Counts read right for 1 and 2: members, campaigns, import summary, bulk adjustment, days, points (js) — proof: `yayh test run js` → 278 pass
- ✅ Balance lowered after the checkout page is drawn: Place order stops with the notice and new total, the second one places the order, classic and block (e2e) — proof: `yayh e2e run --grep @P-56` → passed
- ✅ `yayh e2e run --grep "@flow-redeem-classic-checkout|@flow-redeem-block-checkout|@flow-redeem-declined-payment|@flow-placed-redeem-cards|@flow-launcher|@flow-customer-adjust-points|@flow-tools-import|@smoke"` → exit 0
- ✅ `yayh test run unit` → exit 0
- ✅ `yayh test run integration` → exit 0
- ✅ `yayh test run js` → exit 0
- ✅ `composer test` → exit 0
- ✅ `pnpm --filter @yayloyalty/admin-page lint` → exit 0
- ✅ `./scripts/run.sh build lite` → exit 0
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ On WooCommerce 10.0.0, block checkout: apply 100 points, change them to 600 on the page and place the order. $6.00 off and 600 points debited in `wp_yayloyalty_ledger`. Then 600 shown with the balance lowered to 100: stopped once, the second order charges $9.00 and debits 100. — proof: Playwright on WC 10.0.0 → $4.00 total, 600 debited; then one stop and $9.00
- ✅ On WooCommerce 10.0.0, classic checkout: the same fall from 600 to 100 stops once, then charges $9.00 and debits 100. — proof: Playwright on WC 10.0.0 → one stop, then $9.00, 100 debited
- ✅ Checkout with the points card hidden in Design: the stop still happens, in classic and block. — proof: Playwright, card off → no card on the page, one stop in both
- ✅ The notice and the new total at 1280 and 390 px, classic and block: readable, one notice, nothing overflowing. — proof: screenshots at both widths → one notice, no overflow
- ✅ With 125 campaigns and 121 rewards: "125 campaigns", "121 rewards", searching "Reward 119" finds it, no "aren't earning points" alert, and dragging a row past the 100th is kept after a reload. — proof: Playwright → "125 campaigns", "121 rewards", found, no alert, rows 116-119 kept their new order after a reload
- ✅ New spend milestone with amount 0, Save: "Enter an amount above 0." under the field, the toast says amount, and no campaign is added to the list. — proof: Playwright → field error, amount toast, 125 campaigns before and after
- ✅ Customer with only the role `Wholesale_VIP`: hidden from the launcher when the role is picked in Design › Visibility, and earns nothing when it is in `excluded_roles`. The picker shows "Wholesale VIP" after a reload. — proof: Playwright and WP-CLI → launcher hidden, 0 points when excluded and 70 when not, picker shows "Wholesale VIP"
- ✅ Customers and a drawer tab: type a search and change a filter at once. The request carries both. — proof: request log → search and filter in one request, on both screens
- ✅ With the browser's emoji test made to fail, save a segment named "😀 VIP", reload, pick it, clear it and delete it. The page stays up. — proof: Playwright → picked, cleared, removed, no crash
- ✅ Lite build on the test site: the checkout stop in classic and block, "1 program member", and the Campaigns cards all show. — proof: Playwright on a copy without includes/Pro → one stop in both, 3 campaign cards; it had 2 members, so "1 program member" was read in Pro
- ✅ Points rate changed from 100 to 200 per $1 while the page is open, block and classic, WooCommerce 11.2.1 and 10.0.0: one stop, then $7.00. — proof: Playwright → "from $6.00 to $3.00", placed at $7.00 on the second try

## Risks
- Every checkout goes through T2 to T4. A page that sends stale points would stop an order for nothing; the field and the block's data are redrawn with each totals refresh, and a wrong stop costs one more click, since the page then carries the new value.
- A theme that replaces the checkout's payment template without its hook sends nothing, and that shop keeps today's behaviour.
- After the update, members with an excluded role written with capitals stop earning and spending, and role conditions start to match. The merchant set both, but it is a visible change, so the changelog names it.
- The reorder routes take at most 500 ids. Dragging a reward in a catalog of more than 500 rows is refused with "Could not save the new order."; until now only the first 100 rows were sent.
- Longer lists load page by page, one request per 100 rows.
- T10 and T11 change many source strings; until translated they show in English in other languages.
- Nothing new is stored, so rolling back is reverting the commits.
