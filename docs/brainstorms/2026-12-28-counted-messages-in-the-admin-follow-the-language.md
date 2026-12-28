---
id: BS-41
title: Counted messages in the admin follow the language's plural rule
status: decided
from: R-55
decision: Complete the data the existing filter sends
picture: skipped brief R-55 covers it
mockup:
created: 2026-12-28
---
# BS-41 Counted messages in the admin follow the language's plural rule

<!-- yay:links -->
[R-55](../roadmap/v1.1.2.md#r-55-plural-strings-in-the-admin-fall-back-to-english-in-vietnamese-and-other-languages) · [R-55 brief](../briefs/R-55-plural-strings-in-the-admin-fall-back-to-english-i.md)
<!-- /yay:links -->

## Problem
A merchant whose admin language isn't English reads counted messages in English or in the wrong form, although the translation exists.

Cause: `RegisterFacade::use_mo_file_for_script_translations()` (`includes/Engine/Register/RegisterFacade.php:56-73`) hands the admin's translations to `wp.i18n` without the language's plural rule, so `wp.i18n` uses the English one (1 is singular, the rest plural). It also keys each text by `$entry->singular` alone, so the translator context is lost.

Seen live on 2026-12-28 (Pro, wp-env, small test translations, Tools › Import balances and `wp.i18n` in the page):

| Language | Now | With the direction below |
|---|---|---|
| Vietnamese, 1 / 2 / 5 errors | "1 lỗi" / "2 errors" / "5 errors" | "1 lỗi" / "2 lỗi" / "5 lỗi" |
| Russian, 1 / 2 / 5 errors | "1 ошибка" / "2 ошибки" / "5 ошибки" | "1 ошибка" / "2 ошибки" / "5 ошибок" |
| Russian, 21 customers | the form for 2 to 4 | the form for 1 |
| The one context text | not translated | translated |

So the item's title is half right: Vietnamese falls back to English, while Russian shows the wrong Russian form.

## Direction
**Complete the data the existing filter sends.** Size S, one method in `RegisterFacade.php`:
- add `plural_forms` to the `''` entry, from the `Plural-Forms` header of `get_translations_for_domain( 'yayloyalty' )`; leave it out when the file has no such header, so `wp.i18n` keeps its English rule as today;
- key each entry with WordPress's own `Translation_Entry::key()`, which puts the context in front the way `wp.i18n` looks it up.

Why this one: it fixes the cause for all counted messages at once, in Free and Pro, with no change to the SPA. A throwaway version ran live and gave the right-hand column above.

What would change my mind: WordPress serving script translations from MO files itself.

## Discarded
- Ship a JSON translation file per script (`wp i18n make-json`): Pro ships no translations, and merchants who translate with an MO file would lose what works today.
- Set the plural rule from the SPA by language: a second copy of rules the translation file already holds.
- Reword messages to avoid counting: some 80 messages, worse English, and the context text stays broken.

## Risks and edge cases
- No translation, or English: the header is missing, so nothing may change. English must read exactly as in 1.1.1.
- A text not translated yet stays in English next to translated ones, as today.
- A text used both with and without a context no longer overwrites the other; today the later one wins.
- Editions: the filter is shared, so check Free and Pro.
- The plugin ships no translations (`languages/` is empty), so tests need their own small Vietnamese and Russian files.
- Data changes: none.

## Open questions
None.
