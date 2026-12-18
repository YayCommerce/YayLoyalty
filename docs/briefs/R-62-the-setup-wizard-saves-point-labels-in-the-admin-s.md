---
item: R-62
title: The setup wizard saves point labels in the admin's language, not the site's
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-62 The setup wizard saves point labels in the admin's language, not the site's

<!-- yay:links -->
[R-62](../roadmap/v1.1.2.md#r-62-the-setup-wizard-saves-point-labels-in-the-admins-language-not-the-sites)
<!-- /yay:links -->

## In one line
After the setup wizard, the points name on the storefront and in emails follows the site's language, unless the merchant typed their own name in the wizard.

## Problem
- Any merchant, Lite or Pro, whose own profile language differs from the site language, for example a Vietnamese store run from an English admin.
- The wizard's "What should we call your points?" step always saves the suggested "point" and "points" in the admin's language, even when the merchant leaves them as they are.
- Shoppers then read "points" in English on a Vietnamese store, for good. Settings › General › Points naming already avoids this by saving only a name the merchant changed; the wizard doesn't.
- How we know: code review of v1.1.1, 2026-12-18. Traced in code.

## What the user sees
1. A new merchant opens YayCommerce › YayLoyalty and the "YayLoyalty setup" wizard starts.
2. On "What should we call your points?" the One of them and More than one fields show the suggested names in the admin's language, as today.
3. They leave them as they are, finish the steps and click "Turn on my program".
4. On the storefront and in loyalty emails, shoppers see the points name in the site's language, from that language's translation of YayLoyalty.
5. A merchant who types their own name, for example "Stars", sees "Stars" everywhere, as today.

## Rules and edge cases
- Only a name the merchant changed in the wizard is saved. A name left as suggested is not saved and follows the site language.
- Changing one of the two names saves only that one.
- Settings › General › Points naming then shows the site-language default for any name not saved.
- When admin and site language are the same, nothing visible changes.
- With no translation installed for the site language, the English "point" / "points" show, as on any untranslated text.
- The same in Lite and Pro.
- "Exit setup" still saves nothing.

## Out of scope
- Translating a name the merchant typed (for multilingual stores).
- Changing Settings › General › Points naming.

## Done when
- [ ] After the setup wizard, the storefront labels follow the site language unless the merchant typed their own.
- [ ] With site Vietnamese and admin English, leaving the suggested names gives the Vietnamese translation of the names in My Account › My Points and the loyalty emails.
- [ ] Typing "Stars" in the wizard shows "Stars" on the storefront, whatever the site language.
- [ ] After the wizard, Settings › General › Points naming shows the same names the storefront uses.

## Open questions
- Stores that already ran the wizard keep the admin-language names, and clearing the field in Settings doesn't bring back the default. Should 1.1.2 remove saved names that match the plugin's suggested "point" / "points" in any language installed on the site? Leaning: yes, once on update; a merchant who typed their own word keeps it.

## For developers
- Cause: `apps/admin/src/components/setup-wizard/setup-wizard.form.ts:54-55, 72-73` always send `__('point')` / `__('points')`; `includes/Services/SetupService.php:120` stores them.
- Fix hint: send a label only when dirty, like `buildGeneralSettingsUpdate()` in `general-settings.form.ts`; `SetupService::complete()` must then leave a missing label unsaved.
