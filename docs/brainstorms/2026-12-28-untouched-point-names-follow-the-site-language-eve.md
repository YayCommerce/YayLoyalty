---
id: BS-42
title: Untouched point names follow the site language everywhere
status: decided
from: R-62
decision: Fix the names at all three places
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-42 Untouched point names follow the site language everywhere

<!-- yay:links -->
[R-62](../roadmap/v1.1.2.md#r-62-the-setup-wizard-saves-point-labels-in-the-admins-language-not-the-sites) · [R-62 brief](../briefs/R-62-the-setup-wizard-saves-point-labels-in-the-admin-s.md)
<!-- /yay:links -->

## Problem
A merchant whose own admin language differs from the site's finishes the setup wizard without touching the point names, and shoppers get the names in the merchant's language. Reproduced on 2026-12-28 in a browser (WordPress 7.1.3, WooCommerce 11.2.1, site Vietnamese, admin English): the wizard stored `point` / `points` with nothing typed, and My Points read "Your points".

R-62 names one cause; its Done when needs three fixed. With the two names removed from the option by hand, as a fixed wizard would leave it:

| Place | Result | Cause |
|---|---|---|
| Wizard | stores the admin-language names | `toSetupPayload()` always sends both (`setup-wizard.form.ts:72`), `SetupService::complete()` stores them |
| Settings › General after a page load | still `point` / `points`, while the storefront says `điểm thưởng` | the page's data is built in the admin's language (`LocalizeHelper.php:20`); the REST answer after a save is in the site's |
| Loyalty emails sent from wp-admin (manual adjustment run from Scheduled Actions, order completed on its edit screen) | Vietnamese subject with an English name: "Số dư points đã cập nhật" | `SettingsHelper::get_settings()` keys its cache by `get_locale()`, the site language, while translations follow `determine_locale()`, the admin's. The email's switch to the site language leaves the key the same, so the English defaults are reused (`SettingsHelper.php:120`) |

## Picture
Admin English, site Vietnamese:

```
Merchant, setup wizard step 1:
  What are they called?
  One of them [điểm]   More than one [điểm thưởng]   <- names in the site language
  Preview: You have 850 điểm thưởng
  Step 5: Points are called: điểm · điểm thưởng

  Left as suggested -> not saved; the storefront and emails follow the site language
  "Stars" typed     -> saved; "Stars" shows everywhere

Settings > General > Points naming: the names the storefront uses
```

- **Free and Pro:** the same.
- **Data:** nothing added; the two names are no longer stored when the merchant doesn't change them.
- **Done when:** the brief's four checks.

Confirmed by the user, beyond the brief's words:
- The wizard suggests the names in the site language, not the admin's. The merchant sees what shoppers will see, and one who wants "points" on a Vietnamese site can type it and have it saved.
- The brief leaves Points naming out of scope. Only the default names it shows change; its fields and saving stay as they are, which the brief's fourth check needs.

## Direction
**Fix the names at all three places (S).**

1. **Wizard:** suggest the names from the settings the page already carries (`window.yayLoyaltyAdmin.settings`), and send a name only when it was edited, one by one. General settings already saves this way (`buildGeneralSettingsUpdate()`). `SetupService::complete()` already keeps the stored value for a missing or empty name; `setupSchema` covers both the request and the answer, so the request needs the two names optional.
2. **Page data:** `LocalizeHelper::get_admin_data()` reads the settings in the site language, then switches back.
3. **Settings cache:** key it by `determine_locale()`, the language the defaults are translated in.

Tried all three in the browser, then undone. With 2 and 3: Points naming showed `điểm` / `điểm thưởng` after a page load, the Settings headings and the WordPress menu stayed English, and both emails read "điểm thưởng". With 1 as well, seven wizard runs stored and showed the right names on Points naming (before and after a reload) and My Points: untouched, one name changed, both changed, typed and put back, emptied, `point` / `points` typed on purpose, and the reverse (site English, admin Vietnamese). Comparing each name with its suggestion when the wizard finishes was enough.

What would change it: a site where switching the language on the YayLoyalty page is slow or leaves another plugin's text in the wrong language. Then send only the two names in the site language.

## Discarded
- **Only the wizard:** Points naming and the emails sent from wp-admin stay wrong, as the table shows.
- **The server drops a name equal to the translated default:** it can't tell a merchant who typed "points" on purpose from one who left it, and it fixes neither of the other two places.

## Risks and edge cases
- Stores that already ran the wizard keep their stored names; no clean-up (few users, the user's earlier decision).
- Changing one name saves only that one, so "Star" alone gives "Star" and the site language's plural.
- A name typed and then put back to the suggestion counts as not edited. A name emptied is not saved, but step 5 shows it blank (" · "), as today.
- The cache fix also changes emails for stores that never ran the wizard. Unit tests that stub `get_locale` for the settings need `determine_locale` too (`tests/php/unit/TestCase.php:39`, `given_settings()`).
- With no translation for the site language, the English names show.
- Both places a translation can sit work with the language switch: `wp-content/languages/plugins/` and the plugin's own `languages/` (wizard, Points naming, My Points and both emails checked).

## Open questions
None.
