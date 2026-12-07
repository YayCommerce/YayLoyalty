---
id: BS-11
title: Apply the Pro custom CSS safely on the storefront
status: decided
from: R-24
decision: Clean in the shared schema, print from Pro
picture: confirmed 2026-12-07
mockup:
created: 2026-12-07
---
# BS-11 Apply the Pro custom CSS safely on the storefront

<!-- yay:links -->
[R-24](../roadmap/v1.1.1.md#r-24-apply-the-pro-custom-css-safely-on-the-storefront) · [R-24 brief](../briefs/R-24-hide-or-render-the-pro-custom-css-field.md)
<!-- /yay:links -->

## Problem
Pro merchants can type and save CSS in YayLoyalty › Settings › Design › Custom CSS, but nothing prints it and the help text says "Saved, not yet applied to the storefront" (`design-settings.copy.ts:78`). It was held back because CSS can leak page data to another site (a rule that loads an outside image only when a field has a given value). R-24 and its `ready` brief settle what merchants and shoppers get. This brainstorm settles how to build it.

Checked against the code:
- The field is stored in the Design option in both editions (`DesignSchema.php:34`, `:78`), and every read goes through the same coercion as a save (`DesignHelper::sanitize_output()`, `DesignHelper.php:78`). So CSS cleaned by the coercion is also cleaned when old stored CSS is read.
- Today the `textarea` coercion runs `sanitize_textarea_field()` (`DesignCoercion.php:41`). That strips `%xx` sequences, which would break percent-encoded inline SVG (`data:image/svg+xml,%3Csvg…`). The brief keeps inline images.
- Every storefront element enqueues a YayLoyalty style handle: launcher (`Launcher.php:63`), My Points, Referrals and placements (`ScriptName::ACCOUNT_STYLE`, also in each block.json), redeem card on classic and block checkout (`RedeemCard::enqueue_assets()`), product and thank-you messages (`ProductEarnMessage.php:108`, `ThankYouPoints.php:38`).
- The licence already hides the storefront through `ProgramGate::storefront_enabled()` (`Engine/Earning/ProgramGate.php:31`).

## Picture
```
Preview: R-24 Apply the Pro custom CSS safely on the storefront
Checked: 13 statements against the code, 1 differs

Merchant, YayLoyalty › Settings › Design › Custom CSS (Pro):
  Help text: "Applies to the rewards launcher and the other YayLoyalty elements on the storefront."
  After Save, when something was taken out, a notice under the box:
    Removed for safety:
       @import url(https://fonts.example.com/x.css);
       background: url(https://cdn.other.com/bg.png);
  The box then shows the cleaned CSS. The notice goes away on reload.
  → product owner: the card description "CSS applied to the rewards launcher." is reworded to match
    the help text (BL-48).

Shopper, any storefront page:
  The CSS loads only on pages that show a YayLoyalty element (launcher, My Points or Referrals,
  redeem card on classic and block cart/checkout, product or thank-you message, a placed shortcode,
  block or widget), once, after YayLoyalty's own styles.

Free: no box (upsell card as today); saved CSS kept, never printed.   Pro: prints it; unlicensed prints nothing.
Data: unchanged (the Design option). Old CSS is cleaned when read, so it applies after upgrade without a save.
Done when: the brief's Done when list
Assumptions:
  - The notice lists the whole original lines that changed, worked out in the admin from what was sent vs what came back.
  - Percent-encoded inline images survive (no more %xx stripping on this field).
```

## Direction
**Clean in the shared schema, print from Pro.** Size S.
- **Cleaning (both editions):** a new `css` rule type in `DesignCoercion::coerce()`, used by `custom_css.custom_css` in `DesignSchema::schema()` in place of `textarea`. It calls a pure helper (for example `Helpers/CssSanitizer::clean( string ): string`) that:
  - checks UTF-8 and removes null bytes;
  - removes every `</style` (case-insensitive) and every `@import`;
  - drops each declaration whose `url(…)` (or `image-set`/`src` url) is neither `data:`, relative nor on `home_url()`'s host.
  It decodes CSS escapes and skips comments when looking for `url(` and `@import`, keeps the 20,000-character cap, and leaves everything else exactly as typed. Because `sanitize_output()` applies the same coercion, pre-1.1.1 CSS is cleaned on read, so it applies without a save.
- **Printing (Pro):** `Pro/Storefront/CustomCss`, registered in `YayLoyaltyPro::boot()` next to the other Pro storefront classes. On `wp_enqueue_scripts` (late priority) and again on `wp_footer` before late styles print, if `ProgramGate::storefront_enabled()`, the stored CSS isn't empty, and any YayLoyalty storefront style handle (`ScriptName::*_STYLE`) is enqueued, it registers a source-less handle, adds the CSS with `wp_add_inline_style()`, and enqueues it once. Front end only, so the admin launcher preview is untouched (out of scope).
- **Admin (Pro SPA):** new help-text copy, and after a successful save `DesignCustomCssSection` compares the submitted lines with the saved value and shows the lines that changed in a notice until reload. The REST shape stays the design object.

Why: the schema already runs on both save and read, so one rule meets the brief's "cleaned on save" and "old CSS cleaned before printed" with no migration and no new seam in Lite. Pro adds one class through its normal boot, and the licence and Lite cases come for free.

What would change my mind: if the hand-written cleaner can't reliably catch escaped `url(`/`@import` (fuzz cases in the unit tests fail), switch to a CSS parser library (D below).

## Discarded
- B. Clean only inside Pro through a new pre-save filter: needs a new Lite seam, and Lite would store and return uncleaned CSS.
- C. Write the cleaned CSS to an uploads file and enqueue it: cacheable, but adds file writes, multisite paths and a stale file once the licence lapses.
- D. Parse with a CSS library (vendor-prefixed): sturdier against escape tricks, but adds a dependency and reformats what the merchant typed, while the brief keeps it as typed.
- Print a raw `<style>` in `wp_footer`: misses the head on pages where elements enqueue early, and loses WordPress's dedupe and order.

## Risks and edge cases
- **Bypass tricks:** CSS escapes (`u\72l(`, `\40import`), comments inside tokens (`ur/**/l(`), uppercase, `image-set()`, `@font-face src`. Unit tests cover each one.
- **Same-origin check:** compare hosts against `home_url()` and `site_url()`; a scheme-relative `//other.com/x.png` is outside.
- **Late elements:** a shortcode in the content enqueues after the head; the footer pass catches it. Block themes render blocks before the head, so the head pass catches them.
- **Order:** the custom handle must print after YayLoyalty's styles so the merchant's rules win at equal specificity.
- **Editions:** Lite stores and cleans the field but never prints it (no Pro class); a Lite downgrade keeps the value (`DesignSchema` declares it in both). The Lite build validator must pass (the cleaner names no Pro).
- **Caching:** the inline CSS sits in the page, so page caches refresh it as they refresh the page.
- **PHP 7.4:** no `str_contains`, no `match`.

## Open questions
None. The card-description wording goes to the product owner as BL-48 (default: reword to match the help text).
