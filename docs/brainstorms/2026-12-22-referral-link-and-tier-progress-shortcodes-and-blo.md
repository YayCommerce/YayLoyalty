---
id: BS-18
title: Referral link and tier progress shortcodes and blocks
status: decided
from: R-30
decision: Lite names the shortcodes, Pro fills them
picture: confirmed 2026-12-22
mockup:
created: 2026-12-22
---
# BS-18 Referral link and tier progress shortcodes and blocks

<!-- yay:links -->
[R-30](../roadmap/v1.1.2.md#r-30-referral-link-and-tier-progress-shortcodes-and-blocks) · [R-30 brief](../briefs/R-30-referral-link-and-tier-progress-shortcodes-and-blo.md)
<!-- /yay:links -->

## Problem
A shopper's referral link shows only in My Account > Referrals, and their tier progress only in My Points and the launcher. A Pro merchant who builds a rewards page, or turns those built-in spots off, can't show either one there. The points card, Ways to earn, Ways to redeem and the redeem card already have shortcodes and blocks.

The brief for R-30 is ready and settles the behaviour. This brainstorm settles how, and what the brief leaves out.

**Checked in the code (read, not run):**
- **The multiplier is not on the My Points card.** The brief asks for "their tier, its multiplier and progress, the same card as at the top of My Points". The multiplier prints only in the All tiers table (`includes/Engine/Storefront/templates/account-tier.php:67`). The data already carries it (`AccountTier::member_tier()`).
- **A member below the first tier has a card today.** It reads "No tier yet", with progress to the first tier (`templates/tier-summary.php:27`). The brief says such a customer sees nothing.
- **Pro boots before `Placements::register()`** (`includes/YayLoyalty.php`), so a shortcode Pro adds in `boot()` would be replaced by a Lite one of the same name.
- **The block editor script is one file for both editions** and registers every block in its list (`apps/admin/src/blocks/index.tsx`), whether or not PHP registered it.
- **The link field has a fixed id** (`yayloyalty-referral-link` in `account-referrals.php`), and the copy script and Referrals stylesheet load only on that tab (`AccountReferrals::enqueue()`).

## Picture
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
-> product owner: the brief wants the multiplier and "the same card as My Points", but that card has no
  multiplier. Leaning: show it in the new placement when above 1x; My Points stays as it is.
-> product owner: the brief hides the card from a customer with no tier; My Points shows them "No tier
  yet" with progress to the first tier. Leaning: follow the brief.
Assumption: default titles are "Your referral link" and "Your tier". The link comes without the
  "Give $10, get ..." offer.
Assumption: a customer who opted out or has an excluded role sees neither, even while they hold a tier.
```

## Direction
**Lite names the shortcodes, Pro fills them.**

1. **Shortcodes.** `Placements` registers `yayloyalty_referral_link` and `yayloyalty_tier_progress` in both editions, and both print nothing in Lite, never the raw text. The link's HTML comes from a new internal filter that Pro answers from a class in `includes/Pro/Storefront/`. The tier needs no new filter: it reads `AccountMyPoints::member_tier()` (private today), which already asks Pro and validates the answer, including the colour printed into a style attribute.
2. **Same wrapper and gate as the other placements.** Output goes through `Placements::render()`, which already covers the program being off, Pro without a key, escaping and failures. The referral link also asks `AccountReferrals::is_available()`; the tier asks `Launcher::viewer_can_earn()` and needs a tier.
3. **Options.** `PlacementOptions` already gives an unknown placement `title` and `show_title`, and nothing more is needed.
4. **Tier card.** Reuses `tier-summary.php` with that data, and prints nothing when the member has no tier. The multiplier is an addition only this placement turns on (`LauncherCopy::tier_multiplier()`).
5. **Link.** The link field and button move from `account-referrals.php` into a partial that the tab and the placement share, with an id unique to each copy. Their CSS rules move from `account-referrals.css` into the shared account stylesheet, where the Pro-only tier card's rules already are. `referral-link.js` handles several links on a page and is enqueued only when a placement prints one.
6. **Blocks.** Pro registers the two blocks. The editor script registers a block only when PHP sent its options, so Lite doesn't offer them. Their icons and the "when it appears" lines stay in the shared editor script, so they ship in Lite too: a deliberate exception to hard rule 2, as they hold no Pro logic.
7. **Progress bar values.** `Kses::storefront()` drops `aria-valuenow`, `aria-valuemin` and `aria-valuemax`, so the tier bar loses its values for screen readers. R-30 adds the three to the allowlist, which fixes the existing cards as well (decided by the user, 2026-12-22).
8. **Docs.** The readme's shortcode list, `docs/knowledge/architecture.md` and `helpers.md`.

Size: **M**. Mostly Pro, with a small seam in Lite's `Placements` and the editor script.

Why this one: it meets the Lite rule in the brief, keeps Pro attached only through filters, and reuses the card, the copy script and the gates.

What would change my mind: a decision to offer the tier card in Lite, or to add the page builder elements now. Then the placements would belong in Lite's own list.

## Discarded
- **B. Pro registers everything itself:** smaller, but Lite would print `[yayloyalty_referral_link]` as text on the page, against the brief.
- **C. Link and tier as options of the Points balance block:** less code, but neither could be placed alone, against the brief.

## Risks and edge cases
- **Downgrade to Lite:** a page saved with the blocks must print nothing on the store, and its shortcodes must print nothing.
- **Lite zip:** no Pro namespace outside the one guarded call; `scripts/validate-build.php` checks it.
- **Same page twice:** the link placed on the Referrals tab, or two link blocks, need distinct ids and each its own working Copy button.
- **Editor preview:** the preview comes over REST as the merchant, where styles queued during render don't reach the editor. The shared account stylesheet, named in each `block.json`, covers both blocks.
- **Custom CSS order:** with the launcher on, Pro's Custom CSS prints in the head (`CustomCss::maybe_enqueue()`), so a stylesheet a shortcode adds later could override it. Keeping the link's rules in the account stylesheet avoids that.
- **New members see no tier card:** a member gets a tier only once evaluated, even when the first tier starts at 0. On the local site 3 of 8 customers had none, with Bronze at 0. The user chose to hide the card for them (BL-66).
- **Page caching:** the output is personal. A full-page cache that serves one signed-in shopper's page to another would show the wrong link, as with the points balance today.
- **Tier card outside its section:** its styles are written for My Points and the launcher; check it in a narrow column.
- **Progress bar for screen readers:** the wider allowlist (Direction, 7) also changes My Points and any other surface that prints the bar through it. Check the values survive there too.

## Open questions
None. Settled by the user on 2026-12-22: the multiplier shows in the new placement only (BL-65), and members with no tier see nothing (BL-66).
