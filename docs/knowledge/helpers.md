---
area: helpers
updated: 2026-12-28
updated_ref: cac9f8a8
covers: [includes/Utils/, includes/Helpers/, includes/Database/Transaction.php, includes/Access/, includes/Services/, includes/Controllers/AbstractRestController.php, includes/Engine/Earning/, includes/Engine/Expiry/ExpiryRunner.php, includes/Engine/Emails/Emails.php, includes/Engine/Storefront/, includes/Engine/Points/, apps/admin/src/lib/, apps/admin/src/hooks/, apps/admin/src/components/layout/]
---

# Helpers: reuse before you write

> Update when: a helper, service or hook meant for reuse is added, renamed or removed. Rebuild candidates with `yayh code index`.

## Data and SQL (PHP)

- `Utils\Table::name($slug)` (`includes/Utils/Table.php`): the prefixed table name. Never build it by hand or cache it.
- `Utils\Sql::in_placeholders($values, '%d')` (`includes/Utils/Sql.php`): placeholders for a prepared `IN (…)`.
- `Database\Transaction::run($fn)` / `after_commit($fn)` (`includes/Database/Transaction.php`): the only way to open a transaction; defer emails and actions until commit.
- `Utils\Json::encode|decode|encode_list|decode_list` (`includes/Utils/Json.php`): versioned JSON columns; never throws on read.
- `Utils\ConditionMatch::parse|decode|encode|assert_structure|fold` (`includes/Utils/ConditionMatch.php`): a campaign's or reward's `conditions` as `{ match, conditions }`; reads a flat list as `all`. `Campaign|Reward::has_conditions()` asks whether there is a condition.
- Tier points: `LedgerType::counts_toward_tier()` (PHP) and `LedgerRepository::window_total()` (SQL, any date range; `created_by` for a closed period, `except_ref_*` for the total before one refund). Don't sum `lifetime_earned` for a tier.
- `Services\LedgerService` (`includes/Services/LedgerService.php`): every points change. `adjust()` / `record()` for manual rows; `adjust_once()` for a bulk run's, keyed on its run id; `earn()`, `refund_earn()`, `restore_refund()`, `expire()`, `redeem()` for keyed system rows; `import()` for a CSV import row (keyed, so a re-upload is a duplicate). `adjust()`'s `$counts_toward_tier` stores a row's tier-points choice (null: by type). Get an instance from an existing composition root, don't construct a new one.
- `Engine\Earning\IdempotencyKey::compose|for_earn|for_import|for_adjust_run|for_automation` (`includes/Engine/Earning/IdempotencyKey.php`): the key for any new ledger write.
- `IdempotencyKey::milestone_qualifier($campaign_id, $step)` / `parse_milestone($qualifier)`: the `ms_<campaign>_<step>` earn qualifier, so one order can hold several rows of one trigger.
- `IdempotencyKey::nth_redeem_qualifier($qualifier, $n)`: `reward_5_2`, the qualifier of a redemption's later row of one type; `LedgerService::next_redeem_qualifier()` counts them and gives the next.
- `IdempotencyKey::order_claim_of($key)`: `order:1234:purchase` for an order's earn key, null for any other; the ledger's `order_claim`.
- `IdempotencyKey::next_review_qualifier($qualifier)`: `review_2`, `review_3`…, the earn qualifier of a review approved again (`Reversal::restore_review()`).
- `Engine\Points\PointsEngine::evaluate_each($trigger, $ctx)`: every matching, eligible campaign scored as `evaluate()` scores its pick (caps, multiplier, zero points); for triggers that pay several campaigns per event.
- `Engine\Earning\EarningService::award_step($trigger, $result, $ctx, $qualifier, $is_paid)`: writes one Result keyed on a qualifier through `award()`'s write path (gates, award filter, pending release); `$is_paid` runs under the lock and skips as `already_paid`.
- `Engine\Earning\KeptLines::after($order, $refunds)` (`includes/Engine/Earning/KeptLines.php`): each product line's total and tax after some of the order's refunds. `Reversal::is_all_refunded($order)`: whether refunds took the whole order back (false for a free order nobody refunded). `Reversal::left_nothing_to_earn($order)`: that, or every product refunded with shipping or fees kept. Don't read `get_total_refunded()`: it is cached.
- `Engine\Earning\Reversal::whole($earn, $reference_type, $reference_id)`: takes back what is left of one earn row, keyed on any reference.
- `Repositories\LedgerRepository::earn_rows_by_source($user_id, $source)`: a user's earn rows from one source, oldest first.
- `Repositories\CustomerReader` (`includes/Repositories/CustomerReader.php`): depend on this when code may read a customer but must never write one.
- `Database\Installer::install_locked($still_needed)` (`includes/Database/Installer.php`): run the idempotent install under the upgrade mutex; Pro's `ProInstaller` uses it.
- `Repositories\CustomerRepository::find_user_by_referral_code($code)`: the existing user who owns a referral code. `find_referral_code($user_id)` reads a member's code without creating one.
- `Repositories\CustomerRepository::find_for_update($user_id)`: the row under a lock, or null when it is gone; `lock_and_get()` is the throwing form.
- `Utils\AnonymousId::is_anonymous|label` (`includes/Utils/AnonymousId.php`): whether a user id is an erased record's, and the "Erased customer" label every screen shows for one.
- `Engine\Privacy\ErasedAccount::predates_erase($order)` (`includes/Engine/Privacy/ErasedAccount.php`): an order that belongs to the account's erased record, which must never earn into its new one. `erased_at($user_id)` is the erase time as a timestamp (null when never erased), for filtering an account's own history.
- `Engine\Earning\GuestOrders::settle($order)|is_too_old($order)|never_earns($order)` (`includes/Engine/Earning/GuestOrders.php`): award or stage a guest order whose customer was just set, and the merchant's age limit on it. `EarningService::estimate_for_guest($order)` is what it would earn. `Engine\Emails\Emails::without_earned_emails($work)` runs a bulk award without an email per row.
- `Engine\Storefront\GuestOrderClaimRequest` (`includes/Engine/Storefront/GuestOrderClaimRequest.php`): the proof a guest order claim needs: `matches()`, `is_email_confirmed()`, `open()`, `activate()`, `is_confirmed_by()`.
- `Engine\Storefront\AccountClaimOrder::claimed($user_id)` (`includes/Engine/Storefront/AccountClaimOrder.php`): the ids of the guest orders that joined the account, claimed or linked by WooCommerce (user meta `_yayloyalty_claimed_orders`), which count as the account's own history whenever they were paid.
- `Repositories\CustomerRepository::assign_referral_code($user_id)`: a member's referral code, created when the row is created (Pro) or on first use (8 characters, no look-alikes, retried on a collision).
- Pro `Repositories\ReferralListRepository::paginate|count_by_status|counts_for_advocate` (`includes/Pro/Repositories/ReferralListRepository.php`): the admin's referral list and one advocate's totals. `ReferralRepository::find_for_update()` locks a referral before an admin decision.

## Money, points and dates (PHP)

- `Utils\PointsMath::MAX_MANUAL_POINTS|round_points|snap|floor_to_decimals|points_to_currency|pct_of|pct_delta` (`includes/Utils/PointsMath.php`): all points and money math, and the most points an admin may type for one adjustment or grant.
- `Utils\CurrencyRate::rate|from_base|to_base|base_decimals|current` (`includes/Utils/CurrencyRate.php`): every currency conversion.
- `Utils\Dates::now|offset|to_utc|to_timestamp|site_day_to_utc|site_day_start|site_month_start|to_site_tz|to_site_date|is_valid` (`includes/Utils/Dates.php`): UTC storage, site-zone display.
- `Helpers\SettingsHelper::points_label|points_label_plural|points_text|format_number` (`includes/Helpers/SettingsHelper.php`): shopper-facing "50 Points" copy in the store's number format.

## Settings and design (PHP)

- `Helpers\SettingsHelper::get_settings()` / `update_settings()` / `get_default_settings()`: the only way to read or save settings.
- `Helpers\DesignHelper::get_design|update_design|surface_enabled|with_unsaved|reset` (`includes/Helpers/DesignHelper.php`): storefront design; `surface_enabled()` decides whether a storefront surface shows.
- `Helpers\CssSanitizer::clean` (`includes/Helpers/CssSanitizer.php`): merchant CSS without `@import`, outside `url()` declarations or `</style`; the design's `css` rule type runs it on save and read.
- `Helpers\EmailsHelper::get_emails|update_emails|registered_emails` (`includes/Helpers/EmailsHelper.php`): loyalty email on/off state.
- Pro `Referrals\ReferralSettings::get|invalid_field|update` (`includes/Pro/Referrals/ReferralSettings.php`): the referral program's settings; money as base-currency strings.
- `Utils\ConfigSpec::matches|is_limit|within_bounds` and `Utils\ConditionValueRules` (`includes/Utils/`): validate campaign and reward config against a typed spec.

## Eligibility and earning (PHP)

- `Engine\Earning\ProgramGate::program_enabled()` / `member_denial()` (`includes/Engine/Earning/ProgramGate.php`): is the program on, may this member earn or redeem.
- `Engine\Earning\EarningService::build|gate_reason|points_left_today|is_awardable_order|is_missing_points` (`includes/Engine/Earning/EarningService.php`): a wired earning service and eligibility questions without re-implementing them.
- `Engine\Points\ContextFactory::from_order|from_user|from_comment|from_product|from_products|from_cart|for_advert` (`includes/Engine/Points/ContextFactory.php`): always build scoring context here, never from "now". `from_order( $order, null, true )` scores a guest's order as a new account's. `from_user()` takes an optional order id for a user event tied to an order (a referral payout).
- `Engine\Earning\EarningService::award_flat($trigger, $ctx, $points, $source, $reference_type, $reference_id)`: one keyed campaign-less EARN row through the gates, with no award filter and no pending points; Pro's referral payout.
- `Engine\Earning\EarningService::award_automation($user_id, $points, $reference_id)`: an automation step's award, once per step; a retry returns the first row as `Outcome::DUPLICATE` even when the gates would now refuse.
- `Engine\Expiry\ExpiryReminders::CLAIM_FILTER` (`yayloyalty_claim_expiry_reminders`): return true to have due expiry reminders claimed and relayed on `Emails::POINTS_EXPIRING_SOON_ACTION` with the email off.
- `Models\LedgerEntry::get_own_order_id()`: the order a row is the customer's own earning for; null on a referral row, which carries the friend's order only so a refund claws it back. Use it, not `get_order_id()`, wherever a row's order is shown to its customer.
- `Engine\Earning\PendingPoints::unreleased($order)` (`includes/Engine/Earning/PendingPoints.php`): points staged on an order.
- `Engine\Earning\PendingPoints::is_held_by_another($order)`: whether the staged points sit in the total of someone other than the order's customer.
- `Engine\Earning\PendingPoints::record_counted_refunds($order_id, $entry_id, $counted)`: notes the refunds an earn row came after on a fresh copy of the order, so `Reversal::refund()` doesn't take them from it. `ContextFactory::counted_refunds($refunds, $kept)` builds `$counted`.
- `Engine\Earning\PendingPoints::award_basis($order, $entry_id)`: the order items an award counted and whether it counted tax, or null when every line counts, without tax. Read this for a past award, never its campaign's config.
- `Engine\Earning\PendingPoints::save_meta($order)`: saves an order's meta only, with HPOS's should-save filter off, so a hook on `woocommerce_new_order` adds meta without a second save storm.
- `Engine\Points\Context::is_loyalty_code|loyalty_codes` (`includes/Engine/Points/Context.php`): recognise our virtual coupon codes.
- `Engine\Earning\Listeners\ListenerGuard::run|for_order` (`includes/Engine/Earning/Listeners/ListenerGuard.php`): wrap every new WooCommerce hook handler.

## Jobs, emails, storefront (PHP)

- `Engine\Expiry\ExpiryRunner::register_daily|keep_daily|queue_now` (`includes/Engine/Expiry/ExpiryRunner.php`): add or trigger a daily Action Scheduler job.
- `Engine\Emails\EmailQueue::queue($action, $entry_id)` (`includes/Engine/Emails/EmailQueue.php`): send a loyalty email from an Action Scheduler run that deactivation and a Pro pause hold back.
- `Pro\Licence\PauseLog::is_paused|covers($utc)` (`includes/Pro/Licence/PauseLog.php`): whether Pro is paused now, or was at a time.
- `Engine\Emails\EmailParts::render($part, $values, $options)` and `figure()` (`includes/Engine/Emails/EmailParts.php`): the live pieces of the ready email designs, as inline-styled HTML. `start()`/`end()` give the text side for a left-to-right or right-to-left store.
- `Engine\Emails\ProductPicks::newest($count)|on_sale($count)|bundle_points($products, $user_id)` (`includes/Engine/Emails/ProductPicks.php`): the newest buyable products, all or only those on sale, and what buying some together would earn.
- `Engine\Rewards\Clamp::value_for($points, $reward, $decimals, $currency_rate)` (`includes/Engine/Rewards/Clamp.php`): what a number of points is worth on the points discount.
- `Engine\Rewards\Clamp::unlock_points($reward, $currency_rate)` (`includes/Engine/Rewards/Clamp.php`): the smallest balance the points discount takes.
- `Engine\Emails\Emails::relay_*` (`includes/Engine/Emails/Emails.php`) and subclassing `Engine\Emails\LoyaltyEmail` (override `cta()`, `extra_template_args()`): send or add a loyalty email.
- `Engine\Storefront\AccountMyPoints::url()` (`includes/Engine/Storefront/AccountMyPoints.php`): link to the My Points tab.
- `Engine\Storefront\Launcher::asset_version($path)` (`includes/Engine/Storefront/Launcher.php`): cache-busting version for a storefront asset.
- `Utils\WooOrders::is_hpos()` (`includes/Utils/WooOrders.php`): HPOS-aware admin order links only.
- `Engine\Storefront\LauncherCopy::multiplier_number($multiplier)`: a tier multiplier for display, "1.5" for "1.50", "2" for "2.00".
- `Engine\Storefront\LauncherCopy::money($amount)` (`includes/Engine/Storefront/LauncherCopy.php`): storefront money through `wc_price()`, plain text, whole amounts without decimals; never converts currency.
- `Enums\OrderStatus::finished()` (`includes/Enums/OrderStatus.php`): completed, failed, cancelled, refunded and trash, the statuses that hold no pending points.
- `Enums\OrderStatus::unpaid()` (`includes/Enums/OrderStatus.php`): pending and failed, the statuses a shopper can still pay from.
- `Engine\Redemption\RedemptionService::message_for($reason)` (`includes/Engine/Redemption/RedemptionService.php`): the shopper-facing sentence for a quote's denial reason or clamp bound; `min_order` leaves its amount to the caller.
- `Engine\Rewards\ContextFactory::cart_discounts($cart)` (`includes/Engine/Rewards/ContextFactory.php`): the cart's `WC_Discounts` on the prices WooCommerce really discounts, for any coupon dry run or item base. `new \WC_Discounts( $cart )` and `get_price()` miss the tax WooCommerce takes off or swaps for a VAT-exempt shopper or one abroad when prices are entered with tax.
- `Engine\Redemption\RewardCoupons::displayed_subtotal($cart)` (`includes/Engine/Redemption/RewardCoupons.php`): the cart subtotal a minimum spend is checked against, rebuilt from the items (the stored one is reset mid-totals).
- `Engine\Redemption\RewardCartLines::is_reward_line($line)` (`includes/Engine/Redemption/RewardCartLines.php`): whether a cart line is a free reward's line; skip it when counting or pricing the shopper's own items.

## Escaping, text, capabilities, REST (PHP)

- `Utils\Kses::svg|inline|storefront` (`includes/Utils/Kses.php`): allowlists for printed icons, number-wrapped sentences and whole storefront templates; every storefront echo or returned callback goes through `wp_kses( $html, Kses::storefront() )`, and the launcher adds `Kses::allow_color_mix` around its echo.
- `Utils\Text::plain|store_name` (`includes/Utils/Text.php`): plain text for the SPA and shopper copy.
- `Utils\Text::name` (`includes/Utils/Text.php`): a reward or campaign name as typed, cleaned to one line of plain text on save; unlike `sanitize_text_field()` it keeps `%` codes and a lone `<`.
- `Models\LedgerEntry::NOTE_MAX`, `Campaign::NAME_MAX`, `Reward::NAME_MAX`, `Tier::NAME_MAX`: the longest reason and names, in characters. Measure the cleaned text with `mb_strlen()` in the controller; a route arg's `maxLength` counts outer spaces and its message hides the limit.
- `Utils\Roles::intersects|keys` (`includes/Utils/Roles.php`): a user's roles against stored ones. Saving lowercases a role (conditions) or runs `sanitize_key()` on it (settings, design), so `Wholesale_VIP` never equals its stored form in a plain `in_array()`; `roleOptions` (`lib/helpers/meta-options.helper.ts`) is the SPA's side.
- `Utils\IsoCodes::is_currency|is_country` (`includes/Utils/IsoCodes.php`).
- `Utils\Log::error|warning|debug` (`includes/Utils/Log.php`).
- `Access\Capabilities::can|payload` (`includes/Access/Capabilities.php`): plugin caps; `payload()` is what the SPA receives.
- `Controllers\AbstractRestController::requires|respond_paginated|handle_reorder|unique_slug` (`includes/Controllers/AbstractRestController.php`) with `exec_read` / `exec_write` from `BaseRestController`: every new route.
- `Utils\SingletonTrait::get_instance()` (`includes/Utils/SingletonTrait.php`): boot classes only.

## SPA (`apps/admin/src/`)

- `toConditionList`, `hasConditions`, `conditionListSchema` (`lib/schema/condition-match.schema.ts`): read either `conditions` wire shape; `ConditionListEditor` and `mergeConditionErrors` (`pro/conditions/`) edit and validate one in a Pro form.
- `isHttpUrl` (`lib/schema/campaign.schema.ts`): the form's side of `ConfigSpec`'s `url` type, so a save the server would refuse is blocked first.
- `isOverCharacterLimit`, `characterLimitError` (`lib/helpers/text.helper.ts`): a text limit counted as the database counts it, and its message. zod's `max()` and `maxlength` count most emoji as two, and `maxlength` cuts a paste silently.
- `api`, `toastApiError`, `getApiErrorMessage`, `isNotFoundError`, `isAbortError` (`lib/api/api.ts`): every REST call and failure toast.
- `parsePaginated`, `paginatedSchema`, `fetchAllPages`, `listTooLong` (`lib/api/paginated.ts`): list responses. A table that counts, searches or reorders in the browser needs every row: `useCampaignsQuery`, `useAllRewardsQuery`.
- `Can`, `can`, `useCapability`, `CAP` (`lib/access.tsx`): hide or disable by capability.
- `IS_PRO_BUILD` (`lib/is-pro-build.ts`) and `ProGate` (`components/pro/ProGate.tsx`): edition gating and the upsell.
- `MoneyInput`, `PointsInput` (`components/ui/custom/amount-inputs.tsx`): money in a currency and whole points with their unit; `MoneyInput` takes an `id` for its label.
- `useEditorSave` (`hooks/useEditorSave.ts`) and `useRouteLeaveGuard` (`hooks/useRouteLeaveGuard.tsx`): save, draft and leave-with-unsaved-changes flow.
- `resolveQueryLoad` (`components/layout/resolve-query-load.tsx`) and `PageLayout` (`components/layout/PageLayout.tsx`): page loading states and header.
- `useDebouncedSearchCommit` (`hooks/useDebouncedSearchCommit.ts`): search inputs. Call its `flush()` before another filter changes, so the search just typed goes out with it.
- `formatWPDate`, `formatStoredDate`, `utcToDate`, `dateToStored`, `formatWPCurrency`, `formatStoreNumber` (`lib/helpers/format.helper.ts`): every date and money display. `storedToSiteParts` / `sitePartsToStored` turn a stored UTC datetime into the site-local date and time of a picker and back, daylight saving included; `formatLastDayBefore` names the last day before an exclusive end.
- `lib/points-math/points-math.ts`: client copy of `PointsMath`.
- `invalidatePointsViews` (`lib/queries/customer.queries.ts`): after any write that moves points, refreshes the drawer, Customers, Ledger, tier card and Dashboard. Add a key there when a new screen shows points;
- `settleInChunks` (`lib/helpers/settle-in-chunks.helper.ts`), `setPaginatedRow` (`lib/helpers/paginated-row.helper.ts`), `useCsvExport` (`hooks/`): bulk writes, cache patching, CSV. `fetchCustomerIdsToAdjust` (`pages/customers/customers-page.matching-customers.ts`): a customer selection's ids, read once before a bulk write; never page the live list for one. Writing a CSV: `toCsv` (`lib/helpers/csv.helper.ts`), split on commas unless passed `;`; only the import errors file does, to match the upload. Reading one: `parseImportCsv`, `importIdForRows` (`pages/tools/tools-import.csv.ts`); it tries commas, then semicolons, returns the `separator`, and drops `csvField()`'s formula quote from points and email. It refuses a file whose email or note holds letters not saved as UTF-8.

## Hooks the plugin exposes

Public: `yayloyalty_points_awarded` (after commit), `yayloyalty_points_redeemed` (after each checkout debit, so again when a declined order is retried), `yayloyalty_ledger_recorded`, `yayloyalty_pro_booted`, `yayloyalty_redeem_card` (renders the card), `yayloyalty_yaymail_register_emails`, `yayloyalty_yaymail_register_shortcodes`, `yayloyalty_yaymail_register_library`.

Seams Pro attaches through (documented "Internal seam, not a public API"): `yayloyalty_earning_gates`, `yayloyalty_redemption_gates`, `yayloyalty_register_trigger_handlers`, `yayloyalty_register_reward_handlers`, `yayloyalty_award_points` (can only lower), `yayloyalty_points_left_today`, `yayloyalty_placement_options` (the part options a placement offers), `yayloyalty_member_referral_link` (the placed referral link), `yayloyalty_reason_label` (`OrderMissingPoints::reason_label()`, a Pro reason code's words), `yayloyalty_order_award_triggers`, `yayloyalty_order_awarded` (after a completed order's awards, not for a completed guest order that joins an account), `yayloyalty_order_claimed` (after that order's awards), `yayloyalty_order_pending_points` (filters the points an open order stages as pending), `yayloyalty_order_reversed` (after a refund, cancel, trash or refunded status is reversed), `yayloyalty_campaign_conditions_evaluator`, `yayloyalty_reward_conditions_match`, `yayloyalty_rest_controllers`, `yayloyalty_rest_item_schema`, `yayloyalty_campaign_config_schema`, `yayloyalty_reward_config_schema`, `yayloyalty_localize_admin_data`, `yayloyalty_plugin_name`, `yayloyalty_cart_coupons_removed_all` (the Store API removed every coupon; `StoreApiAdapter`), `yayloyalty_customer_detached` (inside a privacy erase's transaction), `yayloyalty_privacy_export_fields` (the export's summary fields). Others: `yayloyalty_referral_program_live` ( false ), answered by Pro's `ReferralAttribution` for the YayMatik referral triggers; `yayloyalty_referral_created` passes ( referral id, friend id, advocate id ); `yayloyalty_referral_advocate_capped` ( false, advocate id ), answered by Pro's `ReferralAttribution` (the advocate is at the referral reward limit); `yayloyalty_milestones_awarded` ( last entry ) once per order after its milestone rows (`Emails::MILESTONES_AWARDED_ACTION`); `yayloyalty_order_points_granted` ( entry, notify ) after staff grant a missed order's points (`OrderPointsRestController::GRANTED_ACTION`); `yayloyalty_email_row` (one row of the Emails settings page; YayMatik's `Handover` adds `handover`), `yayloyalty_table_schemas`, `yayloyalty_run_migrations`, `yayloyalty_currency_rate`, `yayloyalty_context_to_base_factor`.
