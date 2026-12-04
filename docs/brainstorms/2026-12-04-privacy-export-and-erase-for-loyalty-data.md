---
id: BS-10
title: Privacy export and erase for loyalty data
status: decided
from: R-9
decision: Re-key to anon id
created: 2026-12-04
---
# BS-10 Privacy export and erase for loyalty data

<!-- yay:links -->
[R-9](../roadmap/sprint-2.md#r-9-privacy-export-and-erase-for-loyalty-data) · [R-9 brief](../briefs/R-9-privacy-export-and-erase-for-loyalty-data.md)
<!-- /yay:links -->

## Problem
A store owner who gets a GDPR request today can't answer it for loyalty data. WordPress's Tools › Export/Erase Personal Data finds nothing from YayLoyalty: no `wp_privacy_personal_data_exporters` or `_erasers` filter is registered (`TODO(privacy-eraser)` at `includes/Services/CustomerActivityService.php:64`, known-issues.md:25). The R-9 brief sets the rules. Erasing **detaches** the loyalty record instead of deleting it: the old record keeps its balance and every history row's points, it's never linked to the person again, and the account starts a fresh record at 0.

What the code does today, and why the obvious fit fails:
- **The record *is* the user id.** `yayloyalty_customers` has `user_id` as its primary key (`includes/Database/Schema/CustomersTable.php:204`). The ledger, lots, redemptions, `customer_meta` and Pro referrals (`advocate_user_id`, `friend_user_id`, `includes/Pro/Database/ReferralsTable.php:22`) all hang off it. Blanking columns in place leaves the old record on the same id, so the account can't get a new record at 0.
- **Ledger keys name the user.** `IdempotencyKey::compose()` builds `earn:7:order:1234:purchase` (`includes/Engine/Earning/IdempotencyKey.php:12`). If the old rows keep `7` in their keys, they stay linked to the account. A signup-style row also references the user id itself (`reference_type` user).
- **Deleted accounts already work by user id with no `wp_users` row.** The Customers list falls back to the `account_deleted` snapshot when the join is NULL (`includes/Controllers/CustomerListFormatter.php:98`, `CustomerRestController.php:118`). The referral lookup inner-joins `wp_users` (`includes/Repositories/CustomerRepository.php:55`), so a code on a record with no account already stops working.
- **Refunds follow the order, not the user.** `Reversal::refund()` reads `earn_rows_for_order()` and writes onto each earn row (`includes/Engine/Earning/Reversal.php:74`). A clawback for an old order lands on whichever record owns that order's earn rows.
- **A deleted account is found only by email in its snapshot.** `record_account_deleted()` stores `email` and `display_name` in `customer_meta` (`CustomerActivityService.php:65`).
- **Rule 3:** only `LedgerService` writes ledger rows, balances and lots, inside `Transaction::run`.

Assumptions (no question asked, because the brief settles the rules):
- Exporters and erasers are WordPress's paginated callbacks: export in pages of about 500 history rows, so 5,000 rows fit a 30-second limit. Erase is one set-based pass: one `UPDATE … WHERE user_id = N` per table.
- WooCommerce's own order eraser is untouched. Whether orders are anonymised stays WooCommerce's "Remove personal data from orders" setting.

## Direction
**Move the old record to a fresh anonymous id ("re-key"), in one LedgerService transaction.** Size **M**.

How it works:
1. **Exporter (Lite).** A `Privacy` class in `includes/Engine/` registers `wp_privacy_personal_data_exporters`. Group "Loyalty points": balance, lifetime earned/redeemed, joined date. Group "Points history": paginated ledger rows, plus the redemption coupons used (code and value). Group "Loyalty activity": `customer_meta` rows the customer may see. It resolves the email with `get_user_by( 'email' )`. If there's no such user, it uses the `account_deleted` snapshot's email. Pro adds tier, birthday, referral code and referrals through a `yayloyalty_privacy_export_fields` filter (rule 1). On Free those are simply absent.
2. **Eraser (Lite).** It resolves the user id the same way, then calls `LedgerService::detach_customer( $user_id )`. Inside `Transaction::run` under the customer lock, that method:
   - Takes a new anonymous id `T` from an option sequence in a reserved range (`9000000000000000000 + n`). That range is below `PHP_INT_MAX` and far above any real WordPress user id. It is a positive id, so `IdempotencyKey` still accepts it.
   - Moves `user_id` N→T in customers, ledger, lots and redemptions.
   - Rewrites each ledger key's user segment (`earn:7:…` → `earn:T:…`) and `reference_id` where the reference is the user. Clears `note`/`customer_note` (the brief drops both notes), birthday and `referral_code`.
   - Points and `balance_after` don't change, so every dashboard sum stays the same, by construction.
3. **Activity rows.** `customer_meta` rows move to T, and in the `account_deleted` snapshot the `email`/`display_name` are blanked. An `erased` marker lets `CustomerListFormatter::identity()` render "Erased customer", on the same fallback a deleted account already takes.
4. **Pro.** It hooks a `yayloyalty_customer_detached( $old, $new )` action to re-key `advocate_user_id`/`friend_user_id` and blank stored friend emails. Past referrals then read "Erased customer".
5. **New record.** Nothing is created at erase time. `ensure_row()` creates the 0-point record (new `joined_at`, new code on first use) the next time the account earns or opens My Points, as for any new member.
6. **Old orders.** The eraser stores the erase time on the account (`_yayloyalty_erased_at` user meta, which holds no personal data). The earn paths (`OrderListener::on_awardable/on_stageable`) skip an order created before it. Refunds and cancels of old orders already follow the earn rows to T, so they never touch the new record. If an old order has pending points, they move with the record.
7. **Re-running.** An email with no record, or a second erase, finds nothing on N and returns `items_removed: false` with no error.

Why this one: it reuses the deleted-account path that already works (no `wp_users` row means no name on the list and no referral code), and it keeps totals equal by construction because no point value is rewritten. Every customer query keeps working on `user_id`. The cost is one set-based method and a sequence option. There is no schema change, so no migration (rule 5).

What would change my mind: if some report or the expiry cron treats `user_id`s with no `wp_users` row as orphans and deletes them, the totals would drift. Check that before building. Another trigger: the team wants erase to also strip the WooCommerce order link, which makes T reachable through `order_id` → order → customer. In that case WooCommerce's order eraser has to run too.

## Discarded
- **Anonymise in place (blank columns, keep user_id).** The account would keep its old balance and history. That breaks "starts again at 0, nobody can spend the old points".
- **Loyalty id indirection (new `loyalty_id` key that the account maps to).** It's the cleanest model, but it changes every table's key and every query by `user_id`, plus a migration. That's L or more, for the same result as a re-key.
- **Delete the rows and write one aggregate row to a pool account.** Totals survive, but "every history row's points" doesn't, and the per-campaign and daily dashboard charts would shift.

## Risks and edge cases
- **Missed tables.** Every table or Pro table keyed by user id must move: customers, ledger, lots, redemptions, `customer_meta`, Pro referrals. A new table added later must join `detach_customer()`, so a test should list the tables.
- **Uniqueness.** The rewritten keys stay unique because T is fresh. A crash mid-way rolls back the whole transaction.
- **Caches.** Object-cached customer rows and balance transients for N must be flushed after the move.
- **Concurrent checkout.** An order checking out while the erase runs takes the same customer lock, so it lands either before the move (and goes with it) or after (onto the new record).
- **Expiry and tier crons** walk `user_ids_after()`. T is a valid id, so its lots still expire on schedule. Totals change only through that normal expiry, as they would have anyway. Emails to T find no user and must be skipped.
- **Editions.** On Lite after a Pro downgrade, the birthday/tier columns still get cleared. The Pro referrals table isn't touched without Pro, so a downgraded site that erases leaves referral rows naming the old id. Note it, or have Lite blank them if the table exists.
- **PHP 7.4.** The sequence lives in an int below `PHP_INT_MAX`, with no 64-bit unsigned overflow.

## Open questions
None. Decided: the export lists redeemed coupons (code and value) under "Points history".
