---
id: B-14
title: A review approved again does not give its points back
status: fixed
severity: medium
editions: [pro, lite]
found_in: 1.1.1-rc.2
fixed_in: 1.1.1
branch: fix/b-14-a-review-approved-again-does-not-give-its-poi
pr: 295
created: 2026-12-11
---
# B-14 A review approved again does not give its points back

## Symptoms
A shopper loses their review points when the merchant unapproves the review, marks it as spam or trashes it, and doesn't get them back when it is approved again.

## Environment
YayLoyalty 1.1.1-rc.2 built zips, WordPress 7.2, WooCommerce 11.3.1. Found in P-20's browser run.

## Repro steps
1. Approve a product review: +50.
2. Unapprove it: −50.
3. Approve it again: nothing.

## Root cause
`includes/Engine/Earning/Listeners/ReviewListener.php:82`: approval awards under the key `earn:{user}:comment:{id}:review`, which the first approval spent, so the second is a duplicate. `Engine/Admin/ReviewPointsNote.php:13` documents it as intended. The product owner decided on 2026-12-11 that the points come back. Confidence: high.

**Why now:** since review points shipped; the rule changed.
**Blast radius:** unapproving again, the note in Products › Reviews, and tier points.

## Fix options
1. Give back what the reversal took, as a new earn row with a numbered key, `review_2` (recommended).
2. An adjust row: `lifetime_earned` and tier points would stay lower.

## Regression test proposal
[integration] approve, unapprove, approve, unapprove, approve: the points follow each time, and an approval that fires twice pays once.

## Fix
Unapproving a review took its points back, and approving it again gave nothing. The shopper now gets back what was taken.

- `ReviewListener::on_approved()` asks `Reversal::restore_review()` when the review was already paid.
- `LedgerService::earn_again()` writes a new earn row worth what the reversals took, keyed `review_2`, `review_3`…
- A review's reversal is matched to its own approval, so repeated rounds never mix.
- The note under a review in Products > Reviews says how to give the points back.
- Points given back don't count toward the daily limit a second time.
- An approved review holding no points no longer blocks another review of the same product.

Verified: `yayh test run integration`: 356 OK. Of the first 4 tests, 3 failed without the fix.

Decided:
- Giving points back sends no second "points earned" email.
- Nothing is given back while the review wouldn't earn today: program paused, customer opted out, campaign off, or another review of the product already paid.
- The daily limit doesn't cut it or count it: those points were counted when first earned.
- Reports count given-back points as issued again, as they already do for a restored refund.
- Points that had expired aren't given back.
