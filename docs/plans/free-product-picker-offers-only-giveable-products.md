---
id: P-22
title: Free product picker offers only giveable products
status: done
from: BL-37
roadmap: R-34
design:
picture:
mockup:
type: feat
branch: feat/p-22-free-product-picker-offers-only-giveable-prod
pr: 317
editions: [pro]
created: 2026-12-15
---
# P-22 Free product picker offers only giveable products

<!-- yay:links -->
[BL-37](../backlog/free-product-reward-picker-lists-variable-grouped.md) · [R-34](../roadmap/later.md#r-34-free-product-reward-picker-lists-only-products-the-reward-can-give)
<!-- /yay:links -->

## Goal
A Pro merchant choosing the product of a free product reward sees only products the reward can give, so Save never refuses a pick. Done means: variable, grouped, external and subscription products aren't in the picker, and Save refuses a subscription product sent any other way.

## Decisions
- Subscription products join the refused types. B-21 stopped the cart from giving them away (the renewal would be free for good), but Save still accepts one, so the merchant gets a reward no shopper can claim. Developer, 2026-12-15.
- The list is filtered in the database query, not after it. The picker shows 20 rows, so filtering those 20 could hide every giveable match. Developer.
- The field says which products are left out, so a merchant who searches for a variable product knows why it isn't there. Developer.
- **Keeps working:** the other product pickers (campaign exclusions, conditions) still list every product. A saved reward still shows its product. No data, option or migration.
- **Not in this plan:** choosing one variation of a variable product in the editor.

## Tasks
- [x] T1 Save refuses a subscription product, and `lookups/products` can answer only giveable products — `includes/Models/Reward.php`, `includes/Controllers/LookupRestController.php`, `tests/php/integration/Models/RewardFreeProductValidationTest.php`, `tests/php/integration/Controllers/LookupRestControllerTest.php` (new) [size: S]
- [x] T2 The reward editor's picker asks for giveable products only and says what is left out — `apps/admin/src/lib/api/lookup.api.ts`, `apps/admin/src/lib/queries/lookup.queries.ts`, `apps/admin/src/components/ui/custom/lookup-multi-select.tsx`, `apps/admin/src/pro/rewards/editor/RewardEditorSections.tsx`, `tests/e2e/specs/reward-editor.spec.ts` [size: S]

## Verify
- ✅ Save refuses a subscription and a variable subscription product (integration) — proof: `yayh test run integration --id=P-22` → OK
- ✅ The giveable lookup leaves out variable, grouped, external and subscription products, with and without a search term, also when more than 20 of them come first (integration) — proof: `yayh test run integration --id=P-22` → OK
- ✅ The plain product lookup still lists every type (integration) — proof: `yayh test run integration --id=P-22` → OK
- ✅ In the reward editor, searching a name shared by a simple and a variable product offers only the simple one, and it saves (e2e) — proof: `yayh e2e run --grep @P-22` → 3 passed

## Risks
- A reward already saved with a subscription product can't be saved again until another product is chosen. No shopper can claim it since B-21, and the message says why.
- Roll back by reverting the PR: nothing is stored.
