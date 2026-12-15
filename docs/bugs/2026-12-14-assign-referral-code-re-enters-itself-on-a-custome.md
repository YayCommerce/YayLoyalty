---
id: B-20
title: assign_referral_code re-enters itself on a customer's first touch
status: fixed
severity: low
editions: [pro]
found_in: 1.1.1
fixed_in: 1.1.1
branch: fix/b-20-assign-referral-code-re-enters-itself-on-a-cu
pr: 306
created: 2026-12-14
---
# B-20 assign_referral_code re-enters itself on a customer's first touch

<!-- yay:links -->
[PR #306](https://github.com/YayCommerce/YayLoyalty/pull/306)
<!-- /yay:links -->

## Symptoms
Nothing a merchant or shopper sees. On a customer's first touch through a referral code (My Account → Referrals, the referrals REST route, or `PrivacyEraseTest`'s flow), `CustomerRepository::assign_referral_code()` calls itself a second time before it returns, so the first-touch request runs the code lookup, the row upsert and the code UPDATE twice. The code it returns is right.

## Environment
YayLoyalty Pro 1.1.1 (`dev-1.1.1` at c76e9fcf), any WordPress, WooCommerce and PHP. Only Pro registers `ReferralCodeAssigner` (`includes/Pro/YayLoyaltyPro.php:180`).

## Repro steps
1. Pro active, a user with no `yayloyalty_customers` row.
2. Call `( new CustomerRepository() )->assign_referral_code( $user_id )` outside a transaction (what `AccountReferrals.php:188` and `CustomerReferralsRestController.php:56` do).
3. Count the calls: `assign_referral_code` runs twice, the second time from the `yayloyalty_customer_created` hook.

## Root cause
`assign_referral_code()` (`includes/Repositories/CustomerRepository.php:83`) calls `ensure_row()` on its first attempt (`:101`). When that inserts the row, `ensure_row()` fires `yayloyalty_customer_created` through `Transaction::after_commit()` (`:159-161`), which runs the callback at once when no transaction is open (`includes/Database/Transaction.php:66-69`). Pro's `ReferralCodeAssigner::on_customer_created()` (`includes/Pro/Referrals/ReferralCodeAssigner.php:19,28`) handles that hook by calling `assign_referral_code()` again, for the same user, while the outer call is still running. The inner call stores the code; the outer call's UPDATE then matches nothing (`referral_code IS NULL` fails) and its next loop finds the code. So the result is right, but the work runs twice. Confidence: high (traced through the code; no runtime log needed).

**Why now:** since 418547da (P-6, "give a new customer a referral code at once"), which added the hook listener next to the existing on-first-use path.
**Blast radius:** every caller of `assign_referral_code()` (`AccountReferrals`, `CustomerReferralsRestController`, privacy erase tests) and every other first-touch path that fires `yayloyalty_customer_created` (`ensure_and_lock()`, `PendingPoints`, `CustomerActivityListener`): those must still get a code from the listener.

## Fix options
1. **(recommended)** `CustomerRepository` remembers which user it is assigning a code for (a static set, cleared in `finally`), and `ReferralCodeAssigner::on_customer_created()` returns early for that user. Other first-touch paths still get their code from the listener. Pro only; two files.
2. Unregister the listener while `assign_referral_code()` runs (`remove_action`/`add_action`): couples the repository to a Pro class.

## Regression test proposal
[integration] `ReferralCodeAssignerTest::test_assigning_a_code_on_first_touch_stores_it_once` (`tests/php/integration/Pro/Referrals/ReferralCodeAssignerTest.php`): count the `UPDATE … SET referral_code` queries through the `query` filter while `assign_referral_code()` creates a new customer's row; it must be 1 (it is 2 before the fix). The listener's own job (`ensure_row()` on a new user still leaves a code) is covered by the existing `test_a_row_first_created_by_a_ledger_touch_gets_a_code`.

## Fix
`CustomerRepository::assign_referral_code()` now records the user it is assigning a code for (cleared in `finally`), and `ReferralCodeAssigner::on_customer_created()` returns early for that user, so a first touch stores the code once. Other first-touch paths (`ensure_row()` from the ledger) still get their code from the listener. Verified with `ReferralCodeAssignerTest::test_assigning_a_code_on_first_touch_stores_it_once` (fails without the fix: 2 code UPDATEs; passes with it) and the referral, account and privacy integration tests (19 tests, 79 assertions).
