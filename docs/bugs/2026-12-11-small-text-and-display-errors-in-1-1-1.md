---
id: B-17
title: Small text and display errors in 1.1.1
status: fixed
severity: low
editions: [pro, lite]
found_in: 1.1.1-rc.2
fixed_in: 1.1.1
branch: fix/b-17-small-text-and-display-errors-in-1-1-1
pr: 298
created: 2026-12-11
---
# B-17 Small text and display errors in 1.1.1

## Symptoms
Texts and figures that read wrong:
- Cart and checkout blocks, Pro: removing the friend's discount names the code `yl-referral-3`.
- "The discount cannot be more than this order allows" above a cart just emptied.
- Launcher, Pro: "Place 1 orders".
- Order notes: raw codes, as "No points earned: not_eligible."
- Rewards, Pro: the Redeemed column is always "—".
- Ledger: "+1000" without a separator.
- Referrals, Pro: "1 referrals".
- Setup wizard: "1 points per $1.00"; Lite's step 4 promises custom CSS.
- Breadcrumb: "First_order".
- Design: "Store staff are hidden by default", which is not so.
- Saving a customer segment, Pro: the text leaves out Tier, which is saved.
- Privacy export, Pro: "Friends referred" is blank when there are none.

## Environment
YayLoyalty 1.1.1-rc.2 built zips, WordPress 7.2, WooCommerce 11.3.1. Found in P-20's browser run.

## Repro steps
See each line above.

## Root cause
One per text: `ReferralCoupon.php:114`, `RedemptionService.php:552`, `MilestoneEarnRow.php:70`, `OrderListener.php:228`, `RewardTableRow.tsx:95`, `ledger.helper.ts:141`, `referrals.copy.ts:11`, `ReviewProgramStep.tsx:26`, `LauncherLookStep.tsx:71`, `Footer.tsx:22`, `design-settings.copy.ts:59`, `CustomersSaveSegmentDialog.tsx:61`, `PrivacyReferrals.php:68`. Confidence: high.

**Why now:** each since its screen shipped.
**Blast radius:** none: texts only.

## Fix options
1. Correct each (recommended).

## Regression test proposal
none for the texts: manual check of each. [integration] the order note shows the reason in words.

## Fix
Small texts and figures that read wrong, found by the 1.1.1 test run.

- Cart and checkout blocks: removing a reward or the friend's discount no longer shows a notice naming its internal code.
- "The discount cannot be more than this order allows" no longer shows above an emptied cart.
- Launcher: "Place 1 order".
- Order notes: the reason in words instead of a code.
- Rewards: the Redeemed column shows a count.
- Ledger: points with a separator (the CSV stays plain).
- Referrals and setup wizard: singular texts; Lite's wizard no longer promises Pro features.
- Breadcrumb "First Order"; the Hide for roles and Save segment texts; "Friends referred: None" in the privacy export.
- Points cost and Points to reach have labels screen readers can read.

Verified: `yayh test run integration`: 350 OK, with the two order-note tests updated to the new text. `tsc`: no errors.

Decided:
- Redeemed counts rewards still on an order: not cancelled, refunded or removed.
- Removing a reward's chip shows no notice: its row leaving the totals is the feedback.
