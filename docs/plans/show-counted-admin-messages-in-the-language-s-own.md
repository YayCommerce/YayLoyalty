---
id: P-53
title: Show counted admin messages in the language's own plural form
status: in-progress
from: BS-41
roadmap: R-55
design:
picture: skipped brief R-55 covers it
mockup:
type: fix
branch: fix/p-53-show-counted-admin-messages-in-the-language-s
pr:
editions: [pro, lite]
created: 2026-12-28
---
# P-53 Show counted admin messages in the language's own plural form

<!-- yay:links -->
[BS-41](../brainstorms/2026-12-28-counted-messages-in-the-admin-follow-the-language.md) · [R-55](../roadmap/v1.1.2.md#r-55-plural-strings-in-the-admin-fall-back-to-english-in-vietnamese-and-other-languages) · [R-55 brief](../briefs/R-55-plural-strings-in-the-admin-fall-back-to-english-i.md)
<!-- /yay:links -->

## Goal
With a YayLoyalty translation on the site, the admin shows each counted message in the form that language's own rule asks for, in Free and Pro. Today Vietnamese falls back to English from 2 up, and Russian shows the wrong form from 5 up.

Done means (from the R-55 brief):
- in Vietnamese or Russian, the admin shows the translated plural strings and the one context string;
- in Russian, "Adjusted points for %d customers." shows the right form for 1, 3 and 5 customers;
- in Vietnamese, the Import balances summary shows "1 error" and "2 errors" in Vietnamese;
- in English, the same messages read exactly as in 1.1.1.

## Decisions
- The existing filter sends the missing data; no JSON files (BS-41).
- An untranslated counted message keeps reading by the English rule, as the brief asks: `wp.i18n` picks between its two English texts by the site language's rule, which would turn today's "2 errors" into "2 error" in Vietnamese. Only the browser knows which text is missing, so this part is in the SPA (found while building, developer).
- `@wordpress/hooks` becomes a direct dependency of `apps/admin`, at the version `@wordpress/i18n` already installs; the build takes it from WordPress like the others, so nothing is added to the bundle (developer).
- Read the header into a variable before looking up `Plural-Forms`: `headers` is a magic property on `WP_Translations`, which has no `__isset` (developer).
- No `Plural-Forms` header, or one without the usual `nplurals=<number>; plural=<rule>` shape: send no rule, so `wp.i18n` keeps the English one as today (BS-41). A header with no `plural=` part makes `wp.i18n` throw, and an unfilled `plural=EXPRESSION` loses even the translated singular (both tried in Node on 2026-12-28).
- Another plugin's own wording of a counted message, and a translation entry with an empty form, are respected (from `/code-review`).

**Keeps working:** single messages, texts with no translation (still English), the storefront, emails and the block editor script, none of which use this data.

**Not in this plan:** the Vietnamese or Russian translations themselves; messages that should be counted and aren't (R-64).

## Tasks
- [x] T1 Send the language's plural rule and keep each text's context in `use_mo_file_for_script_translations()`: `plural_forms` in the `''` entry from a well-formed `Plural-Forms` header, entries keyed by `Translation_Entry::key()`. Cover it with an integration test that loads small Vietnamese and Russian MO files it writes to a temporary folder with WordPress's `MO` class — `includes/Engine/Register/RegisterFacade.php`, `tests/php/integration/Engine/Register/ScriptTranslationsTest.php` (new) [size: S]
- [x] T2 Keep the English rule for untranslated counted messages, with a JS test — `apps/admin/src/lib/untranslated-plurals.ts` (new), `apps/admin/src/main.tsx`, `apps/admin/package.json`, `tests/js/lib/untranslated-plurals.test.ts` (new), `tests/js/vitest.config.mjs` [size: S]
- [x] T3 Say in the docs that the plural rule and context come from the MO file too, and add the test to the Coverage table — `docs/knowledge/admin-spa.md`, `docs/knowledge/testing.md` [size: S]

## Verify
- [x] With a Russian or Vietnamese file loaded, the filter's JSON holds that file's plural rule and every plural form (integration) — proof: `ScriptTranslationsTest` → 9 passed; 3 fail without the change
- [x] A text with a context is keyed by context and text, and the same text without one keeps its own translation (integration) — proof: `ScriptTranslationsTest` → passed; fails without the change
- [x] With no translation, or a file whose `Plural-Forms` header is missing or malformed, the JSON holds no plural rule; another script handle or text domain is left alone (integration) — proof: `ScriptTranslationsTest` → passed
- [x] An untranslated counted message reads "1 error" and "2 errors" whatever the language's rule; a translated one follows that rule (js) — proof: `untranslated-plurals.test.ts` → 5 passed
- [x] Live, Pro, admin user in Vietnamese with a test translation file: YayLoyalty › Tools › Import balances shows 1, 2 and 5 errors in Vietnamese — proof: browser script → "1 lỗi", "2 lỗi", "5 lỗi"; "2 errors" on the old build
- [x] Live, Pro, admin user in Russian: the same summary shows the right form for 1, 2 and 5 errors, and bulk Adjust points on the Customers page shows it for 1, 3 and 5 customers — proof: browser script → "1 ошибка", "2 ошибки", "5 ошибок"; the three customer forms for 1, 3 and 5
- [x] Live, Pro, in Vietnamese and Russian: Campaigns › archive several, with some paused and some archived, joins the result sentences with the translated separator — proof: browser script → both result sentences joined by the test separator " + "
- [x] Live, Free without `includes/Pro`: the Import balances summary passes the same checks in both languages (Free has no bulk Adjust points) — proof: browser script on a copy without `includes/Pro` → 15 of 15
- [x] Live, Pro and Free, in English: the messages above read the same as on the build before the change — proof: browser script → the 10 Pro texts equal the old build's; Free's import texts read as expected in English
- [x] `yayh e2e run --grep "@flow-tools-import|@smoke"` → passed — proof: 11 passed, with `@flow-customer-adjust-points` added

## Risks
- A header of the right shape whose rule itself is invalid could still break counted messages. WordPress.org, Poedit and Loco write valid rules, so no extra guard is planned.
- Roll back by reverting the one commit; nothing is stored.
