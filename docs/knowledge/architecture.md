---
area: architecture
updated: 2026-12-04
updated_ref: 73d7ad78
covers: [yayloyalty.php, YayLoyaltyPluginAdapter.php, includes/YayLoyalty.php, includes/Access/, includes/Database/, includes/Models/, includes/Repositories/, includes/Services/, includes/Controllers/, includes/Engine/, includes/Enums/, includes/Pro/YayLoyaltyPro.php, includes/Pro/Referrals/, includes/Pro/Social/, includes/Pro/Repositories/, includes/Pro/Database/, includes/Pro/Controllers/, includes/Pro/Enums/, includes/Pro/Models/, includes/Pro/Birthday/, includes/Pro/Helpers/, includes/Pro/Emails/, includes/Pro/Services/, includes/Pro/Storefront/, includes/Pro/Privacy/, assets/storefront/]
---

# Architecture

> Update when: the boot order, a table, option or meta key, a REST route, a writer of ledger or customer rows, or a Pro seam changes.

## Boot

`yayloyalty.php` defines the `YAYLOYALTY_*` constants, registers an autoloader for `YayLoyalty\` → `includes/`, loads `vendor/autoload.php` and the un-namespaced `YayLoyaltyPluginAdapter.php`. Then, on `plugins_loaded`:

| Priority | What | Where |
|---|---|---|
| 5 | Scoped `AdminShell::boot()` + `register_plugin(new YayLoyaltyPluginAdapter())`: the shared YayCommerce menu, licence screens, version election between Yay plugins | `yayloyalty.php` |
| 10 | `plugin_init`: bail with a notice if `WC()` is missing; hook `ActDeact::before_woocommerce_init` (HPOS declaration); `YayLoyalty::initialize()`; textdomain | `yayloyalty.php` |
| 20 | `Installer::maybe_upgrade` and `Capabilities::migrate`, outside the WC guard so REST, cron and WP-CLI upgrade too | `yayloyalty.php` |

A second copy of the plugin (both editions active) defines `plugin_init` first; the later one loads `includes/Fallback.php` and deactivates itself on `admin_init`.

`YayLoyalty::__construct` (`includes/YayLoyalty.php`) is the composition root, in this order:
1. `RestAPI`, `RegisterFacade`, `Admin\Settings`, `Emails`, the YayMail, YayCurrency and YayPricing integrations.
2. `if ( self::is_pro() ) YayLoyaltyPro::boot();` — the only place Lite names Pro. `is_pro()` is `class_exists`, not a licence check.
3. `SessionIntent`, `RedemptionService::build()`, the earning listeners, `ExpiryRunner`, storefront placements and My Account.
4. Admin only: `ReviewPointsNote`, `OrderCouponRemoval`, `OrderMissingPoints`. Front end only: `Launcher`.

**Order is load-bearing.** `RedemptionService::build()` applies `yayloyalty_redemption_gates` and `yayloyalty_register_reward_handlers` once, and `EarningService::build()` applies `yayloyalty_earning_gates` once. A Pro hook attached after them is never seen. The redemption adapters and `CouponProvider` are not behind `is_admin()` because Store API requests aren't admin requests.

## Layers and who writes what

| Layer | Rule | Example |
|---|---|---|
| `Models/` | Typed rows (`from_row`, `to_row`, `to_array` in snake_case). Never touch the DB. Money is a string. | `includes/Models/AbstractModel.php` |
| `Repositories/` | All SQL for exactly one table, via `$wpdb`; throw `QueryException`; never open a transaction. Ledger and customer meta repos are append-only, except `reassign_user()` for a privacy erase. | `includes/Repositories/AbstractRepository.php` |
| `Services/` | Cross-table invariants. | `includes/Services/LedgerService.php` |
| `Controllers/` | REST, `yayloyalty/v1`. | `includes/Controllers/BaseRestController.php` |
| `Engine/` | WooCommerce-facing behaviour: earning, redemption, expiry, emails, storefront, admin order screens. | `includes/Engine/` |

- **`LedgerService` is the only writer of ledger rows, balances, lots and lot allocations** (lots through `LotService`, which only it constructs). It is constructed in exactly seven places, listed in its docblock: `Engine/RestAPI.php`, `Engine/Earning/EarningService.php`, `Engine/Earning/Reversal.php`, `Engine/Expiry/ExpiryRunner.php`, `Engine/Redemption/RedemptionService.php`, Pro `Services/TierEvaluator.php` and `Engine/Privacy/PersonalDataEraser.php`. It fires `yayloyalty_ledger_recorded` after each row.
- Other `customers` columns are written outside it on purpose: pending points (`PendingPoints` → `CustomerRepository::apply_pending_delta`), expiry clearing (`ExpiryRunner` → `clear_expiry`), birthdays (Pro `BirthdayFields` → `set_birthday`), and row creation on `user_register` (`CustomerActivityListener`). Never the balance.
- `TierEvaluator` (Pro) is the only writer of the customer tier columns; it runs after the ledger commit. Every mode qualifies on tier points (`LedgerRepository::window_total()`, the ledger's `counts_toward_tier` or the row's type), not `customers.lifetime_earned`. [The decision record](../decisions/2026-11-04-tier-evaluator-sole-writer.md) says why.
- `CustomerReader` is the read-only interface handed to code that must not write (the redemption quote path).
- `Database\Transaction::run()` is the only place that opens, commits or rolls back a transaction; it nests with savepoints, detects a foreign (WooCommerce) transaction and offers `after_commit()`. Emails and `yayloyalty_points_awarded` fire after commit.
- Ledger idempotency: every system row carries an `idempotency_key` built by `Engine\Earning\IdempotencyKey` (`{type}:{user}:{reftype}:{refid}:{qualifier}`, max 96 chars) behind a UNIQUE index. A repeat is `Outcome::DUPLICATE`: nothing written, nothing thrown. Manual adjustments carry no key on purpose; an imported CSV row does: `IdempotencyKey::for_import()` (`adjust:{user}:import:{import id}:import`, the import id being a 53-bit hash of the file's parsed rows made in the SPA), written by `LedgerService::import()`, so a retried chunk or a re-uploaded file writes each customer's row once.

## Storage

**Tables** (`{$wpdb->prefix}yayloyalty_<slug>`, names from `Utils\Table::name()`; schemas in `includes/Database/Schema/`):

| Slug | Holds |
|---|---|
| `customers` | Per-user aggregates: balance, lifetime, pending, `expires_at`, birthday |
| `ledger` | Append-only points events, `balance_after` chain, unique `idempotency_key`. Nullable `counts_toward_tier`: a manual adjustment's tier-points choice; NULL means by type |
| `lots`, `lot_allocations` | Expiry batches and what each spend took from them. Invariant: `SUM(open remaining) = max(0, balance)` |
| `campaigns`, `rewards` | Earn rules and redeemable rewards; unique `slug`, `is_builtin`. `conditions` is one list with a match, all or any (`Utils/ConditionMatch.php`): an `all` list, or none, is stored in the 1.0.0 `{"schema_version":1,"items":[…]}` list envelope, an `any` list in the same envelope plus `"match":"any"` at `schema_version` 2. The models and REST read either shape and always serve `{ match, conditions }` |
| `customer_meta` | Append-only activity timeline (`meta_key` is the event type) |
| `redemptions` | One row per applied reward; `value`/`base_value` decimal(19,4), `rate_snapshot` decimal(19,10). Only `Engine\Redemption\CommitWriter` inserts |
| `tiers` | Lite's table, so a site keeps its tiers after a move to Lite. `Installer::install()` seeds Bronze, Silver and Gold through `TierRepository::seed_defaults()` only while the table holds no row at all, deleted rows included. Soft-deleted (`deleted_at`). Schema `Database/Schema/TiersTable.php` |
| `referrals` (Pro only) | One row per referred friend: advocate, friend (unique), the code used, `status` (`Pro/Enums/ReferralStatus.php`), a `terms` JSON snapshot of the settings at signup, `coupon_expires_at`, `first_order_id`, `hold_until`. Schema `Pro/Database/ReferralsTable.php`, SQL `Pro/Repositories/ReferralRepository.php` |

**Upgrades.** `Installer::maybe_upgrade()` runs `install()` whenever option `yayloyalty_db_version` !== `YAYLOYALTY_VERSION`, under an `add_option` mutex (`yayloyalty_upgrading`, reclaimed after 60 s). `install()` = `dbDelta` per schema → seed built-in campaigns and the "Points discount" reward → `Capabilities::install()` → `run_migrations()` → `verify()` (logs columns and indexes dbDelta skipped) → on a fresh install (no `yayloyalty_db_version` and no `yayloyalty_settings` yet) store `enabled: false`, so the program stays off until the setup wizard's finish turns it on → stamp the version last. The `enabled` default stays `true`, so updating sites that never saved the switch keep running. `includes/Fallback.php` re-runs the install when Pro replaces Lite by storing the version `'0'`, never by deleting it, so that switch never counts as fresh. While it is off, the dashboard shows the `program_off` notice, built outside the cached payload (`DashboardNotices::program_off()`). There is no per-migration version, so every migration must be idempotent. `dbDelta` never drops, so dropped indexes are removed in `run_migrations()`.

**Options:** `yayloyalty_settings` (`SettingsHelper`), `yayloyalty_design` (`DesignHelper`), `yayloyalty_reviewed`, `yayloyalty_setup_completed`, `yayloyalty_db_version`, `yayloyalty_caps_version`, `yayloyalty_expiry_applied_signature`, `yayloyalty_rewrite_version`, and Pro's `yayloyalty_customer_segments`, `yayloyalty_referral_settings` (`Pro/Referrals/ReferralSettings.php`) and `yayloyalty_pro_db_version`.

**Pro tables.** Pro adds its schemas through `yayloyalty_table_schemas`, so every Lite version bump installs them too. Activation runs before Pro boots and `maybe_upgrade()` skips while `yayloyalty_db_version` is current, so `Pro/Database/ProInstaller.php` keeps its own stamp, `yayloyalty_pro_db_version`, and runs `Installer::install_locked()` (the same mutex) once per version; it stamps only once the table exists. A site downgraded to Lite keeps the table, unused.

**Order meta:** `_yayloyalty_points_pending`, `_yayloyalty_points_released_at`, `_yayloyalty_points_earned`, `_yayloyalty_campaign_id` (`Engine/Earning/PendingPoints.php`); `_yayloyalty_points_redeemed`, `_yayloyalty_redeem_value` (`CommitWriter`).

**Order item meta:** `_yayloyalty_reward_id`, `_yayloyalty_original_price` on a free product line (`RewardCartLines`); `_yayloyalty_free_shipping_reward`, `_yayloyalty_original_cost`, `_yayloyalty_original_taxes` on a shipping line (`RewardShipping`).

**User meta:** `_yayloyalty_opted_out`, `_yayloyalty_email_sends` (`EmailThrottle`), `yayloyalty_dashboard_dismissed`, `_yayloyalty_erased_at` (`Engine/Privacy/ErasedAccount.php`: when the account's loyalty data was erased), Pro's `yayloyalty_birthday_month` / `_day`.

**Cookies:** Pro's `yayloyalty_ref` (`CODE.<visit unix time>` from a `?yl_ref=` link, so signup is checked against the current cookie window; HttpOnly, SameSite=Lax, cleared at signup) — `Pro/Referrals/ReferralAttribution.php`.

**Transients:** `yayloyalty_dashboard_v2_<range>` (5 min, only above 10,000 members; flushed on every ledger and campaign write; bump the key when the payload shape changes) — `Services/Dashboard/DashboardCache.php`.

**WC session:** `yayloyalty_redeem_points`, `yayloyalty_redeem_rewards`, `yayloyalty_redeem_dropped` (`Engine/Redemption/SessionIntent.php`); `yayloyalty_shipping_before_reward` (`Engine/Redemption/RewardShipping.php`).

## Privacy

Tools › Export and Erase Personal Data (`Engine/Privacy/`, registered in `yayloyalty.php`). Both find the account by email, plus any deleted account whose `account_deleted` snapshot kept that email, in any case (`CustomerMetaRepository::user_ids_by_deleted_email()`).

- **Erase detaches, never deletes.** `LedgerService::detach_customer()` moves the record to a fresh anonymous id (`Utils/AnonymousId.php`: from 9×10¹⁵, below 2⁵³ so the SPA's numbers hold it) in one transaction under the customer lock: `customers` (birthday, referral code and pending cleared), `ledger` (the key's user segment and a user reference rewritten, notes cleared), `lots`, `redemptions`, `customer_meta` (snapshot name, email and adjustment notes blanked). Point values never change, so every store total stays the same. `yayloyalty_customer_detached( $user_id, $anonymous_id )` fires inside the transaction; Pro's `Pro/Privacy/PrivacyReferrals.php` rejects the user's open referrals as advocate and their `pending` one as friend (`erased`), then moves both sides; an `on_hold` referral whose friend is erased stays held, so the advocate is still paid. A table keyed by user id must join `detach_customer()`.
- **Every identity fallback reads "Erased customer"** for an anonymous id (`CustomerMetaRepository::deleted_identity()`, `CustomerRestController::format_customer()`). The referral-code lookup joins `wp_users`, so the old code credits nobody.
- **Erased records stay in every points total but out of the people lists.** The Customers list and its counts (`CustomerRepository::where_fragments()`), bulk adjust and the dashboard's member count (`DashboardRepository::count_members()`) leave out anonymous ids unless the list asks `erased=show`. A referral whose advocate and friend were both erased leaves the store-wide Referrals list and its status counts (`ReferralListRepository`). Adjusting an erased record's points is refused in `LedgerService::adjust()` (a `DomainException`, which REST turns into a 400).
- **The account starts over** at 0 the next time it earns. `_yayloyalty_erased_at` keeps orders created before the erase off the new record: `OrderListener::on_stageable()` / `on_awardable()` skip them (the guest-order claim included) and `PendingPoints::release()` subtracts nothing. A product review written before the erase earns nothing when re-approved (`ReviewListener::on_approved()`); a re-run import file still credits the new record. Refunds and cancels follow the earn rows to the anonymous record.
- **A downgrade to Lite** erases without Pro, so the Pro `referrals` table keeps the old id on its rows.
- **Export** is paginated at 100 rows per repository page: the summary on page 1 (Pro adds tier, birthday, referral code and referrals through `yayloyalty_privacy_export_fields`), then points history, rewards redeemed and non-staff activity.

## REST

Namespace `yayloyalty/v1`. Every route's `permission_callback` is `$this->requires( Capabilities::X )` (`Controllers/AbstractRestController.php`), which returns 403 `yayloyalty_forbidden`. Capabilities (`includes/Access/Capabilities.php`): `yayloyalty_view`, `_manage_points`, `_manage_campaigns`, `_manage_rewards`, `_manage_settings`, `_run_tools`, and `_manage_tiers` for Pro's tier routes.

| Cap | Routes |
|---|---|
| VIEW | `customers`, `customers/{id}` and its `ledger`, `activity`, `redemptions`; `lookups/*`; `dashboard`, `dashboard/notices/dismiss`; `GET settings`, `design`, `emails`; `mark-reviewed` |
| MANAGE_POINTS | `customers/{id}/adjust`, `customers/adjust/preview`, `orders/{id}/grant-points` |
| MANAGE_CAMPAIGNS | `campaigns`, `campaigns/reorder`, `campaigns/{id}` |
| MANAGE_REWARDS | `rewards`, `rewards/reorder`, `rewards/{id}` |
| MANAGE_SETTINGS | settings, design (`reset`, `preview`), emails writes; `setup`, `setup/dismiss` |
| RUN_TOOLS | `tools/import/preview` (read only; statuses ready, already_imported, imported_before, error), `tools/import/apply` (`ToolsImportRestController`; each row its own transaction, through `BaseRestController::exec_self_committing()`, so one row never undoes another; args in `Controllers/Schemas/ToolsImportRouteArgs.php`) |
| signed-in shopper | `StorefrontActivityRestController` |

Pro adds controllers through `yayloyalty_rest_controllers` (campaign preview and performance, segments, Pro dashboard, store ledger, `referral/settings`: GET under VIEW, POST under MANAGE_CAMPAIGNS; `referrals` list with search, status and `counts` under VIEW, and `referrals/{id}/approve|reject` under MANAGE_CAMPAIGNS, 409 `yayloyalty_referral_changed` once the referral left `on_hold`; `customers/{id}/referrals` for the drawer under VIEW, which creates a member's missing referral code; `tiers` GET and `customers/{id}/tier` GET under VIEW, `tiers` writes, `tiers/settings` and `customers/{id}/tier` writes under MANAGE_TIERS).

- Writes go through `exec_write()` (inside `Transaction::run`; a returned `WP_Error` rolls back). Any `Throwable` becomes a generic 500 with a 12-char correlation id; the real message goes only to `Log::error` (`BaseRestController.php`).
- Write args come from the item schema minus read-only props; `ALWAYS_READONLY` (id, timestamps, `is_builtin`, `balance_after`, `actor_id`) can't be mass-assigned, even through `yayloyalty_rest_item_schema`.
- Storefront AJAX uses `wc-ajax` endpoints, not `admin-ajax`: `yayloyalty_redeem`, `yayloyalty_points_history`. The only `wp_ajax_` hook is the interception of WooCommerce's `woocommerce_remove_order_coupon`.

## Earning

- `OrderListener` is the only class that reads WooCommerce order statuses. **Only `completed` awards** (`Enums/OrderStatus::AWARD`). `pending` and `on-hold` stage points as order meta; `cancelled`, `trash`, `refunded` reverse.
- Triggers in Lite: purchase, signup (`user_register`, self-registration only), review (`comment_post` priority 20, after WooCommerce writes `verified`). Pro adds birthday, first_order, order_count, spend_milestone, social and renewal via `yayloyalty_register_trigger_handlers`. `OrderListener::on_awardable()` awards each trigger of `yayloyalty_order_award_triggers` (default `[purchase]`); Pro's `Renewals/RenewalTriggers` appends `renewal` for a WooCommerce Subscriptions renewal order and drops `purchase` when the renewal campaign that pays has `replace_purchase`.
- **Social claim link:** each live social campaign is a Ways to earn row (`Pro/Social/SocialEarnRow`) whose link is `?yl_social=<campaign id>&_wpnonce=…`. `SocialClaim::maybe_claim()` on `template_redirect` awards through `EarningService::award()` (so gates, conditions and the daily limit apply), then `wp_redirect()`s to the campaign's stored http(s) URL, never one from the request. The idempotency key `earn:<user>:social:<campaign id>:social` pays once per customer per campaign.
- Points = included line totals after all discounts (tax optional) × `to_base_factor` × `points_per_unit`, rounded once per order by `PointsMath::round_points`. Campaigns are tried in priority order; the first eligible one wins.
- Scoring uses the order's creation date (`Context::occurred_at`), never "now".
- Gates: `ProgramGate` (program paused, no customer, opted out, excluded role) first, then Pro gates. Guests (no user id) never earn at completion; a signed-in shopper can claim a guest order placed with their email from My Points (`Storefront/AccountClaimOrder.php`).
- Every listener body runs inside `ListenerGuard`, so a failure never breaks a WooCommerce save.

## Redemption

Points become a **virtual coupon**, never a `shop_coupon` post or a fee. `CouponProvider` fabricates coupon data on `woocommerce_get_shop_coupon_data` for codes `yayloyalty-xxxxxxxx`, applies them last on `woocommerce_before_calculate_totals` (`PHP_INT_MAX`) and re-derives the amount on every totals run. The only pre-order state is the WC session intent. At checkout `CommitWriter` locks the customer row, re-quotes, writes the `redemptions` row and the REDEEM ledger row (via `LedgerService`) and freezes order meta. A thrown exception aborts checkout before payment.

| Checkout | Adapter | Validate / commit hooks |
|---|---|---|
| Classic | `Redemption/Adapters/ClassicCheckoutAdapter.php` | `woocommerce_after_checkout_validation` / `woocommerce_checkout_order_processed` |
| Block (Store API) | `Redemption/Adapters/StoreApiAdapter.php` + `assets/storefront/redeem-blocks.js` | `woocommerce_store_api_cart_errors` / `woocommerce_store_api_checkout_order_processed` |

Lite has one reward handler, `FlexibleDiscountHandler`; `Rewards/Clamp.php` is the single source of every limit (balance, min, max, cart, step). Pro registers `DiscountRewardHandler` for fixed and percent coupons, and `FreeShippingRewardHandler` and `FreeProductRewardHandler` for the free types (`Pro/Services/`); both are spent as a 0 `fixed_cart` coupon (the marker) whose `coupon_props` carry `free_shipping` or `free_item`. Lite's `Engine/Redemption/RewardCartLines` (on `CouponProvider::SYNCED_ACTION`, `yayloyalty_reward_coupons_synced`) keeps one locked line at 0 per applied `free_item` marker and removes any other reward line (also after a Lite downgrade), copying `_yayloyalty_reward_id` / `_yayloyalty_original_price` to the order item. Lite's `RewardShipping` on `woocommerce_shipping_packages` (priority 100) restores each rate from its `_yayloyalty_original_cost` / `_yayloyalty_original_taxes` rate meta (WooCommerce caches rates in the session) and zeroes every rate while a `free_shipping` marker is applied, noting the chosen rates' original total in session key `yayloyalty_shipping_before_reward` for the quote. `CommitWriter` values a reward line as its coupon discount plus `freed_value()` (free lines' price × qty; shipping's original minus charged). A loyalty code can't be hand-applied in wp-admin or REST v3 (`CouponProvider::only_redeemed_on_order`).

The flexible discount quotes against the balance less the picked rewards' cost and the item base less the value of the picked rewards that discount items; a reward whose props carry `free_item` or `free_shipping` takes nothing off that base (`RedemptionService::quote_for()`). `sync_cart()` quotes before WooCommerce calculates shipping, so `CouponProvider::drop_stale_rewards()` (`woocommerce_after_calculate_totals`, `PHP_INT_MAX`) quotes the picked rewards again and drops one denied for a `DROPPING_REASONS` reason, told through the card's dropped line (`SessionIntent::add_dropped()`); the per-request quote memo keys on `RewardShipping::cart_value()` too (`RedemptionService::cart_key()`). A free product is denied `out_of_stock` when the stock can't cover its qty on top of the shopper's own copies, and `sold_individually` when the cart holds that exact product (`FreeProductRewardHandler::quote()`, reasons in `RewardCoupons`). Each denied reward row on the card reads `RedemptionService::message_for()` of its reason, a minimum spend with the missing amount (`Pro/Storefront/RewardsPanel::reason()`). `Reward::config_conflict()` refuses a free product on a grouped or external product, or a variable one without one of its own variations with every attribute set. `Reversal::gift_target()` gives a free reward's points back by its gift, found from the order item meta (a free product for its refunded units, free shipping only on a full refund); every other reward follows its `refund_policy`. Both `RewardCartLines` and `RewardShipping` add their item meta keys to `woocommerce_hidden_order_itemmeta`.

## Expiry

Daily Action Scheduler action `yayloyalty_expiry_run` (group `yayloyalty`, batches of 100, async continuation when a batch is full): backfill lots, re-apply changed expiry settings, expire due customers through `LedgerService::expire`, send reminders (claim-then-send, so at most once). Modes: inactivity (`customers.expires_at`) or Pro's batch (per-lot dates). Scheduling is checked only on admin page loads and cron — `Engine/Expiry/ExpiryRunner.php`. Pro's `yayloyalty_birthday_run` and `yayloyalty_referral_run` reuse `ExpiryRunner::register_daily()` / `keep_daily()` and the same group.

## Emails

`WC_Email` subclasses of `Engine/Emails/LoyaltyEmail.php`: points earned, points adjusted, and (only while expiry is on) points expired and expiring soon. Pro adds birthday points and reward claimed. Triggers are custom actions whose only argument is the ledger row id, because deferred WooCommerce emails serialize their arguments. Templates are in `includes/Engine/Emails/templates/emails/` (theme overrides still work). `EmailThrottle` caps sends per customer per week.

## Storefront

- Launcher (floating widget, front end only): `Storefront/Launcher.php`, plain `assets/storefront/launcher.js`, built `assets/dist/storefront/launcher.css`.
- My Account endpoint `my-points` (`Storefront/AccountMyPoints.php`); rewrite rules flush once per `REWRITE_VERSION` bump. Pro's `referrals` endpoint (`Pro/Storefront/AccountReferrals.php`, template and assets under `Pro/Storefront/`) keeps its own stamp, `yayloyalty_pro_rewrite_version`; it shows only to a customer who can earn while the referral program is live, creates their referral code on first view if it's still missing, and redirects to the dashboard otherwise. Pro's `ReferralEarnRow` adds "Refer a friend" to Ways to earn through `yayloyalty_launcher_earn_rows`.
- Under the points card, `account-tier.php` prints "Your tier" from `AccountMyPoints::MEMBER_TIER_FILTER` (`yayloyalty_account_member_tier`), validated by `AccountMyPoints`. Pro's `AccountTier` answers it from `TierStanding`; nothing prints on Lite or with tiers off.
- Shortcodes `[yayloyalty_balance]`, `[yayloyalty_ways_to_earn]`, `[yayloyalty_ways_to_redeem]`, `[yayloyalty_redeem]`; blocks `yayloyalty/points-balance`, `ways-to-earn`, `ways-to-redeem` from `includes/Engine/Storefront/blocks/*/block.json`, editor script `assets/dist/blocks/editor.js`. The four shortcodes are also Elementor, Bricks and Divi 4 elements (`includes/Integrations/PageBuilders/`, see [integrations.md](integrations.md#partner-plugins)).
- Thank-you page and product page earn messages: `ThankYouPoints`, `ProductEarnMessage`.
- **What the storefront may show:** every surface asks `Earning\ProgramGate`: `storefront_enabled()` (the program is on and `storefront_allowed()`) for My Points, placements, the product and thank-you messages (`DesignHelper::surface_enabled()`), the history AJAX and the order claim; `storefront_allowed()` alone for the launcher and the redeem card (classic, blocks and their assets), which already handle a paused program themselves. Redemption itself asks it too: `Redemption\ProgramGate::shopper_denial()` checks `storefront_enabled()`, so the quote, the Store API and AJAX apply, and checkout refuse points while the storefront is hidden. `storefront_allowed()` is the `yayloyalty_storefront_allowed` filter, default true. Pro's `YayLoyaltyPro::storefront_allowed()` returns false until a license key is activated on the site and not revoked (AdminShell `LicenseState::allows_features('yayloyalty')`; an expired key keeps working), and Pro's own surfaces check the same gate: the Referrals tab, the friend's referral coupon (`ReferralCoupon::is_usable()`) and the birthday fields. Earning, emails, the admin and REST are not gated. Integration tests seed a placeholder key in `tests/php/integration/bootstrap.php`, e2e in `tests/e2e/bin/setup-env.sh`.

## Pro and Lite

Lite is the Pro tree with `includes/Pro/` removed at release (see [build-release.md](build-release.md)). `YayLoyaltyPro::boot()` (`includes/Pro/YayLoyaltyPro.php`) attaches everything Pro does through filters and actions Lite exposes: extra triggers, reward types, the `batch` expiry mode, REST controllers, emails, the campaign and reward conditions evaluators, `DailyEarningLimit`, the Rewards panel, the birthday runner and fields. Its only table is `referrals`, installed by `ProInstaller` (see Storage).

- **Tiers** (`Pro/Services/Tier*`): `TierLedgerListener` runs `TierEvaluator` on `yayloyalty_ledger_recorded` (priority 20), after the commit and outside the ledger lock; a failure is logged and the next write or sweep corrects it. `TierEvaluator` writes the entry bonus through `LedgerService` and fires `yayloyalty_tier_changed` after commit. The daily `yayloyalty_tier_run` (`TierRunner`, batches of 100, registered like expiry through `ExpiryRunner::register_daily`) ends due manual floors and holds, then drains the `TierSweep` cursor (option `yayloyalty_tier_sweep`, by ascending user id, one token per request so a stale batch can't move it). Tier settings (`SettingsHelper::TIER_KEYS`) are written only through `tiers/settings`; `POST /settings` drops them. `TierStanding::of()` is the one read shared by the drawer route, the launcher (`TierProgress`) and My Points (`AccountTier`), so they can't drift. `TierMultiplier` answers `PointsEngine::MULTIPLIER_FILTER` with the tier held at award time. Pro keeps its own DB stamp, `yayloyalty_pro_db_version` (`Pro/Database/ProInstaller.php`, retried after 5 minutes on failure); its only table is `referrals`.
- **Referral attribution:** a `?yl_ref=CODE` link sets the `yayloyalty_ref` cookie on `template_redirect` at priority 0, before core's canonical and old-slug redirects drop the query string. A self-registration (`SignupListener::is_self_registration()`) on `user_register` at priority 20, after the member row exists, becomes a `pending` referral while the program is on and the code belongs to an existing user other than the new one. Pro's `ReferralCodeAssigner` gives a member their code when their row is created, on Lite's `yayloyalty_customer_created` (fired by `CustomerRepository::ensure_row()` only for a new row); rows from before that get one on first use. Codes are upper case; `CustomerRepository::find_user_by_referral_code()` joins `users`, because a deleted account's member row outlives it. A full-page cache that serves `?yl_ref=` URLs without running PHP never sets the cookie; exclude the argument from the cache.
- **Referral lifecycle** (`Pro/Referrals/`): `ReferralCoupon` is the friend's virtual coupon `yl-referral-{id}` (terms from the snapshot, in base currency), valid only for the friend while the referral is pending, unexpired and live with no order already paid or on hold; `ReferralCartSync` adds it at `woocommerce_before_calculate_totals` `PHP_INT_MAX - 1` (before `CouponProvider`) when the cart meets the minimum, takes it off silently otherwise, and relabels the block checkout line. On Lite's `yayloyalty_order_awarded`, `ReferralLifecycle` qualifies the friend's first order (`ReferralQualifier`: first order, minimum, other coupons, the advocate's billing email) into `on_hold` or `rejected`. `ReferralPayout::pay()` claims `on_hold → rewarded` and writes the advocate's row through `EarningService::award_flat()` in one transaction; the daily `yayloyalty_referral_run` (`ReferralRunner`) pays released holds and expires lapsed pending referrals, except one whose friend placed a live order in the window (`ReferralLifecycle::settle()` decides it if that order completed). A held referral its advocate can't be paid for (account deleted, or opted out / excluded role for `ReferralPayout::GRACE_DAYS` past the hold) is rejected as `advocate_cannot_earn` by the release phase; `ReferralPayout::rejects_at()` gives that date, which Approvals shows. Block checkout creates the account after the order, so `ReferralCartSync::apply_to_signup_order()` (`woocommerce_store_api_checkout_order_processed`) adds the code to the order of a friend whose referral this request created (`ReferralAttribution::CREATED_ACTION`), unless the order already carries a points discount; classic checkout recalculates the cart for the new customer itself. Switching the program back on (`update_option_yayloyalty_referral_settings`) queues the run's `recheck` phase, which settles every pending referral, so a first order that completed while the program was off is still decided. `yayloyalty_order_reversed` rejects a held referral (`refunded_during_hold`), and a full clawback of a referral row (`yayloyalty_ledger_recorded`) marks it `reversed`. Every status write is conditional on the status it moves from (`ReferralRepository::transition()`).

- **Add a seam, never a strip marker.** Pro widens Lite's lists through filters; Lite's `all_known()` lists stay unfiltered so a site downgraded to Lite still recognises stored Pro values (`Enums/CampaignTrigger.php`, `Enums/RewardType.php`).
- Lite fails open without a conditions evaluator: a conditional campaign applies to everyone after a downgrade (`Engine/Points/PointsEngine.php`), and a conditional reward is redeemable by everyone (`yayloyalty_reward_conditions_match` defaults to true in `Engine/Redemption/RewardGate.php`; Pro answers it with `Pro/Services/RewardConditionsEvaluator.php`). A 1.0.0 reader reads a `schema_version` 2 tree as no conditions.
- The rewards Context carries a lazy customer-facts loader shared by its copies (`Engine/Rewards/Context.php`), so facts are read only when a `lifetime_points` condition runs. The Pro redeem card hides a reward the shopper's conditions exclude (`Pro/Storefront/RewardsPanel.php`). "Ways to redeem" (launcher, My Points, the shortcode and block) asks the same filter with a cart-less Context at an unbounded balance (`RewardsPanel::redeem_offers()`), so the listing and the claim agree; a guest gets every reward, a conditional one with the fixed line "For selected customers", so a cached guest page is the same for everyone.
- A downgraded site keeps a stored `batch` expiry mode but runs inactivity.

The admin SPA's side of the split is in [admin-spa.md](admin-spa.md#editions).
