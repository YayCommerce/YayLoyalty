---
id: P-54
title: Untouched point names follow the site language everywhere
status: in-progress
from: BS-42
roadmap: R-62
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-54-untouched-point-names-follow-the-site-languag
pr:
editions: [pro, lite]
created: 2026-12-28
---
# P-54 Untouched point names follow the site language everywhere

<!-- yay:links -->
[BS-42](../brainstorms/2026-12-28-untouched-point-names-follow-the-site-language-eve.md) · [R-62](../roadmap/v1.1.2.md#r-62-the-setup-wizard-saves-point-labels-in-the-admins-language-not-the-sites) · [R-62 brief](../briefs/R-62-the-setup-wizard-saves-point-labels-in-the-admin-s.md)
<!-- /yay:links -->

## Goal
A merchant whose admin language differs from the site's can finish the setup wizard without touching the point names, and shoppers see the names in the site's language.

Done means:
- The wizard suggests the names in the site language and stores only a name the merchant changed. "Stars" typed there shows as "Stars" on the storefront, whatever the site language.
- With site Vietnamese, admin English and the names left alone, My Points and the loyalty emails, including those sent from wp-admin, use the Vietnamese names.
- Settings › General › Points naming shows the names the storefront uses, before and after a page reload.

## Decisions
- **All three places are fixed, not only the wizard** (the user, BS-42). With only the wizard fixed, Points naming and the emails sent from wp-admin were still wrong in a browser.
- **The wizard suggests names in the site language, not the admin's** (the user, BS-42). The merchant sees what shoppers will see, and can type "points" on a Vietnamese site and have it saved.
- **Points naming's default names change, its fields and saving don't** (the user, BS-42). The brief leaves the card out of scope, but its fourth check needs this.
- **A name counts as changed when it differs, trimmed, from its suggestion as the wizard finishes** (developer). Typed and put back is not a change. The trial compared the names this way and passed.
- **An emptied name shows its suggestion on step 5 and in the example on step 1** (developer, found in the trial). It is not saved, so the suggestion is what the store uses; today the row is blank.
- The page's settings are read in the site language and the page switches straight back, so nothing else on it changes language (developer).

- **Both translation files are loaded again whenever the language switches** (developer, code review). WordPress reloads at most one of the plugin's `languages/` file and the language pack, so the wizard could suggest another name than the storefront's; on WordPress 6.6 a file only in `languages/` was not reloaded at all.
- **A name sent by an attempt that ended in an error is sent again** (developer, code review). It may have been stored before the answer was lost, so leaving it out would keep a name the merchant took back.

**Keeps working:** `POST /setup` with both names, as sent by a page opened before the update; an emptied name keeping the stored one; "Exit setup" saving nothing; emails and pages on a site where both languages are the same; the names in admin sentences, such as the order screen's "Don't restore points", which stay in the admin's language when not renamed.

**Not in this plan:** cleaning up names an earlier wizard run stored (few users, the user's earlier decision), and translating a name the merchant typed (brief).

## Picture
From BS-42, confirmed 2026-12-28. Admin English, site Vietnamese:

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

## Tasks
- [x] T1 Key the settings cache by `determine_locale()` instead of `get_locale()`, and correct its docblock. Stub `determine_locale` in `given_settings()`, and test that the default names change with the language inside one request — `includes/Helpers/SettingsHelper.php`, `tests/php/unit/TestCase.php`, `tests/php/unit/Helpers/SettingsHelperTest.php` [size: S]
- [x] T2 Read the page's `settings` in the site language (`switch_to_locale( get_locale() )`, then `restore_previous_locale()` only when it switched), leaving the rest of the page's data in the admin's — `LocalizeHelper::get_admin_data()` in `includes/Helpers/LocalizeHelper.php` [size: S]
- [x] T3 Make `setupDefaults()` take the two names from `window.yayLoyaltyAdmin.settings`, and `toSetupPayload()` send each name only when changed. Type the request with the two names optional; the answer's schema stays. Step 5 and the example on step 1 show the suggestion for an emptied name. With its js test — `apps/admin/src/components/setup-wizard/setup-wizard.form.ts`, `apps/admin/src/components/setup-wizard/NamePointsStep.tsx`, `apps/admin/src/components/setup-wizard/ReviewProgramStep.tsx`, `apps/admin/src/lib/schema/setup.schema.ts`, `apps/admin/src/lib/api/setup.api.ts`, `apps/admin/src/lib/queries/setup.queries.ts`, `tests/js/components/setup-wizard/setup-wizard.form.test.ts` (new) [size: S]
- [x] T4 Add a browser spec of the wizard, tagged `@flow-setup-wizard @P-54`, with site Vietnamese and admin English. It writes a small translation file with WordPress's own `MO` class, and afterwards puts back the languages, the settings and the wizard flag, and deletes the file (the wizard's suggested values are the seeded ones, so the built-in campaigns stay as they were) — `tests/e2e/specs/setup-wizard.spec.ts` (new) [size: S]
- [x] T6 After the code review: load the translations again on `change_locale`, and send again a name an errored attempt sent — `yayloyalty.php`, `apps/admin/src/components/setup-wizard/setup-wizard.form.ts`, `apps/admin/src/components/setup-wizard/SetupWizardModal.tsx`, `tests/js/components/setup-wizard/setup-wizard.form.test.ts` [size: S]
- [x] T5 Document that the page's settings are in the site language, that translated defaults must not be sent back untouched, and the `determine_locale` stub; move the wizard's rows in the coverage tables from candidate to their tests — `docs/knowledge/admin-spa.md`, `docs/knowledge/testing.md`, `docs/knowledge/e2e.md` [size: S]

## Verify
- ✅ With nothing stored, the names read in English and then, after the language switches in the same request, in Vietnamese, while `get_locale()` stays the same (unit) — proof: `yayh test run unit --id=P-54` → 1 passed; failed without the fix
- ✅ Untouched names are left out of the wizard's request; one changed name is sent alone; both changed are sent; one put back, or differing only by spaces around it, is left out; every other answer is sent as before (js) — proof: `yayh test run js --id=P-54` → 8 passed
- ✅ Step 5 and the example on step 1 show the suggestion for an emptied name (js) — proof: `yayh test run js --id=P-54` → 8 passed; both seen in the browser with the names emptied
- ✅ Site Vietnamese, admin English: the wizard suggests the Vietnamese names; finishing without touching them stores neither, Points naming shows them after a reload with its headings still English, and My Points uses them (e2e) — proof: `yayh e2e run --grep "@P-54" --repeat-each=3` → passed 3 times; without T2 it failed on the suggestion
- ✅ Same site, "Star" and "Stars" typed: both are stored and My Points says "Stars" (e2e) — proof: `yayh e2e run --grep "@P-54" --repeat-each=3` → passed 3 times
- ✅ `yayh e2e run --grep "@flow-setup-wizard|@flow-settings-general|@smoke"` → exit 0
- ✅ `yayh test run unit` → exit 0
- ✅ `yayh test run js` → exit 0
- ✅ `composer test` → exit 0
- ✅ `./scripts/run.sh build lite` → exit 0
- ✅ `./scripts/run.sh build pro` → exit 0
- ✅ On the same site with emails captured: adjust a customer's points with the notice on and run the queued email from Tools › Scheduled Actions, then complete an order on its edit screen. Both emails use the Vietnamese name in the subject and the text. — proof: Playwright and captured mail → "Số dư điểm thưởng đã cập nhật" and "Bạn nhận được 30 điểm thưởng", no English name in either text
- ✅ With the Lite build on the test site: finish the wizard without touching the names. Neither is stored, and Points naming and My Points show the Vietnamese names. — proof: Playwright on the Lite build → nothing stored, `điểm` / `điểm thưởng` on Points naming after a reload, My Points screenshot
- ✅ `POST /setup` with both names, as an already open page sends it, still answers 200 and stores them. — proof: request sent from the open admin page → 200, both stored
- ✅ With admin Vietnamese and site English, both Vietnamese, and admin English on a Vietnamese site, the admin's own texts stay in the admin's language and the names in the site's, with the translation in `wp-content/languages/plugins/` and in the plugin's `languages/`. — proof: Playwright after merging P-53 → 6 of 6 right
- ✅ "Exit setup" after typing a name stores nothing, and the wizard doesn't open again. — proof: Playwright → settings not stored, no dialog after a reload
- ✅ "Stars" saved but the answer lost, then the suggestion put back or the field emptied, and the wizard finished: the storefront shows the suggested name. (js) — proof: Playwright with the answer replaced by a 500 → right in both cases; it stayed "Stars" before the fix
- ✅ With different translations in the plugin's `languages/` and in the language pack, the wizard suggests the name the storefront shows. — proof: Playwright → both "điểm thưởng"; they differed before the fix
- ✅ On WordPress 6.6, a translation only in the plugin's `languages/` is used after the switch. — proof: WP-CLI on 6.6, the plugin's loader alone (WooCommerce 11.2.1 doesn't run there) → "points" without the hook, "điểm thưởng" with it

## Risks
- The cache change reaches every reader of the settings. Only the two names are translated, so nothing else can change value.
- The YayLoyalty admin page switches language once while it loads, when the two languages differ. Another plugin that reacts badly to a switch could show text in the wrong language there. WooCommerce already does the same switch for each customer email.
- A merchant with an English admin on a Vietnamese site now sees Vietnamese names in the wizard and in Points naming.
- P-53 (counted admin messages) is being built at the same time and may touch the same docs tables; whichever merges second settles small conflicts.
- Nothing new is stored, so rolling back is reverting T1 to T3.
