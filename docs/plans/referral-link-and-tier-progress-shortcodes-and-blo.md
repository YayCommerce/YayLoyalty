---
id: P-28
title: Referral link and tier progress shortcodes and blocks
status: done
from: BS-18
roadmap: R-30
design:
picture: confirmed 2026-12-22
mockup:
type: feat
branch: feat/p-28-referral-link-and-tier-progress-shortcodes-an
pr: 330
editions: [pro, lite]
created: 2026-12-22
---
# P-28 Referral link and tier progress shortcodes and blocks

<!-- yay:links -->
[PR #330](https://github.com/YayCommerce/YayLoyalty/pull/330) · [BS-18](../brainstorms/2026-12-22-referral-link-and-tier-progress-shortcodes-and-blo.md) · [R-30](../roadmap/v1.1.2.md#r-30-referral-link-and-tier-progress-shortcodes-and-blocks) · [R-30 brief](../briefs/R-30-referral-link-and-tier-progress-shortcodes-and-blo.md)
<!-- /yay:links -->

## Goal
A Pro merchant places a shopper's referral link and their tier progress on any page, with a shortcode or a block. Done means every "Done when" line of the [R-30 brief](../briefs/R-30-referral-link-and-tier-progress-shortcodes-and-blo.md) holds:
- The Referral link and Tier progress blocks and shortcodes show a signed-in eligible shopper their own link and tier.
- Copy link copies the shopper's link and shows "Copied".
- A guest, a customer with no Referrals tab, a store with the feature off, or Pro with no active key sees nothing.
- In Lite the shortcodes print nothing and the blocks aren't offered.

Beyond the brief: the tier progress bar gives screen readers its value, on My Points and the launcher too.

## Decisions
- **Lite names the shortcodes, Pro fills them** (BS-18). Pro boots before `Placements::register()`, so a shortcode Pro added itself would be replaced.
- **Pro supplies the link, not its HTML** (developer). BS-18 has the filter return HTML. Returning the URL, or null for "show nothing", lets Lite's wrapper print and escape the link as it does the tier card.
- **The tier reads `AccountMyPoints::member_tier()`**, which validates Pro's answer (BS-18). A new filter would skip that.
- **The multiplier shows only in the new placement, when above 1x** (BL-65, the user, 2026-12-22).
- **A member with no tier sees nothing** (BL-66, the user, 2026-12-22), even when the first tier starts at 0 and they haven't been evaluated yet.
- **A customer who opted out or has an excluded role sees neither**, as on My Points (BS-18).
- **The two `block.json` files live under `includes/Pro/`** (developer), so the Lite zip doesn't list blocks it doesn't offer.
- **Icons and the "when it appears" lines ship in Lite's editor script** (BS-18), a deliberate exception to hard rule 2: they hold no Pro logic.
- **The `aria-value*` fix is part of this item** (the user, 2026-12-22).
- **No design step:** both parts reuse cards that exist, and the user went on to the plan (2026-12-22).

**Keeps working:** the Referrals tab, its class names and its field id, so a merchant's Custom CSS still applies; the four placements and their page builder elements; My Points and the launcher, which show no multiplier on the card.

**Not in this plan:** Elementor, Bricks and Divi elements, share buttons and a link for guests (the brief); live tier cards that refresh without a page load.

## Picture
From BS-18.

```
Preview: Referral link and tier progress shortcodes and blocks (proposed, nothing built)
Rests on: brief R-30 (ready). As the brief says: its steps, rules and done when.
Checked: 11 statements against the code, 2 differ (the -> lines)

Referral link                          Tier progress
+---------------------------------+    +---------------------------------+
| Your referral link              |    | Your tier                       |
| [https://...?yl_ref=AB12] [Copy |    | (crown) Silver tier 1.5x Points |
|                           link] |    | Tier Points        1,800 Points |
+---------------------------------+    | =======---   Progress to Gold   |
  Copy link -> "Copied" (2 seconds)    |                    700 to go    |
                                       +---------------------------------+

Adds:
  - In the editor, when the merchant has no link or tier of their own, the block shows one line saying
    when it appears, instead of an empty space. The store still shows nothing.
  - After a move from Pro to Lite, a placed block prints nothing on the store. In the editor, WordPress
    says the block isn't supported.
Data: no new option or table. A customer with no referral code gets one on first view, as on the
  Referrals tab today.
Decided: the multiplier shows in the new placement when above 1x; My Points stays as it is (BL-65).
Decided: a member with no tier yet sees nothing, as the brief says (BL-66).
Assumption: default titles are "Your referral link" and "Your tier". The link comes without the
  "Give $10, get ..." offer.
Assumption: a customer who opted out or has an excluded role sees neither, even while they hold a tier.
```

## Tasks
- [x] T1 Allow `aria-valuenow`, `aria-valuemin` and `aria-valuemax` in `Kses::storefront()` — `includes/Utils/Kses.php` [size: S]
- [x] T2 Move the link row (field, Copy link, live region) into a shared partial that takes the link and a field id, and its CSS rules into a new file imported by the account stylesheet after `points-card.css`, under `.yayloyalty-account` with the same class names. The Referrals tab prints the partial with its current id and visible label — `includes/Engine/Storefront/templates/referral-link.php` (new), `assets/storefront/account/referral-link.css` (new), `assets/storefront/account/rewards-tokens.css`, `includes/Pro/Storefront/templates/account-referrals.php`, `includes/Pro/Storefront/assets/account-referrals.css` [size: S]
- [x] T3 Add `[yayloyalty_referral_link]`: `Placements::referral_link()` asks the new internal filter `yayloyalty_member_referral_link` (`?string $link`, `int $user_id`) and prints nothing on null. Otherwise it prints the title ("Your referral link"), a screen-reader label and the partial with a unique id. Add `PlacementOptions::REFERRAL_LINK` (`referral-link`), which has only `title` and `show_title`. `AccountReferrals` answers with the member's link when `is_available()`, and enqueues the copy script then, through one method shared with the tab — `includes/Engine/Storefront/Placements.php`, `includes/Engine/Storefront/PlacementOptions.php`, `includes/Engine/Storefront/templates/placed-referral-link.php` (new), `includes/Pro/Storefront/AccountReferrals.php` [size: M]
- [x] T4 Add `[yayloyalty_tier_progress]`: `Placements::tier_progress()` prints nothing for a guest, for a customer `Launcher::viewer_can_earn()` refuses, or when `AccountMyPoints::member_tier()` (made public) gives no tier name. Otherwise it prints the title ("Your tier") and `tier-summary.php`, which gains an optional multiplier pill (`LauncherCopy::tier_multiplier()`) that only this placement turns on, above 1x. Add `PlacementOptions::TIER_PROGRESS` (`tier-progress`) — `includes/Engine/Storefront/Placements.php`, `includes/Engine/Storefront/PlacementOptions.php`, `includes/Engine/Storefront/AccountMyPoints.php`, `includes/Engine/Storefront/templates/tier-summary.php`, `includes/Engine/Storefront/templates/placed-tier-progress.php` (new) [size: M]
- [x] T5 Register both blocks. `Placements::register_block()` becomes the one way to register a block: it takes the shortcode's callback and an optional folder, wraps the output and sends the block's options to the editor script. `AccountReferrals` and `AccountTier` each register theirs on `init`, so Lite has neither. Both `block.json` files name the account stylesheet, as `points-balance` does — `includes/Engine/Storefront/Placements.php`, `includes/Pro/Storefront/AccountReferrals.php`, `includes/Pro/Storefront/AccountTier.php`, `includes/Pro/Storefront/blocks/referral-link/block.json` (new), `includes/Pro/Storefront/blocks/tier-progress/block.json` (new) [size: M]
- [x] T6 In the editor script, add the two icons and empty-preview lines ("Referral link: shows to signed-in customers while the referral program is on", "Tier progress: shows to signed-in customers who have a tier"), and register only the blocks PHP sent options for. The test needs aliases for the `@wordpress/*` globals — `apps/admin/src/blocks/index.tsx`, `apps/admin/src/blocks/blocks.icons.tsx`, `tests/js/vitest.config.mjs` [size: S]
- [x] T7 List both shortcodes in the readme as YayLoyalty Pro, without saying page builders have them, and update the knowledge docs: placements, blocks, the two filters and the moved CSS — `readme.txt`, `docs/knowledge/architecture.md`, `docs/knowledge/helpers.md`, `docs/knowledge/admin-spa.md` [size: S]

## Verify
- ✅ An eligible shopper gets their own link and their own tier with multiplier and progress, as shortcode and block, and `title` and `show_title` apply (integration) — proof: yayh test run integration → 551 tests pass, 25 of them P-28's
- ✅ The referral link prints nothing for a guest, an opted-out customer, an excluded role, the referral program off, the loyalty program off, and Pro with no key (integration) — proof: yayh test run integration → 551 tests pass, 25 of them P-28's
- ✅ Tier progress prints nothing for a guest, an opted-out customer, an excluded role, a member with no tier, tiers off, the loyalty program off, and Pro with no key (integration) — proof: yayh test run integration → 551 tests pass, 25 of them P-28's
- ✅ Without Pro's hooks, both shortcodes print an empty string and neither block is registered or sent to the editor (integration) — proof: yayh test run integration → 551 tests pass, 25 of them P-28's
- ✅ The multiplier shows above 1x and not at 1x, and My Points' card has none (integration) — proof: yayh test run integration → 551 tests pass, 25 of them P-28's
- ✅ The printed tier bar keeps `aria-valuenow`, `aria-valuemin` and `aria-valuemax` in the placement and on My Points (integration) — proof: yayh test run integration → 551 tests pass, 25 of them P-28's
- ✅ The editor script registers only the blocks it was sent options for (js) — proof: yayh test run js --id=P-28 → 2 tests pass, and one fails with the check removed
- ✅ On a page with two referral links, the second Copy link copies the link and shows "Copied" while the first stays unchanged, and at 375px neither placement scrolls sideways (e2e) — proof: yayh e2e run --grep @P-28 → 2 specs pass
- ✅ `yayh e2e run --grep @flow-referral-account` → exit 0
- ✅ `yayh test run all` → exit 0
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ `./scripts/run.sh build lite` → exit 0
- ⬜ Lite release zip: `scripts/validate-build.php` passes on it, and it holds no `block.json` for `referral-link` or `tier-progress` (manual) — not run: the release script needs the user to ask; Lite was built, and no shared PHP file this branch changed names Pro
- ✅ Block editor on Pro: both blocks are in the YayLoyalty category, the preview matches the store, and an admin with no tier sees the explaining line, not an empty block (manual) — proof: throwaway Playwright run and screenshot → both blocks listed under YayLoyalty, previews match the store page, the explaining line shows for an admin with no tier
- ✅ A Custom CSS rule for `.yayloyalty-referrals__copy` wins on a page with the shortcode and the launcher on, and on the Referrals tab (manual) — proof: throwaway Playwright run → the rule's colour and white-space apply on both pages, launcher on

## Risks
- **The Referrals tab changes underneath:** its link row and CSS move. Class names, field id and rule strength stay the same, and the existing browser spec covers it.
- **Personal output on any page:** a full-page cache that serves one signed-in shopper's page to another would show the wrong link, as with the points balance today.
- **Pages where support will ask "why is it empty?":** new members have no tier until they are evaluated. The editor line and the release note should say who sees the card.
- **A downgrade to Lite** leaves saved blocks that print nothing on the store; the editor says they aren't supported.
- **Data:** no table, option or meta changes. A customer with no referral code gets one on first view, as on the tab today, so uninstall has nothing new to remove.
- **Roll back** by reverting the PR. Pages that already hold the shortcodes would then show them as text.
