---
area: testing
updated: 2026-12-28
updated_ref: 1b1810f7
covers: [tests/php/, tests/js/, tests/unit/, tests/integration/, tests/bootstrap.php, phpunit.xml.dist, phpunit-integration.xml.dist, tests/e2e/.wp-env.json]
---

# Testing

> Update when: a test layer, bootstrap, shared helper or the wp-env setup changes, or a unit in the Coverage table gets a test.

## Layers

| Layer | Run | Lives in | Setup |
|---|---|---|---|
| unit | `yayh test run unit` | `tests/php/unit/` (`tests/php/unit.xml.dist`) | PHPUnit 9 + Brain Monkey, no WordPress. Base `YayTests\Unit\TestCase` |
| integration | `yayh test run integration` | `tests/php/integration/` (`tests/php/integration.xml.dist`) | WordPress test suite + WooCommerce in wp-env's **tests** site (:9191). Start it with `yayh e2e env start` (Docker) |
| js | `yayh test run js` | `tests/js/` (`vitest.config.mjs`) | Vitest at the workspace root, node environment |
| all but e2e | `yayh test run all` | | Integration reports *skipped* when the tests site is down |

Run one test with `vendor/bin/phpunit -c tests/php/unit.xml.dist --filter <Name>`, or `yayh test run <layer> --id=<P-n>` for a plan's tests. Tag tests `@group P-n` / `@group B-n` (PHP) or `@P-n` in the `describe` name (JS); the baseline is tagged `@group baseline` / `@baseline`.

**Older suites, still in place:** `composer test` (`tests/unit/`, `tests/bootstrap.php`, hand-written WordPress shims, 70 tests) and `composer test:integration` (`tests/integration/`, inside the WordPress site this plugin is installed in, scratch table prefix `ylit_`; on Local set `YAYLOYALTY_TEST_SOCKET`). `commands.test` still runs `composer test`. Add new tests to `tests/php/` and `tests/js/`. In wp-env's tests site it needs WooCommerce and the plugin active and HPOS on (`wp wc hpos enable`); every run of the current integration suite reinstalls that site and undoes both.

## Bootstraps and shared helpers

- `tests/php/unit/bootstrap.php`: Composer autoload, `ABSPATH`, and an autoloader for `YayLoyalty\` → `includes/` (Composer autoloads only `vendor-prefixed/`).
- `YayTests\Unit\TestCase`: Brain Monkey with translation, escaping and `sanitize_key` stubs; `apply_filters()` returns its value, so a unit test runs as **Lite** (no Pro filters).
  - `given_settings( $saved )`: stubs the `yayloyalty_settings` option, `determine_locale`, `rest_sanitize_boolean`, `sanitize_text_field`, and clears `SettingsHelper`'s static cache. Anything that reads `SettingsHelper::get_settings()` or `ExpiryPolicy::current()` needs it.
  - `given_batch_mode_is_available()`: makes `batch` a runnable expiry mode, as Pro does through `yayloyalty_expiry_modes`.
- `tests/php/integration/bootstrap.php`: loads WooCommerce and `yayloyalty.php` on `muplugins_loaded`, runs `WC_Install::install()`. The plugin's own `Installer` creates its tables on `plugins_loaded`, before any test transaction. That is a fresh install, which stores the program off, so the bootstrap deletes `yayloyalty_settings` to start every test from the defaults (program on); `tests/e2e/bin/setup-env.sh` turns it on for the e2e site.
- `tests/php/integration/Engine/Redemption/FreeRewardTestCase.php`: a signed-in customer with 1,000 points and an empty cart; `reward()` stores a live Pro reward, `product()`, `pick()` runs the totals as the redeem endpoints do, `order()` builds the order checkout leaves for a free product and free shipping (optionally with a paid line), `commit_writer()`.
- `tests/php/integration/Support/SubscriptionProductStub.php`: `turn( $product_id, $type )` makes a saved product a WooCommerce Subscriptions type, which the tests site doesn't have installed.
- `tests/js/vitest.config.mjs`: aliases `@` to `apps/admin/src`, so tests import SPA modules as the app does. Stub `window.yayLoyaltyMeta` with `vi.stubGlobal` for anything reading localized data.

## Gates and how tests get past them

- **Edition:** unit tests run as Lite. Stub the Pro filter a test needs (`yayloyalty_expiry_modes`, `yayloyalty_campaign_triggers`…). Under Vitest `IS_PRO_BUILD` is false; use `vi.stubEnv( 'VITE_IS_PRO', 'true' )` and re-import for Pro paths. The integration site loads the full tree, so Pro boots.
- **Signup points:** creating a user with no current user is a self-registration, and the seeded signup campaign awards points. Integration tests that count a balance call `wp_set_current_user( 1 )` before `self::factory()->user->create()`.
- **Per-request caches:** `TierMultiplier` keeps each customer's tier and each order's snapshot for the request. A test that changes a tier between placing and completing an order fires `yayloyalty_tier_changed` for the customer (as a new request would start empty), or the change is hidden and the test passes for the wrong reason.
- **Daily limit:** `max_points_per_day` rejects 0, and a new customer may already have earned today (signup). Set it relative to `LedgerRepository::points_earned_on_site_day()` to leave an exact amount (`RenewalEarningTest::leave_today()`).
- **Partner plugins:** the tests site installs only WooCommerce. A test that needs a partner's function defines a stand-in next to it, guarded by `function_exists` (`tests/php/integration/Pro/Renewals/wcs-renewal-stub.php` for WooCommerce Subscriptions). Pro asks for the partner at call time, so the stand-in works although it loads after boot; it stays defined for the rest of the run.
- **The points discount's settings:** the booted plugin reads the row once a request, and a test run is one request. A test that changes the config and goes through a real cart or checkout clears that read first (`TaxInclusiveCheckoutTest::forget_the_points_discount()`), or the coupon follows an earlier test's settings.
- **Declined payments:** `tests/php/integration/Engine/Redemption/DeclinedPaymentTestCase.php` adds a scripted gateway (`use_gateway()`, `pay_through_the_block()`, `submit_pay_form()`). One test process is one WooCommerce request, so it builds a fresh REST server per payment: the checkout route keeps the last order it saw.
- **`Installer::install()` in a test commits:** on MariaDB `dbDelta` repeats `ALTER`s, which end the suite's transaction, so any row the test wrote stays in the tests site for good. Create nothing in such a test. Leftovers show as extra points in the first test of a run: look in `wp_yayloyalty_*` and in `wp_woocommerce_order_items`, whose rows a new order with the same id picks up.
- **Licence pause:** the bootstrap stores a placeholder key, so Pro is unpaused. A pause test deletes `yayloyalty_license_key` (the delete hook opens the pause) and restores it with `update_option`, which closes it; both roll back with the test. WooCommerce's mailer outlives the hooks each test resets, so `woocommerce_email` may not fire again: a test that needs `PauseGate`'s email filters calls `PauseGate::register_email_filters()`.
- **Transactions:** `Database\Transaction` detects the test suite's open transaction and nests with savepoints, so plugin writes roll back with each test.
- **Multisite:** a test that calls `skipWithoutMultisite()` runs only with `WP_MULTISITE=1`: `wp-env run tests-cli --env-cwd=wp-content/plugins/yayloyalty env WP_MULTISITE=1 vendor/bin/phpunit -c tests/php/integration.xml.dist --group B-23,P-55` from `tests/e2e/`.

## Traps hit while setting up

- `yayh` probes `http://localhost:9191`; inside a network sandbox the probe fails and integration is reported as down although the site is up.
- `Log::warning()` writes through `wc_get_logger()` when it exists, else `error_log()`, which Brain Monkey can't redefine. Assert "no warning" with `Functions\expect( 'wc_get_logger' )->never()`.
- `SettingsHelper::sanitize_output()` returns keys in schema order; compare whole arrays in that order.
- The e2e package in `tests/e2e/` is installed with `pnpm install --ignore-workspace`; it isn't a workspace member. wp-env pins WordPress 7.1.3 and WooCommerce 11.2.1 and sets `YAYLOYALTY_IS_DEVELOPMENT` false.

## Coverage

| unit | layer | priority | tests | source |
|---|---|---|---|---|
| `ClawbackMath::owed` | unit | critical | `tests/php/unit/Engine/Earning/ClawbackMathTest.php` @baseline | `includes/Engine/Earning/ClawbackMath.php` |
| `IdempotencyKey::compose`, `for_earn`, `for_import`, `for_adjust_run`, `for_automation`, `qualifier_of` | unit | critical | `tests/php/unit/Engine/Earning/IdempotencyKeyTest.php` @baseline @P-8 @P-13 | `includes/Engine/Earning/IdempotencyKey.php` |
| `ExpiryPolicy` date maths and `customer_expires_at` | unit | critical | `tests/php/unit/Engine/Expiry/ExpiryPolicyTest.php` @baseline | `includes/Engine/Expiry/ExpiryPolicy.php` |
| `LotService::record` open and take order | unit | critical | `tests/php/unit/Services/LotServiceTest.php` @baseline | `includes/Services/LotService.php` |
| `RewardCoupons::percent_for_cap`, `in_currency` | unit | critical | `tests/php/unit/Engine/Redemption/RewardCouponsTest.php` @baseline | `includes/Engine/Redemption/RewardCoupons.php` (fix `6342a296`) |
| Points and coupon rewards on prices entered with tax: card, order and points agree on both checkouts for home, VAT-exempt and foreign shoppers; the quote base against WooCommerce's own totals | integration | critical | `tests/php/integration/Engine/Redemption/TaxInclusiveCheckoutTest.php` @P-39 | `includes/Engine/Rewards/ContextFactory.php`, `includes/Engine/Redemption/RewardCoupons.php` |
| `SettingsHelper::get_settings`: the default names follow a language switch inside one request | unit | important | `tests/php/unit/Helpers/SettingsHelperTest.php` @P-54 | `includes/Helpers/SettingsHelper.php` |
| `SettingsHelper::validate`, `sanitize_output`, `is_valid`, `update_settings` | unit | critical | `tests/php/unit/Helpers/SettingsHelperTest.php` @baseline | `includes/Helpers/SettingsHelper.php` |
| `GuestOrders::is_past_limit` | unit | critical | `tests/php/unit/Engine/Earning/GuestOrdersTest.php` @P-24 | `includes/Engine/Earning/GuestOrders.php` |
| `GuestOrders::settle`, the claim link and the guest line | integration | critical | `tests/php/integration/Engine/Earning/GuestOrderEarningTest.php` @P-24 | `includes/Engine/Earning/GuestOrders.php`, `includes/Engine/Storefront/` |
| The claim form's proof: confirmation link, limits, one answer, weekly cap | integration | critical | `tests/php/integration/Engine/Storefront/GuestOrderClaimConfirmTest.php` @P-25 | `includes/Engine/Storefront/GuestOrderClaimRequest.php`, `includes/Engine/Storefront/AccountClaimOrder.php`, `includes/Engine/Emails/GuestOrderConfirmEmail.php` |
| `LedgerService` lot invariant, idempotent earn, correction, `import`, `adjust_once` | integration | critical | `tests/php/integration/Services/LedgerServiceTest.php` @baseline @P-8 | `includes/Services/LedgerService.php` |
| Tier points: `window_total()` override, before-refund total, closed period with restores | integration | critical | `tests/integration/Repositories/LedgerWindowTotalTest.php` @P-9 | `includes/Repositories/LedgerRepository.php` |
| Pro tier refund rule (`refund_move`, `ledger_policy`) and the evaluator per mode | unit + integration | critical | `tests/unit/Pro/TierDecisionTest.php`, `tests/integration/Services/TierEvaluatorTest.php` @P-9 (older suites: run one file at a time in wp-env) | `includes/Pro/Services/TierDecision.php`, `TierEvaluator.php` |
| Birthday bonuses 12 months apart: the next birthday (Feb 29 too), the run across an edited birthday, old year keys and a UTC+7 site, the line on save | unit + integration | critical | `tests/php/unit/Pro/Birthday/BirthdayWindowTest.php`, `tests/php/integration/Pro/Birthday/BirthdayGapTest.php`, `BirthdayNoticeTest.php` @P-45 | `includes/Pro/Birthday/` |
| The daily tier run clears gone customers, never blocks real ones, rechecks a floor's end | integration | critical | `tests/php/integration/Pro/Tiers/TierRunnerTest.php` @P-34 | `includes/Pro/Services/TierRunner.php`, `TierEvaluator.php` |
| Adjust `adjust_tier` sent only when set | js | important | `tests/js/lib/api/customer-adjust.api.test.ts` @P-9 | `apps/admin/src/lib/api/customer.api.ts` |
| `CssSanitizer::clean`: imports, outside `url()`, escape and comment bypasses, `</style`, cleaned on read | unit | critical | `tests/php/unit/Helpers/CssSanitizerTest.php` @P-15 | `includes/Helpers/CssSanitizer.php` |
| Order awards at the tier held when placed: snapshot writes, every award of one order, refunds, the daily limit | unit + integration | critical | `tests/php/unit/Pro/Services/OrderTierSnapshotTest.php`, `tests/php/integration/Pro/Tiers/OrderTierAwardsTest.php` @P-16 | `includes/Pro/Services/OrderTierSnapshot.php`, `TierMultiplier.php` |
| Renewal fallback to order points (conditions, dates, daily limit), never both, notes once | integration | critical | `tests/php/integration/Pro/Renewals/RenewalEarningTest.php` @P-16 | `includes/Pro/Renewals/` |
| Pro custom CSS printed once, after YayLoyalty styles, footer pass, no element, no licence | integration | important | `tests/php/integration/Pro/Storefront/CustomCssTest.php` @P-15 | `includes/Pro/Storefront/CustomCss.php` |
| `removedCssLines` | js | minor | `tests/js/pro/design/removed-css-lines.test.ts` @P-15 | `apps/admin/src/pro/design/removed-css-lines.ts` |
| SPA `format.helper` money, UTC dates, and schedule times across daylight saving | js | important | `tests/js/lib/helpers/format.helper.test.ts` @baseline @P-47 | `apps/admin/src/lib/helpers/format.helper.ts` |
| `ConditionMatch` and `CampaignConditionSet` match rules, v1/v2 encoding | unit | critical | `tests/php/unit/Models/CampaignConditionSetTest.php` @P-1 | `includes/Utils/ConditionMatch.php`, `includes/Models/CampaignConditionSet.php` |
| Pro `ConditionsEvaluator` all/any fold | unit | critical | `tests/php/unit/Pro/Services/ConditionsEvaluatorTest.php` @P-1 | `includes/Pro/Services/ConditionsEvaluator.php` |
| Pro `RewardConditionsEvaluator`, lazy facts | unit | critical | `tests/php/unit/Pro/Services/RewardConditionsEvaluatorTest.php` @P-1 | `includes/Pro/Services/RewardConditionsEvaluator.php` |
| Pro `RewardsPanel::redeem_offers` (who sees which reward) | integration | important | `tests/php/integration/Pro/Storefront/RewardsPanelTest.php` @P-12 | `includes/Pro/Storefront/RewardsPanel.php` |
| SPA `toConditionList`, `conditionsLabel` | js | important | `tests/js/lib/schema/condition-match.schema.test.ts` @P-1 | `apps/admin/src/lib/schema/condition-match.schema.ts` |
| Pro referral settings bounds, plain decimals only, defaults on bad stored values | unit | critical | `tests/php/unit/Pro/Referrals/ReferralSettingsTest.php` @P-3 | `includes/Pro/Referrals/ReferralSettings.php` |
| Pro referral settings REST caps and refusals | integration | important | `tests/php/integration/Pro/Controllers/ReferralSettingsRestControllerTest.php` @P-3 | `includes/Pro/Controllers/ReferralSettingsRestController.php` |
| Pro referral attribution: self-registration only, live program, existing advocate, once per friend | integration | critical | `tests/php/integration/Pro/Referrals/ReferralAttributionTest.php` @P-3 | `includes/Pro/Referrals/ReferralAttribution.php` |
| Pro referral discount on one order: an unpaid order holds it, a retry keeps it, the notice, both order storages | integration | critical | `tests/php/integration/Pro/Referrals/ReferralCartSyncTest.php`, `ReferralCouponTest.php` @P-44 | `includes/Pro/Referrals/ReferralDiscountOrders.php`, `ReferralUnpaidNotice.php` |
| Paying an order whose referral discount was used elsewhere: removed before any charge, points untouched, Pay page and Store API | integration | critical | `tests/php/integration/Pro/Referrals/ReferralPayGuardTest.php` @P-44 | `includes/Pro/Referrals/ReferralPayGuard.php` |
| Pro referral refunds: what is left against the minimum, cancel and trash, only later refunds after the payout | integration | critical | `tests/php/integration/Pro/Referrals/ReferralReversalTest.php` @P-37 | `includes/Pro/Referrals/ReferralLifecycle.php`, `ReferralQualifier.php`, `ReferralPayout.php` |
| SPA referral settings form messages and dirty-only payload | js | important | `tests/js/pro/referral/referral-settings.form.test.ts` @P-3 | `apps/admin/src/pro/referral/settings/referral-settings.form.ts` |
| Page builder `PlacementWidgets::output` shortcode or preview-only placeholder | unit | important | `tests/php/unit/Integrations/PageBuilders/PlacementWidgetsTest.php` @P-2 @P-19 | `includes/Integrations/PageBuilders/PlacementWidgets.php` |
| `PlacementOptions` values, Lite and Pro parts | unit | important | `tests/php/unit/Engine/Storefront/PlacementOptionsTest.php` @P-19 | `includes/Engine/Storefront/PlacementOptions.php` |
| Placements and the redeem card follow their options | integration | important | `tests/php/integration/Engine/Storefront/PlacementsTest.php`, `RedeemCardPlacementTest.php` @P-19 | `includes/Engine/Storefront/Placements.php`, `RedeemCard.php` |
| Placed referral link and tier card: who sees them, Pro only | integration + js | important | `tests/php/integration/Pro/Storefront/PlacedReferralLinkTest.php`, `PlacedTierProgressTest.php`, `PlacedProBlocksTest.php`, `tests/js/blocks/register-offered-blocks.test.ts` @P-28 | `includes/Engine/Storefront/Placements.php`, `apps/admin/src/blocks/index.tsx` |
| Placed redeem cards refresh without losing applied points | integration + js | critical | `tests/php/integration/Engine/Storefront/RedeemCardRefreshTest.php`, `tests/js/storefront/redeem-placed-cards.test.ts` @P-19 | `includes/Engine/Storefront/RedeemCard.php`, `assets/storefront/redeem.js` |
| Divi module slugs never equal a loyalty shortcode tag | unit | critical | `tests/php/unit/Integrations/PageBuilders/DiviModuleSlugsTest.php` @P-2 | `includes/Integrations/PageBuilders/Divi/` |
| Page builders load no builder class on a site without one | integration | critical | `tests/php/integration/Integrations/PageBuilders/PageBuildersIntegrationTest.php` @P-2 | `includes/Integrations/PageBuilders/PageBuildersIntegration.php` |
| Page builder elements print the real shortcodes, nothing live when paused | integration | important | `tests/php/integration/Integrations/PageBuilders/PlacementWidgetsTest.php` @P-2 | `includes/Integrations/PageBuilders/PlacementWidgets.php` |
| `EarningService::award_automation` once per step, gates after the key, daily limit | integration | critical | `tests/php/integration/Engine/Earning/AwardAutomationTest.php` @P-13 | `includes/Engine/Earning/EarningService.php` |
| `ExpiryReminders::CLAIM_FILTER` with the email off | integration | critical | `tests/php/integration/Engine/Expiry/ExpiryClaimFilterTest.php` @P-13 | `includes/Engine/Expiry/ExpiryReminders.php` |
| YayMatik `Adapter` award outcomes, fields, setup issue | unit | critical | `tests/php/unit/Integrations/YayMatik/AdapterTest.php` @P-13 | `includes/Integrations/YayMatik/Adapter.php` |
| YayMatik `TriggerListeners` rules, nothing hooked unless registered | unit | critical | `tests/php/unit/Integrations/YayMatik/TriggerListenersTest.php` @P-13 | `includes/Integrations/YayMatik/TriggerListeners.php` |
| SPA label of an `automation` ledger row | js | important | `tests/js/lib/helpers/ledger.helper.test.ts` @P-13 | `apps/admin/src/lib/helpers/ledger.helper.ts` |
| `Dates::site_day_to_utc` invalid day | unit | important | bug: B-1 | `includes/Utils/Dates.php` |
| `Dates` site-day and DST helpers | unit | critical | candidate | `includes/Utils/Dates.php` |
| `LotService::rebuild` / `backfill` | unit | critical | candidate | `includes/Services/LotService.php` |
| `RewardCartLines` free product lines (add, lock at 0, remove) | integration | critical | `tests/php/integration/Engine/Redemption/RewardCartLinesTest.php` @P-10 | `includes/Engine/Redemption/RewardCartLines.php` |
| `RewardShipping` rate restore and zeroing | integration | critical | `tests/php/integration/Engine/Redemption/RewardShippingTest.php` @P-10 | `includes/Engine/Redemption/RewardShipping.php` |
| `CommitWriter` free reward value (`freed_value`) | integration | critical | `tests/php/integration/Engine/Redemption/FreeRewardCommitTest.php` @P-10 | `includes/Engine/Redemption/CommitWriter.php` |
| A declined payment returns the points and a retry spends them once: ledger, cart, Pay page, Store API | integration | critical | `tests/php/integration/Engine/Redemption/DeclinedPaymentLedgerTest.php`, `CartRetryTest.php`, `PayOrderTest.php` @P-26 | `includes/Engine/Redemption/RedemptionService.php`, `CommitWriter.php`, `Reversal.php` |
| Returned points go back to the lots they came from | integration | critical | `tests/php/integration/Engine/Redemption/ReturnedLotsTest.php` @P-26 | `includes/Services/LotService.php` |
| The Reward claimed email waits for payment | integration | important | `tests/php/integration/Pro/Emails/RewardClaimedReceiptTest.php` @P-26 | `includes/Pro/Emails/ProEmails.php` |
| `FreeProductRewardHandler::quote` | integration | important | `tests/php/integration/Pro/Services/FreeProductRewardHandlerTest.php` @P-10 @P-11 (stock counting the shopper's copies, sold individually) | `includes/Pro/Services/FreeProductRewardHandler.php` |
| Flexible discount base with free rewards picked | integration | critical | `tests/php/integration/Engine/Redemption/FlexibleQuoteWithFreeRewardsTest.php` @B-3 | `includes/Engine/Redemption/RedemptionService.php` |
| A failed order gives its pending points back, stages them again on return, never once it earned | integration | important | `tests/php/integration/Engine/Earning/FailedOrderPendingTest.php` @P-35 | `includes/Engine/Earning/PendingPoints.php`, `Listeners/OrderListener.php` |
| Two requests on one order move the pending total once; the lock comes before any read | integration | important | `tests/php/integration/Engine/Earning/PendingPointsOverlapTest.php` @P-36 | `includes/Engine/Earning/PendingPoints.php` |
| An order moved to another customer earns once; its pending points move with it; refunds and milestones stay with who earned; it uses up no milestone step of its new customer (BL-83) | unit + integration | critical | `tests/php/unit/Engine/Earning/IdempotencyKeyTest.php`, `tests/php/integration/Engine/Earning/MovedOrderEarningTest.php`, `MovedOrderPendingTest.php`, `tests/php/integration/Pro/Milestones/MovedOrderMilestoneTest.php` @P-38 | `includes/Services/LedgerService.php`, `includes/Engine/Earning/PendingPoints.php`, `Listeners/OrderListener.php`, `includes/Pro/Milestones/MilestoneReconcile.php` |
| Refunds before the award: kept lines, one net row, later refunds, a full refund | integration | critical | `tests/php/integration/Engine/Earning/RefundBeforeAwardTest.php` @P-30 (Pro cases in the renewal, milestone, referral and resume tests) | `includes/Engine/Earning/KeptLines.php`, `Reversal.php` |
| A refund takes back by what the award counted: exclusions, categories or tax changed since, two awards on one order | unit + integration | critical | `tests/php/unit/Engine/Points/AwardBasisTest.php`, `tests/php/integration/Engine/Earning/RefundByAwardBasisTest.php` @P-43 | `includes/Engine/Points/BaseCalculator.php`, `includes/Engine/Earning/Reversal.php` |
| `Reversal::gift_target` (free reward refunds) | integration | critical | `tests/php/integration/Engine/Redemption/FreeRewardRefundTest.php` @P-11 | `includes/Engine/Redemption/Reversal.php` |
| `Reward::config_conflict` (free product targets) | integration | important | `tests/php/integration/Models/RewardFreeProductValidationTest.php` @P-11 @P-22 | `includes/Models/Reward.php` |
| `lookups/products` with `giveable` (the free product picker) | integration | important | `tests/php/integration/Controllers/LookupRestControllerTest.php` @P-22 | `includes/Controllers/LookupRestController.php` |
| Settings › Emails during a licence pause shows and saves the merchant's own switches | integration | critical | `tests/php/integration/Pro/Licence/PausedEmailsPageTest.php` @P-33 | `includes/Helpers/EmailsHelper.php` |
| A tier filter on a deleted tier, with tiers off or with an unusable value matches no one: list, export, Adjust points preview | integration | critical | `tests/php/integration/Controllers/CustomerTierFilterTest.php` @P-42 | `includes/Controllers/CustomerRowFilters.php` |
| A saved segment keeps a deleted tier through later saves and removes | integration | critical | `tests/php/integration/Pro/Helpers/CustomerSegmentsHelperTest.php` @P-42 | `includes/Pro/Helpers/CustomerSegmentsHelper.php` |
| A segment on a deleted tier, or with tiers off: its tier is sent, the page says why it is empty; the Delete tier dialog lists it | js | important | `tests/js/pro/customers/segment-deleted-tier.test.tsx`, `tests/js/pro/tiers/tier-delete-segments.test.tsx` @P-42 | `CustomersPage.tsx`, `CustomersTierFilter.tsx`, `TierCatalog.tsx` |
| `customers/export` (ids in list order, then their rows) | integration | important | `tests/php/integration/Controllers/CustomerExportRestControllerTest.php` @P-23 | `includes/Controllers/CustomerExportRestController.php` |
| Bulk Adjust points: each customer once, a changed count confirmed again, a retry under the same run id | js | critical | `tests/js/pages/customers/bulk-adjust-once.test.tsx` @P-40 | `apps/admin/src/pages/customers/customers-page.matching-customers.ts`, `customers-page.bulk-actions.ts` |
| `POST customers/{id}/adjust` with a repeated `run_id`: one row, one email | integration | critical | `tests/php/integration/Controllers/CustomerRestControllerTest.php` @P-40 | `includes/Controllers/CustomerRestController.php` |
| Manual points over 9 digits: refused before the cast, nothing written | integration | critical | `tests/php/integration/Controllers/CustomerRestControllerTest.php`, `OrderPointsRestControllerTest.php` @P-46 | `includes/Controllers/Schemas/CustomerRouteArgs.php`, `OrderPointsRouteArgs.php` |
| The same limit in the Adjust points dialog and the order's Loyalty points box | js | important | `tests/js/pages/customers/adjust-points-limit.test.ts`, `tests/js/admin/order-missing-points.test.ts` @P-46 | `apps/admin/src/pages/customers/components/customers-adjust-points.form-state.ts`, `assets/admin/order-missing-points.js` |
| A reason over 500 or a campaign or reward name over 191 characters: refused with the limit, nothing written; exactly the limit saves whole | integration | important | `tests/php/integration/Controllers/CustomerRestControllerTest.php`, `CampaignRestControllerTest.php`, `RewardRestControllerTest.php` @P-49 | `includes/Controllers/` |
| The same limits in the editors, the Free Rewards screen and the Adjust points dialog, emoji counted as one | js | important | `tests/js/lib/schema/name-limit.test.ts`, `tests/js/pages/rewards/built-in-reward-name-limit.test.tsx`, `tests/js/pages/customers/adjust-reason-limit.test.tsx` @P-49 | `apps/admin/src/lib/helpers/text.helper.ts` |
| `fetchCustomersForExport` (every customer once, past 50,000) | js | important | `tests/js/pages/customers/customers-page.export.test.ts` @P-23 | `apps/admin/src/pages/customers/customers-page.export.ts` |
| `csvField` (formulas written as text), `toCsv` (separator) | js | important | `tests/js/lib/helpers/csv.helper.test.ts` @BL-60 @P-51 | `apps/admin/src/lib/helpers/csv.helper.ts` |
| `CouponProvider::drop_stale_rewards` | integration | important | `tests/php/integration/Engine/Redemption/RewardShippingTest.php` @P-11 | `includes/Engine/Redemption/CouponProvider.php` |
| `CouponProvider::label`: a stored script prints as text in the classic totals | integration | critical | `tests/php/integration/Engine/Redemption/CouponLabelTest.php` @P-31 | `includes/Engine/Redemption/CouponProvider.php` |
| `Text::name` through the reward and campaign routes | integration | critical | `tests/php/integration/Controllers/RewardRestControllerTest.php`, `CampaignRestControllerTest.php` @P-31 | `includes/Utils/Text.php` |
| `ToolsImportRestController` preview and apply | integration | critical | `tests/php/integration/Controllers/ToolsImportRestControllerTest.php` @P-8 | `includes/Controllers/ToolsImportRestController.php` |
| `parseImportCsv` (commas, semicolons, letters not in UTF-8), `importIdForRows` | js | important | `tests/js/lib/tools-import.csv.test.ts` @P-8 @P-51 | `apps/admin/src/pages/tools/tools-import.csv.ts` |
| Import errors file: English columns, each note, the upload's separator, also after an expired session | js | important | `tests/js/pages/tools/import-errors-file.test.tsx` @P-51 | `apps/admin/src/pages/tools/ToolsImportPreview.tsx` |
| Saved settings and design still shown 10 and 60 minutes later | js | important | `tests/js/lib/queries/saved-settings-stay.test.tsx` @P-32 | `apps/admin/src/lib/queries/settings.queries.ts`, `design.queries.ts` |
| Expired session: nonce renewed (also by heartbeat) and sent again once, a 401 told apart, one message for many failed saves, blocked and unreadable answers | js | critical | `tests/js/lib/api/session.test.ts` @P-41 | `apps/admin/src/lib/api/api.ts`, `session.ts`, `session-notice.tsx` |
| Expired session mid-action: Approvals, CSV import and bulk archive keep the input and add no second message | js | important | `tests/js/pro/referral/approvals-expired-session.test.tsx`, `tests/js/pages/tools/import-expired-session.test.tsx`, `tests/js/pro/campaigns/bulk-archive-expired-session.test.tsx` @P-41 | `ApprovalsTab.tsx`, `tools-import.use-import.ts`, `CampaignArchiveDialog.tsx` |
| Every screen that shows points refreshes after a referral decision (also a refused one), Adjust points and an import (also when partly failed or the answer is lost) | js | important | `tests/js/lib/queries/points-views-refresh.test.tsx` @P-52 | `apps/admin/src/lib/queries/customer.queries.ts` |
| A checkout whose points discount changed stops once, in points or in money, classic and block, also with rewards, a retry, another currency or nothing shown; a draft order's old coupon line is refreshed | integration | critical | `tests/php/integration/Engine/Redemption/ShownPointsTest.php` @P-56 | `includes/Engine/Redemption/RedemptionService.php`, `Adapters/` |
| A role with capitals matches its stored form, in conditions, excluded roles, the launcher and the picker | unit, js | important | `tests/php/unit/Utils/RolesTest.php`, `tests/php/unit/Pro/Services/ConditionsEvaluatorTest.php`, `RewardConditionsEvaluatorTest.php`, `tests/js/lib/helpers/meta-options.helper.test.ts` @P-56 | `includes/Utils/Roles.php` |
| `LedgerService::refund_earn`, `expire`, `restore_refund` | integration | critical | candidate | `includes/Services/LedgerService.php` |
| `EarningService` award-points clamp, `points_left_today` | unit | critical | candidate | `includes/Engine/Earning/EarningService.php` |
| `AbstractRestController::get_write_args` (mass assignment) | unit | critical | candidate | `includes/Controllers/AbstractRestController.php` |
| Settings and design REST permissions | integration | critical | candidate | `includes/Controllers/SettingsRestController.php`, `DesignRestController.php` |
| `DiscountRewardHandler::quote`, `coupon_props` | unit | critical | candidate | `includes/Pro/Services/DiscountRewardHandler.php` |
| `BaseCalculator::compute` exclusions and tax | unit | important | candidate | `includes/Engine/Points/BaseCalculator.php` |
| `CapPolicy::apply` | unit | important | candidate | `includes/Engine/Points/CapPolicy.php` |
| `ProgramGate::check` order | unit | important | candidate | `includes/Engine/Earning/ProgramGate.php` |
| `DailyEarningLimit::clamp`, `left_today` | unit | important | candidate | `includes/Pro/Services/DailyEarningLimit.php` |
| `ConfigSpec`, `ConditionValueRules` | unit | important | candidate | `includes/Utils/` |
| `Json::decode`, `decode_list` | unit | important | candidate | `includes/Utils/Json.php` |
| `SessionIntent` | unit | important | candidate | `includes/Engine/Redemption/SessionIntent.php` |
| `DesignCoercion::coerce`, `DesignHelper::update_design` | unit | important | candidate | `includes/Helpers/` |
| `LauncherVisibility::is_visible` | unit | important | candidate | `includes/Engine/Storefront/LauncherVisibility.php` |
| `EmailThrottle` | unit | important | candidate | `includes/Engine/Emails/EmailThrottle.php` |
| A segment name keeps its first 60 letters in any language and is stored; a real duplicate is refused | integration | important | `tests/php/integration/Pro/Helpers/CustomerSegmentNameTest.php` @P-50 | `includes/Pro/Helpers/CustomerSegmentsHelper.php` |
| The Segment name field stops at 60 letters, and waits for an input method to finish | js | important | `tests/js/pro/customers/segment-name-limit.test.tsx` @P-50 | `apps/admin/src/pro/customers/CustomersSaveSegmentDialog.tsx` |
| `CustomerSegmentsHelper`: the limit of 50 segments | unit | important | candidate | `includes/Pro/Helpers/CustomerSegmentsHelper.php` |
| `Installer::maybe_upgrade` lock | integration | important | candidate | `includes/Database/Installer.php` |
| `Capabilities::migrate`, `defaults` | integration | important | candidate | `includes/Access/Capabilities.php` |
| `RegisterFacade::use_mo_file_for_script_translations` | integration | medium | `tests/php/integration/Engine/Register/ScriptTranslationsTest.php` @P-53 | `includes/Engine/Register/RegisterFacade.php` |
| `keepEnglishRuleForUntranslatedPlurals` | js | medium | `tests/js/lib/untranslated-plurals.test.ts` @P-53 | `apps/admin/src/lib/untranslated-plurals.ts` |
| `ActDeact::deactivate` | integration | high | `tests/php/integration/Engine/ActDeactTest.php` @P-55 (the network tests with `WP_MULTISITE=1`) | `includes/Engine/ActDeact.php` |
| SPA `api.ts` plain-permalink URLs, error messages | js | important | candidate | `apps/admin/src/lib/api/api.ts` |
| SPA `fetchAllPages`: every campaign and reward is loaded, and a status change writes over its row | js | important | `tests/js/lib/queries/all-rows.test.ts` @P-56 | `apps/admin/src/lib/api/paginated.ts` |
| A search typed just before a filter change goes out with it, once | js | important | `tests/js/hooks/useDebouncedSearchCommit.test.tsx` @P-56 | `apps/admin/src/hooks/useDebouncedSearchCommit.ts` |
| Counts read right for 1 and 2 | js | medium | `tests/js/pages/counted-copy.test.ts` @P-56 | `apps/admin/src/pages/`, `src/pro/campaigns/campaign-labels.ts` |
| A spend milestone of 0 is refused in the form | js | important | `tests/js/pro/campaigns/spend-amount.test.ts` @P-56 | `apps/admin/src/pro/campaigns/editor/campaign-editor.form.ts` |
| SPA expiry settings form | js | important | candidate | `apps/admin/src/pages/settings/expiry-settings.form.ts` |
| SPA setup wizard: only changed point names are sent, an emptied one shows its suggestion | js | important | `tests/js/components/setup-wizard/setup-wizard.form.test.ts` @P-54 | `apps/admin/src/components/setup-wizard/setup-wizard.form.ts` |
| Lite build fails when `src/pro/` code is left in it, and names the files | js | important | `tests/js/build/lite-without-pro.test.ts` @P-48 | `apps/admin/vite.lite-without-pro.ts` |

## Open questions from the scouts

- `LotService::rebuild` with a positive balance and no positive ledger rows opens no lot, so SUM(open) ≠ balance; its docblock says the oldest lot absorbs the gap.
- `ConfigSpec` `int` / `number` accept `INF` when no max is set (`ConditionValueRules::is_int_like`).
- `Installer::acquire_lock` never reclaims a lock row whose value is 0 or non-numeric.
- `SettingsHelper::sanitize_output` reads a corrupt stored limit of 0 as "no limit".
- `formatWPCurrency` prints `NaN` for an unparsable string.
