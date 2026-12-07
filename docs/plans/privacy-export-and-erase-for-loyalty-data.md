---
id: P-14
title: Privacy export and erase for loyalty data
status: done
from: BS-10
roadmap: R-9
design:
type: feat
branch: feat/p-14-privacy-export-and-erase-for-loyalty-data
pr: 270
editions: [pro, lite]
created: 2026-12-04
---
# P-14 Privacy export and erase for loyalty data

<!-- yay:links -->
[PR #270](https://github.com/YayCommerce/YayLoyalty/pull/270) · [BS-10](../brainstorms/2026-12-04-privacy-export-and-erase-for-loyalty-data.md) · [R-9](../roadmap/v1.1.1.md#r-9-privacy-export-and-erase-for-loyalty-data) · [R-9 brief](../briefs/R-9-privacy-export-and-erase-for-loyalty-data.md)
<!-- /yay:links -->

## Goal
A store owner can answer a privacy request from Tools › Export Personal Data and Tools › Erase Personal Data. The export includes the customer's points, history (with the redemption coupons used) and activity. On Pro it also includes tier, birthday, referral code and referrals.

Erasing anonymises the loyalty record. Every row moves from the account's user id to a fresh anonymous id (BS-10, "Re-key to anon id"), and the store's points totals stay exactly the same. The account starts again at 0 with a new referral code. The old code credits nobody. Orders placed before the erase never earn into the new record or take from it.

Done means every R-9 brief "Done when" check below passes on Pro and Lite.

Decided while planning (from the code):
- **Anonymous id.** It is the next id from `9000000000000000` (9×10¹⁵), read as `MAX(user_id) + 1` in that range from `yayloyalty_customers` under `FOR UPDATE` inside the transaction. There is no new option. The base is below 2⁵³, so the admin SPA's JavaScript numbers hold every id exactly; a 9×10¹⁸ base would round neighbouring ids together. `IdempotencyKey::compose()` accepts it, because it is positive.
- **No orphan cleanup exists.** No query in `includes/` deletes rows whose user is gone (`grep "DELETE FROM"` finds none). Expiry and emails already skip users that `get_userdata()` can't find (`LoyaltyEmail.php:116`, `PointsExpiringSoonEmail.php:50`). That was the brainstorm's main open risk, and it is cleared.
- **"Erased customer" label.** It comes from `CustomerMetaRepository::deleted_identity()` when the id is anonymous. That method is already the one fallback for the Customers list (`CustomerListFormatter.php:132`) and the Pro referrals list (`ReferralListRepository.php:174`), so both read it with no SPA change.
- **Pending points.** On the moved record, `pending_points` is set to 0 (pending isn't real points). The order gate (T4) skips stage, award and release for pre-erase orders, so nothing later subtracts from the new record.
- **Open Pro referrals.** A `pending` or `on_hold` referral whose advocate is erased, and a `pending` one whose friend is erased, is rejected with a new reason `erased`. An `on_hold` referral whose friend is erased stays held, so the advocate is still paid for the completed first order (decided in review). Finished referrals keep their status and read "Erased customer".
- **Tier.** `tier_id` stays on the moved record, because a tier isn't personal data. Birthday, `referral_code`, `note` and `customer_note` are cleared.

## Tasks
- [x] T1 **Detach a customer in the ledger layer.** — `includes/Utils/AnonymousId.php` (new), `includes/Services/LedgerService.php`, `includes/Repositories/AbstractRepository.php` (shared `reassign_user_rows()`), `includes/Repositories/CustomerRepository.php`, `includes/Repositories/LedgerRepository.php`, `includes/Repositories/LotRepository.php`, `includes/Repositories/RedemptionRepository.php`, `includes/Repositories/CustomerMetaRepository.php`, `includes/Models/CustomerMeta.php` (`without_identity()`). [size: M] [risk: 3] [tier: deep]
  - Add `AnonymousId` with `BASE` and `is_anonymous( int )`, and `CustomerRepository::next_anonymous_id()`, the locking MAX read (SQL stays in the repository). `CustomerRepository::find_for_update()` is the non-throwing locking read `lock_and_get()` now wraps, so a concurrent second erase returns null.
  - Add one `reassign_user( int $from, int $to )` per repository: `CustomerRepository` (also NULLs `birthday_month/day` and `referral_code`, and sets `pending_points = 0`), `LedgerRepository` (also rewrites the key's user segment `<type>:<from>:` → `<type>:<to>:`, sets `reference_id` where `reference_type` is the user reference, and NULLs `note` and `customer_note`), `LotRepository`, `RedemptionRepository`, and `CustomerMetaRepository`. On the meta repository it also blanks `email` and `display_name` in `account_deleted` rows. Update its "append-only" docblock: this is the one update.
  - Add `LedgerService::detach_customer( int $user_id ): ?int`. Inside `Transaction::run`, under `lock_and_get()`, it moves every table, then fires `do_action( 'yayloyalty_customer_detached', $from, $to )` inside the transaction so a Pro write rolls back with it. It returns the anonymous id, or null when the user has no row.
  - Name the eraser as the seventh construction site in LedgerService's docblock.
- [x] T2 **Show the moved record as "Erased customer".** — `includes/Utils/AnonymousId.php`, `includes/Repositories/CustomerMetaRepository.php`, `includes/Controllers/CustomerRestController.php`. [size: S] [after: T1]
  - `CustomerMetaRepository::deleted_identity()` returns `__( 'Erased customer', 'yayloyalty' )` and an empty email for an anonymous id.
  - `CustomerRestController::format_customer()` passes `AnonymousId::label()` as the identity when the user is gone and the id is anonymous, so the customer drawer shows the label too. `CustomerItemFormatter` stays free of `__()`, as its docblock requires.
- [x] T3 **Register the eraser.** — `includes/Engine/Privacy/PersonalDataEraser.php` (new), `includes/Engine/Privacy/ErasedAccount.php` (new), `includes/Repositories/CustomerMetaRepository.php`, and registration next to the user hooks in `yayloyalty.php:126`. [size: M] [after: T1] [risk: 3]
  - `PersonalDataEraser` registers `wp_privacy_personal_data_erasers`. It resolves the email to a user id: `get_user_by( 'email' )`, or else the new `CustomerMetaRepository::user_id_by_deleted_email()`, a `LIKE` on the JSON-encoded `"email":"…"` fragment of `account_deleted` rows, through `$wpdb->esc_like` and `prepare`.
  - It calls `LedgerService::detach_customer()`. For a live account it stores `_yayloyalty_erased_at` (UTC, `Dates::now()`) in user meta through `ErasedAccount`, which holds the meta key, `mark( int )` and `predates_erase( \WC_Order )`.
  - It answers `items_removed` true only when a row moved. No record or a second erase gives `items_removed: false` and no error.
  - It is one page (`done: true`): every move is a set-based UPDATE.
- [x] T4 **Gate pre-erase orders.** — `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Engine/Earning/PendingPoints.php`, `includes/Engine/Earning/EarningService.php`, using `ErasedAccount::predates_erase()` from T3. [size: S] [after: T3] [risk: 3]
  - `OrderListener::on_stageable()` and `on_awardable()` return early when the order's customer has `_yayloyalty_erased_at` and the order's `get_date_created()` is earlier, so the guest-order claim (`AccountClaimOrder`), which calls them directly, is gated too. `route()` also skips `yayloyalty_order_awarded` for such an order.
  - `PendingPoints::release()` still stamps the order released but subtracts nothing from the account: the pre-erase figure left with the erased record.
  - `EarningService::is_missing_points()` answers false for such an order, so the order screen's "grant missing points" never offers it.
  - Refunds and cancels need no other change: `Reversal` follows `earn_rows_for_order()` to the moved rows.
- [x] T5 **Register the exporter.** — `includes/Engine/Privacy/PersonalDataExporter.php` (new), `yayloyalty.php`. [size: M] [after: T3]
  - `PersonalDataExporter` registers `wp_privacy_personal_data_exporters`, resolving the user ids with `PersonalDataEraser::user_ids_for()`.
  - Page 1 has the group "Loyalty points" (balance, lifetime earned and redeemed, joined date, last activity).
  - Each page adds one repository page (100 rows, `AbstractRepository::MAX_PER_PAGE`) each of "Points history" (`LedgerRepository::paginate_for_user()`, labelled by `ShopperActivityRow::history_rows()`), "Rewards redeemed" (reward, coupon code, points, value and currency, from `RedemptionRepository::paginate_for_user()`) and "Loyalty activity" (non-staff-only rows from `CustomerMetaRepository::paginate_activity()`), until all three are exhausted.
  - Pro adds fields to "Loyalty points" through `apply_filters( 'yayloyalty_privacy_export_fields', array $fields, int $user_id )`. Lite names no Pro.
- [x] T6 **Pro: referrals and export fields.** — `includes/Pro/Privacy/PrivacyReferrals.php` (new), `includes/Pro/Repositories/ReferralRepository.php`, `includes/Pro/Models/Referral.php`, `includes/Repositories/CustomerRepository.php` (read-only `find_referral_code()`), `includes/Pro/Enums/ReferralRejectReason.php`, `includes/Pro/YayLoyaltyPro.php`, `apps/admin/src/pro/referral/referrals.copy.ts`. [size: M] [after: T5] [risk: 3]
  - `PrivacyReferrals` hooks `yayloyalty_customer_detached`. It moves `advocate_user_id` and `friend_user_id` from the old id to the new one, and rejects with `ReferralRejectReason::ERASED` (added to `all()`) the `pending`/`on_hold` rows whose advocate is the old id and the `pending` rows whose friend is.
  - It hooks `yayloyalty_privacy_export_fields` to add tier name, birthday, referral code and the referrals list: each referral's shopper-facing status (`ReferralAccountText::status()`) and date, never the other person's identity, which is not the requester's data.
  - The SPA reject-reason copy gains "Customer data erased".
- [x] T7 **Tests.** — `tests/php/integration/Engine/Privacy/PrivacyEraseTest.php` (new), `tests/php/integration/Engine/Privacy/PrivacyExportTest.php` (new), `tests/php/unit/Utils/AnonymousIdTest.php` (new) [size: M] [after: T6]
  - An integration suite `tests/php/integration/Engine/Privacy/` covers the Verify checks.
  - A unit test covers `AnonymousId::is_anonymous()` and its range; the key rewrite is SQL and is proven by the integration suite.
- [x] T8 **Knowledge.** — `docs/knowledge/known-issues.md`, `docs/knowledge/architecture.md`, `docs/knowledge/helpers.md`, `includes/Services/CustomerActivityService.php` [size: S] [risk: 1]
  - Remove the privacy entry from `docs/knowledge/known-issues.md:25` and the `TODO(privacy-eraser)` at `CustomerActivityService.php:64`.
  - Add the detach flow, the anonymous id range and the new hooks to `docs/knowledge/architecture.md`.
  - Add `AnonymousId` and `ErasedAccount` to `docs/knowledge/helpers.md`.

## Verify
- ✅ Erasing a customer with a balance, lots, redemptions and activity leaves `DashboardRepository::net_balance()`, `liability_points()` and `sum_issued()`/`sum_redeemed()` over all time unchanged, and no row keeps the old user id or a key containing `:<old id>:` (integration) — proof: `yayh test run integration --filter Privacy` → OK (9 tests, 57 assertions), `test_erasing_keeps_store_totals_and_leaves_no_row_or_key_on_the_old_id`
- ⬜ The moved record lists as "Erased customer", with empty email, NULL birthday, notes and referral code, on GET `customers` and GET `customers/<anon id>` (integration) — the item route is proven (`test_the_erased_record_reads_as_erased_customer_and_the_account_starts_over`, plus NULL birthday, notes and code in the totals test); the list route shares the same `deleted_identity()` fallback but has no test
- ✅ After an erase, the same account has no customer row. Its first earn creates a 0-based record with a new `joined_at`. `find_user_by_referral_code( old code )` returns null, and on Pro the account gets a new code (integration) — proof: `yayh test run integration --filter Privacy` → OK (9 tests, 57 assertions), `test_the_erased_record_reads_as_erased_customer_and_the_account_starts_over`
- ✅ An order placed before the erase and refunded after it writes its clawback onto the anonymous record and leaves the new record's balance and pending unchanged. Completing a pre-erase order after the erase awards nothing (integration) — proof: `yayh test run integration --filter Privacy` → OK (9 tests, 57 assertions), `test_a_pre_erase_order_stays_with_the_erased_record`; it fails with the gate removed (125 vs 25)
- ✅ Erasing a deleted account's email blanks `email` and `display_name` in its `account_deleted` row and moves it to the anonymous id (integration) — proof: `yayh test run integration --filter Privacy` → OK (9 tests, 57 assertions), `test_erasing_a_deleted_accounts_email_blanks_its_snapshot`
- ✅ Erasing twice, or an email with no loyalty data, returns `items_removed: false` with no error (integration) — proof: `yayh test run integration --filter Privacy` → OK (9 tests, 57 assertions), `test_a_second_erase_or_an_unknown_email_changes_nothing`
- ✅ The export includes the groups "Loyalty points" (with redemption coupons), "Points history" and "Loyalty activity". On Pro, tier, birthday, referral code and referrals are present. With the export filter unhooked (Lite), they are absent and the export still completes (integration) — proof: `yayh test run integration --filter Privacy` → OK (9 tests, 57 assertions), `test_the_export_has_points_history_and_pro_fields`, `test_without_the_pro_filter_the_export_has_no_pro_fields` (redemptions are their own group, "Rewards redeemed")
- ✅ A customer with 5,000 ledger rows exports in 50 pages of at most 100 history rows, and erases in one call (integration) — proof: `yayh test run integration --filter Privacy` → OK (9 tests, 57 assertions), `test_five_thousand_rows_export_in_pages_of_100_and_erase_in_one_call`
- ✅ On Pro, a pending referral naming the erased user is rejected with reason `erased`, and an on-hold referral whose friend is erased still pays the advocate (integration) — proof: `yayh test run integration --id=P-14` → `test_an_open_referral_naming_the_erased_customer_is_rejected_and_moved`, `PrivacyReferralTest` OK
- ✅ `AnonymousId::is_anonymous()` and the range staying below 2⁵³ (unit); the idempotency-key rewrite is SQL, so the first integration check proves it — proof: `yayh test run unit` → OK (160 tests, 4573 assertions)
- ✅ `yayh test run all` → exit 0
- ⬜ `composer lint` → no new errors over the dev baseline — not passing as a command: it fails on the repo baseline (dev-1.1.1: 3014 errors). phpcs on every product file this branch changed → no errors; the new tests keep only the repo-wide `YayTests` namespace error every test file has
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0
- ⬜ Manual check: on the dev site, Tools › Erase Personal Data for a customer with points, then Tools › Export Personal Data for the same email, completes. The Customers list shows "Erased customer" and the dashboard totals are unchanged. — not run: it erases data on the dev site, left for How to test
- ⏭️ `./scripts/run.sh release lite <ver> --no-prompt` → the validator passes, and Lite names no Pro — not run (the release build was not permitted here); a grep of the branch's changed Lite files finds no Pro reference beyond two existing docblocks

## Risks
- **Personal data and money.** A bug in T1 could leave rows on the old id (the account keeps old points) or break key uniqueness. It all runs in one `Transaction::run`, so a failure rolls back. The integration test asserts that no row keeps the old id. Rollback: revert the PR. Erased records stay anonymous, which is the point of an erase.
- **A future user-keyed table** must join `detach_customer()`. The T1 docblock names the tables, and the integration test checks each one.
- **Downgrade to Lite.** Without Pro, the referrals table isn't re-keyed and its rows keep naming the old id. That is accepted, and noted in architecture.md.
- **Guest orders claimed after an erase.** An order created before the erase and claimed into the account later is skipped by the same date gate. That is intended.
- **WooCommerce orders keep `customer_id`.** Anonymising orders stays WooCommerce's own eraser setting, which is out of scope in the brief.
- **Multisite.** Tables are per blog. The eraser runs per site, as WordPress's tools do.
- Settled: BL-45. A review written before the erase is gated like an order; a re-run pre-erase import still credits the new record.
