---
id: B-6
title: Duplicating a paused reward or creating one as Paused fails
status: fixed
severity: medium
editions: [pro]
found_in: 1.1.0
fixed_in: 1.1.0
branch: fix/b-6-duplicating-a-paused-reward-or-creating-one-as
pr: 252
created: 2026-12-01
---
# B-6 Duplicating a paused reward or creating one as Paused fails

<!-- yay:links -->
[PR #252](https://github.com/YayCommerce/YayLoyalty/pull/252)
<!-- /yay:links -->

## Symptoms
QA (Daisy): Rewards → ⋯ on a **Paused** reward → Duplicate → "Add a reward" opens with "Free product (copy) (copy)" → **Save reward**: error toast "A new reward starts active or as a draft." Nothing is created. Save as draft works.

## Environment
YayLoyalty Pro 1.1.0 (also `dev` at cc78576a), any WordPress/WooCommerce; reward editor in the admin SPA.

## Repro steps
1. Rewards → pause any non-built-in reward (or have one paused).
2. ⋯ → Duplicate → Save reward: error "A new reward starts active or as a draft."
3. Also: Add reward → any type → set Status to **Paused** → Save reward: same error.

## Root cause
The create endpoint accepts only `active` and `draft`, while the editor offers `paused` on create:
- `RewardRestController::create_item()` rejects any other status: `includes/Controllers/RewardRestController.php:180-184`.
- The editor's status choices are `active`, `paused`, `draft` for every non-built-in reward, new ones included: `apps/admin/src/pro/rewards/editor/reward-editor.form.ts:53`, `RewardEditorStatusFields.tsx:16-18`.
- Duplicate seeds the form from the source reward, status included (`reward-editor.form.ts:115`, `:130-136`), and Save writes that status (`:139-141`), so a paused source always hits the rejection.

The rule dates from the editor's first version (`106f88c7`, #44); `paused` became a choice in `b00f7777` (#84) without the server rule following. Campaigns accept any status on create (`includes/Controllers/CampaignRestController.php:203`).

Confidence: **high**: the rejection and the offered choice are both read directly from the code, and the message is exactly the one in the screenshot.

## Fix options
1. **(Recommended)** Let a new reward start `active`, `paused` or `draft` (still not `archived`) in `RewardRestController::create_item()`, and say so in the message. Matches what the editor offers and what campaigns allow; a duplicate of a paused reward is created paused. Pro behaviour only (the Lite UI creates no rewards).
2. Client side: map a duplicate's `paused` to `active` and drop Paused from the create-mode choices. Puts a copy live without the merchant choosing it, and changes the editor.

## Regression test proposal
[integration] `RewardRestControllerTest::test_a_new_reward_can_start_paused` (`tests/php/integration/Controllers/RewardRestControllerTest.php`, `@group B-6`): POST a reward with `status=paused` → 201/200 and the stored row is `paused`; `status=archived` is still rejected. Integration: the rule lives in the REST controller.

## Fix
`RewardRestController::create_item()` now accepts `paused` as well as `active` and `draft` for a new reward (still not `archived`), and its message says so. That is the set the editor offers on create, and the one `update_item()` already accepted, so nothing downstream sees a new state: a paused reward is not live (`RewardRepository::live_of_types()` selects active only), and sort order, slug and the built-in rules don't depend on status. A duplicate of a paused reward is created paused.

Verified:
- ✅ `[integration] RewardRestControllerTest::test_a_new_reward_can_start_paused` (`@group B-6`): fails without the fix with "A new reward starts active or as a draft.", passes with it; `::test_a_new_reward_still_cannot_start_archived` passes.
- ✅ On the worktree's wp-env site: create with status paused → 200 paused; duplicate of it → 200 paused; both listed as paused.
- ✅ `yayh check`: build, unit, integration and js tests pass; debug markers and unused symbols clean. ⚠️ lint fails on the known `dev` baseline; phpcs on `RewardRestController.php` is clean, the new test only has the repo-wide `YayTests` namespace prefix error.
- ✅ Review: `yayh review diff` clean; bug reviewer clean.
