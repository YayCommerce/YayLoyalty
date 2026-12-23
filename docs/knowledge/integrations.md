---
area: integrations
updated: 2026-11-25
updated_ref: e7ef27b
covers: [includes/Integrations/, includes/Pro/Integrations/, includes/Pro/Renewals/, includes/Engine/ActDeact.php, includes/Engine/Redemption/Adapters/, includes/Utils/CurrencyRate.php, includes/Utils/WooOrders.php]
---

# Integrations

> Update when: a WooCommerce surface, a compatibility declaration or a partner-plugin integration changes.

## WooCommerce

| Surface | Status | File |
|---|---|---|
| HPOS | Declared compatible (`custom_order_tables`) on `before_woocommerce_init`. Orders go through `wc_get_order` and the order API. `WooOrders::is_hpos()` only picks admin link shapes. HPOS trashing doesn't fire `status_changed`, so reversal also hooks `woocommerce_trash_order` | `includes/Engine/ActDeact.php`, `includes/Utils/WooOrders.php` |
| Block checkout | Supported through the Store API (`StoreApiAdapter`: cart extension data under namespace `yayloyalty`, update callback `yayloyalty-redeem`, slot fill in `assets/storefront/redeem-blocks.js`). Declared compatible (`cart_checkout_blocks`) on `before_woocommerce_init` | `includes/Engine/Redemption/Adapters/StoreApiAdapter.php`, `includes/Engine/ActDeact.php` |
| Classic checkout and cart | Card rendered as a `<tr>` before the order total; commit on `woocommerce_checkout_order_processed` | `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php` |
| Coupons | Virtual loyalty coupons through `woocommerce_get_shop_coupon_data`; applied after every real coupon. Pro's referral coupon `yl-referral-{id}` is a merchant-style virtual coupon in base currency, applied just before the loyalty ones and never next to an individual-use coupon | `includes/Engine/Redemption/CouponProvider.php`, `includes/Pro/Referrals/ReferralCoupon.php`, `includes/Pro/Referrals/ReferralCartSync.php` |
| Emails | `WC_Email` subclasses, `woocommerce_email_classes`, group `yayloyalty_points`, theme-overridable templates | `includes/Engine/Emails/` |
| My Account | Endpoint `my-points`, and Pro's `referrals` after it while the referral program is live | `includes/Engine/Storefront/AccountMyPoints.php`, `includes/Pro/Storefront/AccountReferrals.php` |
| Admin order screen | Missing-points column and filter (HPOS and legacy hooks); loyalty coupon removal with optional points restore | `includes/Engine/Admin/OrderMissingPoints.php`, `includes/Engine/Admin/OrderCouponRemoval.php` |
| Block themes | Product earn message also on `render_block_woocommerce/product-price` | `includes/Engine/Storefront/ProductEarnMessage.php` |
| Action Scheduler | Daily jobs `yayloyalty_expiry_run` and Pro's `yayloyalty_birthday_run` and `yayloyalty_referral_run`. Nothing expires, and no held referral is paid, without Action Scheduler | `includes/Engine/Expiry/ExpiryRunner.php` |

Meta saves under HPOS: `PendingPoints::save_meta` turns off `woocommerce_orders_table_datastore_should_save_after_meta_change` for the save, so a meta write doesn't re-run a full order save and re-fire status hooks.

## Partner plugins

Every integration is detected by a constant the partner defines before YayLoyalty boots, and names the partner's classes only inside the partner's own hooks. Autoloading an adapter that extends a partner class without the partner active is a fatal.

| Plugin | Detected by | What it does | File |
|---|---|---|---|
| YayMail | `YAYMAIL_VERSION` ≥ 4.4.7, `YaymailPluginAdapter` exists and is licensed | Registers designable templates and shortcodes for each loyalty email on `yaymail_register_emails` / `yaymail_register_shortcodes`. Pro adds its emails through `yayloyalty_yaymail_register_emails` | `includes/Integrations/YayMail/YayMailIntegration.php`, `includes/Pro/Integrations/YayMail/` |
| YayPricing | `YAYDP_VERSION` ≥ 3.5.8 | Six loyalty conditions on `yaydp_register_conditions`. `LoyaltyCouponRerun` re-runs `calculate_totals()` once when the loyalty coupon set changed, because YayPricing skips an unchanged cart signature. Lines a reward adds at 0 are filtered out of YayPricing's cart on `yaydp_init_cart_items` (`skip_reward_lines`); marking them YayPricing `is_extra` would make it delete them | `includes/Integrations/YayPricing/` |
| YayMatik | Its own hook `yaymatik_register` only (Extension API 1.1); no `class_exists` | Registers the `yayloyalty` module in both editions: points balance and tier fields, three triggers, the Award points action and four templates. `Declarations` mirrors YayMatik's scaffold, so ids, keys, labels and templates never change; `Adapter` answers its callbacks; `TriggerListeners` turns YayLoyalty events into `yaymatik_fire` and is attached only after the module registered | `includes/Integrations/YayMatik/` |
| YayCurrency | `YAY_CURRENCY_VERSION` | Answers `yayloyalty_currency_rate` (the order's saved rate, else the live rate); snapshots the rate on non-base orders; stops YayCurrency converting loyalty coupons twice; skips conversion on `yayloyalty/v1` REST so the SPA sees base currency | `includes/Integrations/YayCurrency/YayCurrencyIntegration.php` |
| WooCommerce Subscriptions (Pro) | `function_exists( 'wcs_order_contains_renewal' )`, asked at call time, not boot | Offers the renewal campaign (`YayLoyaltyPro::has_subscriptions()`, localized to the SPA as `has_subscriptions`) and awards it on completed renewal orders. The handler is always registered; without WooCommerce Subscriptions stored renewal campaigns never fire. A refund claws the renewal row back through its order id | `includes/Pro/Renewals/` |
| YayCommerce AdminShell | Composer package, scoped | Shared menu, licence screens, version election between Yay plugins | `YayLoyaltyPluginAdapter.php`, see [build-release.md](build-release.md#the-admin-shell-and-vendor-prefixed) |
| Elementor | Its own hooks only (`elementor/widgets/register`, `elementor/elements/categories_registered`, `elementor/preview/enqueue_styles`) | Four classic widgets (Points balance, Ways to earn, Ways to redeem, Redeem card) in a YayLoyalty category | `includes/Integrations/PageBuilders/Elementor/` |
| Bricks (theme) | `init` at 11, after Bricks loads `\Bricks\Element` at 10; skipped without `\Bricks\Elements` | The same four as elements, registered with their class (Bricks otherwise takes the last declared class); category label through `bricks/builder/i18n` | `includes/Integrations/PageBuilders/Bricks/` |
| Divi 4 (theme) | `et_builder_ready` | The same four as modules with partial Visual Builder support (PHP render over `et_fb_ajax_render_shortcode`), named "YayLoyalty …" since Divi 4 has no module groups. Slugs are `yayloyalty_divi_*`: Divi registers each slug as a shortcode, so one equal to a loyalty shortcode tag would replace it and recurse | `includes/Integrations/PageBuilders/Divi/` |

The page builders differ from the plugins above: Bricks and Divi are themes, which load after YayLoyalty boots, so they are never detected by constant; only their hooks are added. Every element prints its shortcode through `PageBuilders/PlacementWidgets::output()`, which shows a placeholder (the account tab's state card, `templates/account-rewards-state.php`) only when the placement is empty in a builder preview.

YayMatik details:
- **Two emails for one event.** The WooCommerce "Points earned" email keeps going out beside a workflow's own; a merchant who uses the "Points balance email" template turns it off. A workflow's award itself sends no YayLoyalty email.
- **"Points expiring soon" can move to a workflow** (YayMatik feature `yayloyalty_points_expiring_email`, declared only when `Module::feature()` exists). `Handover` filters `woocommerce_email_enabled_yayloyalty_points_expiring_soon` and returns false only for a send (the email's object is a `WP_User`) while `YayMatik::is_replaced()` is true; the claim and the Emails page call `is_enabled()` with no object, so they keep the merchant's switch. The trigger fires either way, and a skipped send logs no "Expiry reminder sent". "Create with YayMatik" opens `Handover::points_expiring_draft()`, the email rebuilt from its settings as merge tags (`{expiry_date}` becomes "in {{ trigger.days_left }} days": the trigger has no date; `{site_url}`, `{site_address}` and `{store_email}` become their current values, since `{{ site.url }}` is the full URL and WooCommerce's is the host). `Handover` adds `handover` (`Handover::state()`) to that email's row through `yayloyalty_email_row`; without a YayMatik that has `handover()` the key is absent. The SPA shows it in a dismissible banner above the Emails table (`components/integrated/YayMatik/`). `trigger_active` in that state covers a workflow that uses the trigger without being handed the email: with the email switched off, the banner says a workflow may still email customers.
- **Expiry reminders** are claimed with the WooCommerce email off only when an active workflow uses `yayloyalty_points_expiring`. `TriggerListeners::is_claiming_reminders()` asks `\YayMatik\Extension\YayMatik::is_trigger_active()`, guarded with `is_callable()` because an older YayMatik lacks it; not callable means claim. With the email on they are always claimed.
- **"Customer reached a tier"** fires only for an upward move with the reason `earn`, `adjustment` or `manual`, and never for a CSV import or a tier whose threshold is 0 (the starting tier). A customer who drops and climbs back starts it again. On Lite, or with tiers off, `setup_issue` makes YayMatik refuse Activate. Its texts say "PRO" because `scripts/validate-build.php` fails a Lite zip on the word "Pro".
- **"Customer earned points"** fires for every positive EARN row except a tier entry bonus. Its payload carries the ledger row's id as `event_id`, because YayMatik counts equal payloads in one request once; it is not a fact, so workflows never see it.

## Multi-currency

Amounts stay in the order currency. `ContextFactory::to_base_factor` (filter `yayloyalty_context_to_base_factor`) converts to base for points math, defaulting to the inverse of `CurrencyRate::rate()`, which is 1.0 without an integration. `CurrencyRate::base_decimals()` reads `woocommerce_price_num_decimals` because YayCurrency filters `wc_get_price_decimals()`.
