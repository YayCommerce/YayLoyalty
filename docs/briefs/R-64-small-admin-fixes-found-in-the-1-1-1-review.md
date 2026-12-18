---
item: R-64
title: Small admin fixes found in the 1.1.1 review
status: ready
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-64 Small admin fixes found in the 1.1.1 review

<!-- yay:links -->
[R-64](../roadmap/v1.1.2.md#r-64-small-admin-fixes-found-in-the-111-review)
<!-- /yay:links -->

## In one line
Seven small fixes from the 1.1.1 review. They cover a quietly smaller points discount, long reward and campaign lists, three admin form slips, wrong plurals and a failing code check.

## Problem
- How we know: code review of v1.1.1, 2026-12-18.
- 1. A shopper with 600 points spends 500 on another device. Their open checkout shows 500 points off; Place order gives only 100 points off, with no notice. How others do it: WP Swings blocks the order with "Your points balance no longer covers the points applied"; YITH (free) places it quietly.
- 2. Rewards and Campaigns (Pro) load only the first 100 rows, archived ones included; the rest can't be seen.
- 3. A Spend milestone campaign (Pro) accepts a Spend amount of 0, then Save shows "The campaign config has an unknown key or a value of the wrong type."
- 4. A Customer role condition (Pro) never matches a role whose name has capital letters, such as Wholesale_VIP. Not yet reproduced on a site.
- 5. Counts such as "1 program members", "1 campaigns", "1 archived" and "1 already imported" use one form for every number.
- 6. The admin app's code style check (lint) fails on one line.
- 7. On Customers, a search typed and then a filter changed within a moment drops the search.

## What the user sees
1. At checkout, if the points discount would shrink because the balance changed, the order is not placed. The discount is updated to what the balance now covers, and a notice says so. The shopper places the order again at the new price.
2. YayCommerce › YayLoyalty › Rewards and Campaigns list every row, and the count above the table gives the real total.
3. In a Spend milestone campaign, a Spend amount of 0 shows "Enter an amount above 0." under the field, before saving.
4. A Customer role condition matches the customer's role whatever its letter case.
5. Counts read right in English and in translations: "1 program member", "2 program members".
6. On Customers, typing a search and then changing a filter keeps both.

## Rules and edge cases
- Fix 1 covers the points discount, in classic and block checkout. The order is stopped, never placed with a quietly smaller discount. A picked reward that can't be paid already stops checkout.
- Fix 2 loads every reward and campaign at once; paging through the table stays in the browser, with no 100-row limit.
- Fixes 2, 3 and 4 are Pro; 1, 5, 6 and 7 are in both.
- No stored data changes.

## Out of scope
- Search or sorting across pages for Rewards and Campaigns.
- Other lint warnings or PHP code-style errors.

## Done when
- [ ] A shopper whose balance dropped elsewhere has the order stopped, sees a notice and the updated discount, and pays the new price only after placing the order again.
- [ ] With 120 rewards and 120 campaigns, both lists show all rows and count 120.
- [ ] Spend amount 0 shows "Enter an amount above 0." and nothing is saved.
- [ ] A Customer role condition on Wholesale_VIP matches a customer with that role.
- [ ] With one member, Customers reads "1 program member"; campaign and import counts read right for 1 and 2.
- [ ] A search followed within a moment by a filter change keeps both on Customers.
- [ ] Each small issue listed in the brief is fixed, and pnpm lint passes.

## Open questions
- None.

## For developers
1. `includes/Engine/Redemption/RedemptionService.php:483-485`: `checkout_error()` returns null when any points apply.
2. `src/pro/rewards/RewardTable.tsx:34`, `src/pro/campaigns/CampaignTable.tsx:106`: `perPage: 100`, client paging. Fix: fetch all rows (drop the cap), keep client paging.
3. `CampaignEditorEarnMilestone.tsx:87` vs `includes/Pro/YayLoyaltyPro.php:320` (`min 0.01`).
4. `includes/Pro/Services/ConditionCompare.php:14-22` compares case-sensitively; slugs are lowercased on save.
5. `__` for counts: `CustomersPage.tsx:122`, `CampaignTable.tsx:287/300`, `campaign-labels.ts:62`, `tools-page.copy.ts:111`.
6. Empty `catch {}` at `apps/admin/src/lib/api/api.ts:153` (`no-empty`).
7. `CustomersPage.tsx:96`, `customer-drawer.tab-query-state.ts:29/35`.
