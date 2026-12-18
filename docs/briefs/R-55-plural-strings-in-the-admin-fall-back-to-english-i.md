---
item: R-55
title: Plural strings in the admin fall back to English in Vietnamese and other languages
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-55 Plural strings in the admin fall back to English in Vietnamese and other languages

<!-- yay:links -->
[R-55](../roadmap/v1.1.2.md#r-55-plural-strings-in-the-admin-fall-back-to-english-in-vietnamese-and-other-languages)
<!-- /yay:links -->

## In one line
With the site in Vietnamese, Russian or another language whose plurals differ from English, the YayLoyalty admin shows its counted messages in that language instead of falling back to English.

## Problem
- Merchants who run the WordPress admin in Vietnamese, Japanese, Russian, Polish and similar languages use a translated YayLoyalty.
- Messages that change with a number may still show in English even when a translation exists. Examples: "Adjusted points for 3 customers." on Customers, "2 errors" in the Import balances preview, "3 referrals are on hold…" on Approvals. English has two forms (1 and many); Vietnamese has one and Russian three, and the admin applies the English rule.
- The one text with a translator context, the joiner between two result sentences in the campaign archive dialog, is never translated.
- How we know: code review of v1.1.1, 2026-12-18. The English fallback is not yet reproduced on a site.

## What the user sees
1. The merchant sets the site (or their profile) language to Tiếng Việt and has a YayLoyalty translation installed.
2. They open YayCommerce › YayLoyalty › Customers, tick three customers and adjust their points. The success message shows in Vietnamese.
3. On Tools › Import balances, the preview summary shows its counts in Vietnamese.
4. With the language set to Русский, the same messages show the right Russian form for 1, 3 and 5.
5. In English nothing changes.

## Rules and edge cases
- Every counted message in the admin picks the form the language's own plural rule asks for.
- A text with a translator context shows its translation for that context.
- A string with no translation still shows in English, as today.
- Same in Lite and Pro; Pro screens such as Referral › Approvals are covered.
- The storefront and emails are not affected; they were already right.
- Nothing to repair from 1.1.1: translations are read fresh on each page load.

## Out of scope
- Writing or reviewing the Vietnamese or Russian translations themselves.
- Admin messages that use a single form where they should be counted; the 1.1.2 small admin fixes item covers those.

## Done when
- [ ] With the site in Vietnamese or Russian, the admin shows the translated plural strings and the one context string.
- [ ] In Russian, "Adjusted points for %d customers." shows the right form for 1, 3 and 5 customers.
- [ ] In Vietnamese, the Import balances summary shows "1 error" and "2 errors" in Vietnamese.
- [ ] In English, the same messages read exactly as in 1.1.1.

## Open questions
- A test translation is needed to check this: is there a Vietnamese and a Russian file to test with, or do testers make a small one? Leaning: testers make a small one with a few counted strings.

## For developers
- Cause: `includes/Engine/Register/RegisterFacade.php:56-73` (`use_mo_file_for_script_translations`) builds the script JSON without `plural_forms` in the header, so `@wordpress/i18n` falls back to `n != 1`; entries are keyed by `$entry->singular` without the context, so the one `_x()` string (`CampaignArchiveDialog.tsx:385`) never matches.
- Fix hint: add `plural_forms` from the MO header and key context entries as `context\u0004singular`, as WordPress's own JSON does.
- 73 `_n()` calls in the admin depend on this.
