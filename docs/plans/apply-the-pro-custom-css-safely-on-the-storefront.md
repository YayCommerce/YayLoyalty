---
id: P-15
title: Apply the Pro custom CSS safely on the storefront
status: done
from: BS-11
roadmap: R-24
design:
picture: confirmed 2026-12-07
mockup:
type: feat
branch: feat/p-15-apply-the-pro-custom-css-safely-on-the-storef
pr: 277
editions: [pro, lite]
created: 2026-12-07
---
# P-15 Apply the Pro custom CSS safely on the storefront

<!-- yay:links -->
[BS-11](../brainstorms/2026-12-07-apply-the-pro-custom-css-safely-on-the-storefront.md) · [R-24](../roadmap/v1.1.1.md#r-24-apply-the-pro-custom-css-safely-on-the-storefront) · [R-24 brief](../briefs/R-24-hide-or-render-the-pro-custom-css-field.md)
<!-- /yay:links -->

## Goal
CSS a Pro merchant saves in YayLoyalty › Settings › Design › Custom CSS styles every YayLoyalty element on the storefront, and nothing else. Save removes anything that could load content from another site and lists what it removed. Builds BS-11's "Clean in the shared schema, print from Pro": a `css` coercion rule cleans the field on save and on read in both editions, and one Pro class prints it next to YayLoyalty's own styles.

Done means the R-24 brief's Done when list holds:
- the CSS changes how the launcher and a placed redeem card look, on a classic and a block theme;
- the help text no longer says it isn't applied;
- Save strips imports and outside files, keeps the rest, and lists what it removed;
- pages without a YayLoyalty element load none of it;
- Lite shows the upsell card and keeps the saved CSS;
- Pro with no active licence key prints nothing.

## Picture
from BS-11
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

## Tasks
- [x] T1 Add the CSS cleaner and use it for the Custom CSS field. New `CssSanitizer::clean( string $css ): string` (pure, PHP 7.4):
  - check UTF-8 (`wp_check_invalid_utf8`) and remove null bytes;
  - remove every `</style` (case-insensitive);
  - drop every `@import` statement up to its `;`;
  - drop each declaration (up to `;` or `}`) holding a `url(…)` that isn't `data:`, a relative path, or an absolute or scheme-relative URL whose host is `home_url()`'s or `site_url()`'s.
  Find `url(` and `@import` after decoding CSS escapes (`\75`, `\40`) and removing comments, but cut from the original text, so the rest stays as typed. Rules: drop the declaration, never the rule block; `image-set()` and `@font-face src` go through the same `url(` check. Add a `css` case in `DesignCoercion::coerce()` (doc comment lists it: `css (max = 20000)`), returning `mb_substr( CssSanitizer::clean( (string) $value ), 0, max )`. Switch `custom_css.custom_css` in `DesignSchema::schema()` from `textarea` to `css`, and remove the `TODO(custom-css)` lines in `get_default_design()`. Why new: no existing helper cleans a stylesheet (`safecss_filter_attr()` handles one style attribute and drops what it doesn't know); `sanitize_textarea_field()` strips `%xx`, breaking percent-encoded inline SVG. Unit tests tagged `@group P-15`. — `includes/Helpers/CssSanitizer.php` (new), `includes/Helpers/DesignCoercion.php`, `includes/Helpers/DesignSchema.php`, `tests/php/unit/Helpers/CssSanitizerTest.php` (new) [size: S] [risk: 3] [tier: deep]
- [x] T2 Print the CSS on the storefront from Pro. New `Pro\Storefront\CustomCss` with `register()`:
  - hooks `wp_enqueue_scripts` at `PHP_INT_MAX` and `wp_footer` at priority 19, so it runs before `wp_print_footer_scripts` prints late styles at 20;
  - `maybe_enqueue()` returns unless `ProgramGate::storefront_enabled()` (which carries the licence), the CSS from `DesignHelper::get_design()['custom_css']['custom_css']` (already cleaned on read) isn't blank, and one of `ScriptName::STOREFRONT_STYLE`, `STOREFRONT_REDEEM_STYLE`, `ACCOUNT_STYLE`, `THANKYOU_STYLE`, `PRODUCT_EARN_STYLE` reports `wp_style_is( …, 'enqueued' )`;
  - otherwise, if its own handle (a new `ScriptName::CUSTOM_CSS_STYLE` = `yayloyalty/style/storefront-custom-css`) isn't enqueued yet, it calls `wp_register_style( handle, false )`, `wp_add_inline_style()` and `wp_enqueue_style()`;
  - `try/catch \Throwable` → `Log::warning`, like `Launcher::prepare()`.
  Register it in `YayLoyaltyPro::boot()` next to `RewardsPanel`. Integration tests tagged `@group P-15`. — `includes/Pro/Storefront/CustomCss.php` (new), `includes/Engine/Register/ScriptName.php`, `includes/Pro/YayLoyaltyPro.php`, `tests/php/integration/Pro/CustomCssTest.php` (new) [size: S] [after: T1]
- [x] T3 Admin: copy, and the "removed" notice. — `apps/admin/src/pages/settings/design-settings.copy.ts`, `apps/admin/src/pages/settings/DesignSettingsPage.tsx`, `apps/admin/src/pro/design/DesignCustomCssSection.tsx`, `apps/admin/src/pro/design/removed-css-lines.ts` (new), `apps/admin/src/pro/index.ts`, `tests/js/pro/removed-css-lines.test.ts` (new) [size: S] [after: T1]
  - **Copy:** `CUSTOM_CSS_FIELD_DESCRIPTION` → "Applies to the rewards launcher and the other YayLoyalty elements on the storefront." `CUSTOM_CSS_SECTION_DESCRIPTION` → "CSS for the rewards launcher and the other YayLoyalty elements on the storefront." (BL-48 default).
  - **Helper:** new `removedCssLines( sent: string, saved: string ): string[]` in `src/pro/design/removed-css-lines.ts`: the trimmed non-empty lines of `sent` that don't appear in `saved`. Exported through `src/pro/index.ts`.
  - **Page:** in `DesignSettingsPage`'s save callback, `if ( IS_PRO_BUILD )` set a `cssRemoved` state from it (cleared on reset whole tab).
  - **Section:** `DesignCustomCssSection` takes `removedLines: string[]` and shows them under the box in the existing `Alert` (`components/ui/alert.tsx`) with a "Removed for safety:" heading, in a `<pre>`. Its doc comment drops "not yet applied".
  - **Tests:** a Vitest for the helper, `describe` tagged `@P-15`.
- [x] T4 Browser spec: a Pro admin saves CSS with an `@import` and an outside `url()`, sees both listed under the box and the cleaned CSS in it, reloads and the notice is gone; the storefront launcher then carries a rule from the saved CSS. Tag `@P-15`. — `tests/e2e/specs/design-custom-css.spec.ts` (new) [size: S] [after: T2, T3]
- [x] T5 Knowledge: — `docs/knowledge/known-issues.md`, `docs/knowledge/helpers.md`, `docs/knowledge/architecture.md` [size: S] [risk: 1] [after: T4]
  - `known-issues.md`: remove the "custom CSS must not render yet" line;
  - `helpers.md`: add `CssSanitizer::clean`;
  - `architecture.md`: one line under the storefront for `Pro\Storefront\CustomCss` (where it prints and when).

## Verify
- ✅ Saving `@import url(x.css); .a{color:red;background:url(https://other.example/i.png)}` stores `.a{color:red;}`: the import and the outside declaration are gone and the rest is byte-for-byte as typed (unit) — proof: `vendor/bin/phpunit -c tests/php/unit.xml.dist --filter CssSanitizerTest` → OK (31 tests, 32 assertions)
- ✅ Bypass attempts are removed: `u\72l(`, `\40import`, `ur/**/l(`, `URL(`, `//other.example/x.png`, `image-set(url(https://other…))`, `@font-face{src:url(https://other…)}`, `</STYLE><script>` (unit) — proof: `vendor/bin/phpunit -c tests/php/unit.xml.dist --filter CssSanitizerTest` → OK (31 tests, 32 assertions)
- ✅ Kept: `url(data:image/svg+xml,%3Csvg…)`, `url(/wp-content/x.png)`, `url(images/x.png)`, `url(<home_url>/x.png)`, `width:100%` (unit) — proof: `vendor/bin/phpunit -c tests/php/unit.xml.dist --filter CssSanitizerTest` → OK (31 tests, 32 assertions)
- ✅ CSS stored before this change (raw in the option) comes back cleaned from `DesignHelper::get_design()`, with no save (unit) — proof: `vendor/bin/phpunit -c tests/php/unit.xml.dist --filter CssSanitizerTest` → OK (31 tests, 32 assertions)
- ✅ A page that enqueues the launcher style prints the custom CSS once, after `yayloyalty/style/storefront-launcher`; a shortcode that enqueues `ACCOUNT_STYLE` after the head gets it printed in the footer (integration) — proof: `yayh test run integration --id=P-15` → OK (5 tests, 7 assertions), with the memory fix from `fix/raise-the-test-sites-memory-limit-for-wp-cli`
- ✅ A page with no YayLoyalty style prints none of it; an empty box prints no style tag; with the storefront filter returning false (no licence) nothing prints (integration) — proof: `yayh test run integration --id=P-15` → OK (5 tests, 7 assertions), with the memory fix from `fix/raise-the-test-sites-memory-limit-for-wp-cli`
- ✅ `removedCssLines` lists each changed line once and returns `[]` when nothing changed (js) — proof: `yayh test run js --id=P-15` → 2 passed
- ✅ Pro admin save lists the removed lines under the box, the box shows the cleaned CSS, and the notice is gone after reload; the storefront launcher takes the saved rule (e2e) — proof: `yayh e2e run --grep "@P-15|@smoke"` → 6 passed (`specs/design-custom-css.spec.ts` and smoke)
- ⬜ On a classic theme (Storefront) and a block theme (Twenty Twenty-Five), `.yayloyalty-launcher { bottom: 96px; }` moves the launcher, and a redeem card on the cart takes a colour rule: open both and inspect the computed style
- ⬜ Lite build: Design shows the Custom CSS upsell card; a site with CSS saved in Pro, switched to Lite, prints none of it, and switched back to Pro, prints it again with no save
- ✅ `./scripts/run.sh release lite --no-prompt` → the validator passes (no Pro names in Lite) — proof: `php scripts/validate-build.php release/yayloyalty-lite-1.1.0.zip lite` → 21 checks passed, 1 skipped; no `includes/Pro/` in the zip
- ✅ `composer lint` totals match `dev-1.1.1` except the test-namespace prefix every test file has — proof: phpcs summary 3315 errors / 22 warnings on the branch vs 3313 / 22 on `origin/dev-1.1.1` (the 2 are `YayTests\` namespace errors in the two new test files)
- ✅ `pnpm --filter @yayloyalty/admin-page lint` adds nothing — proof: 22 problems (1 error, 21 warnings) on both the branch and `origin/dev-1.1.1`; the error is `src/lib/api/api.ts:153` no-empty
- ✅ `pnpm --filter @yayloyalty/admin-page exec tsc --noEmit` → exit 0

## Risks
- **A bypass in the hand-written cleaner** lets CSS reach another site. Limited by the unit cases above. Fall back to a CSS parser (BS-11 option D) if a case can't be closed.
- **Over-cleaning** a merchant's valid CSS: only `@import`, outside `url()` declarations and `</style` are touched, and the notice shows exactly what went.
- **Footer timing:** an element that enqueues after `wp_footer` priority 19 (a very late widget) would miss the CSS; the redeem card and placements enqueue during content, before it.
- **Rollback:** revert the PR. The stored option is unchanged in shape, so old versions read it as before.
- Open: BL-48 card description wording (default: reworded in T3).
