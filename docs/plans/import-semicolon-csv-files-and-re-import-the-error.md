---
id: P-51
title: Import semicolon CSV files and re-import the errors file
status: done
from: BS-39
roadmap: R-53
design:
picture: confirmed 2026-12-28
mockup:
type: fix
branch: fix/p-51-import-semicolon-csv-files-and-re-import-the
pr: 364
editions: [pro, lite]
created: 2026-12-28
---
# P-51 Import semicolon CSV files and re-import the errors file

<!-- yay:links -->
[BS-39](../brainstorms/2026-12-28-the-import-reads-semicolons-and-the-errors-file-im.md) · [R-53](../roadmap/v1.1.2.md#r-53-csv-import-accepts-only-commas-and-the-errors-file-cant-be-imported-again) · [R-53 brief](../briefs/R-53-csv-import-accepts-only-commas-and-the-errors-file.md)
<!-- /yay:links -->

## Goal
A merchant whose spreadsheet saves CSV files with semicolons can import balances, and the errors file, once fixed, imports again with its notes ([R-53 brief](../briefs/R-53-csv-import-accepts-only-commas-and-the-errors-file.md)). Same in Free and Pro. Done means:
- A semicolon CSV imports, and gives the same preview as the same data with commas.
- A quoted note holding a semicolon or a comma imports as one note.
- Download errors CSV gives the columns `row`, `email`, `points`, `note`, `reason` in any admin language, and the fixed file imports.
- A comma file that imported in 1.1.1 still imports the same way.

## Decisions
- **Commas are tried first, semicolons only when the first row then lacks email or points** (BS-39): a file that imports today can't be read differently.
- **The errors file uses the separator of the uploaded file** (the user, 2026-12-28; the brief doesn't say).
- **`row` and `reason` are English too; the reason text stays translated** (BS-39): a translated name could match `email`, `points` or `note` by chance.
- **The formula guard stays** (the user, 2026-12-28): a note starting with `=`, `+`, `-` or `@` comes back with a leading `'`, as does one of these after a separator inside the note. Reading a file drops that quote from points and email only, so a fixed `-1,000` imports.
- **The test files are made here, in the format Excel writes: UTF-8 with a BOM, CRLF line ends, quotes only where needed** (the user has no real file, 2026-12-28). The report says a file saved by Excel itself was not tried.
- **Every "In the browser" check is run live, on Pro and on a Free copy without `includes/Pro`, with the downloaded file read and the database checked** (the user, 2026-12-28). One that can't be run is reported as not verified.
- **A file with damaged letters in the email or note column is refused, not guessed at** (the user, 2026-12-28, BL-96): a CSV doesn't say its encoding, and a wrong guess would save wrong letters unseen. This is the one exception to "a comma file that imported in 1.1.1 still imports": such a file did import, with the damaged note.

**Keeps working:** the import id, so a file imported before the update still shows "Already imported"; the other four CSV exports, byte for byte; the sample CSV, with commas.

**Not in this plan:** tabs, .xlsx, thousands separators and translated column names (brief).

## Picture
From BS-39.

Rests on: brief R-53 (ready). As the brief says: the separator is read from the first row, the errors file uses English column names and carries the note, Lite and Pro alike.

Merchant: Tools → Import balances, with no new control
```
Choose an Excel file (;)       → the same preview as the comma file
Click "Download errors CSV"    → row;email;points;note;reason
                                 3;ann@example.com;1.000;Moved from old shop;<reason, in the admin's language>
Change 1.000 to 1000, save, choose the file again → the row is Ready, with its note
```

- A file that imported in 1.1.1 is read the same way: commas are tried first.
- The same data with commas or semicolons counts as one import, so the second upload shows "Already imported".
- The errors file uses the separator of the uploaded file (decided by the user on 2026-12-28; the brief doesn't say).
- Data: nothing stored.

Assumptions, accepted:
- A note starting with `=`, `+`, `-` or `@` gets a leading `'` in the errors file and keeps it on re-import unless the merchant removes it.
- The sample CSV stays comma-separated.

## Tasks
- [x] T1 Read semicolon files: `records()` takes the separator and can stop after the first row; `parseImportCsv()` picks the separator from that row, commas first, and returns it with the rows. `importIdForRows()` doesn't change. JS tests — `apps/admin/src/pages/tools/tools-import.csv.ts`, `tests/js/lib/tools-import.csv.test.ts` [size: S]
- [x] T2 Let `toCsv()` and `csvField()` take a separator, a comma by default, and quote a field that contains it. JS tests — `apps/admin/src/lib/helpers/csv.helper.ts`, `tests/js/lib/helpers/csv.helper.test.ts` [size: S]
- [x] T3 Write an errors file that imports again: keep the separator in the import state, through applying and the return to the preview after an expired session, and pass it to the preview; `downloadErrors()` writes the fixed English columns with the note, in that separator; remove `columnReason()`, which nothing else uses. JS test — `apps/admin/src/pages/tools/tools-import.use-import.ts`, `apps/admin/src/pages/tools/ToolsImportCard.tsx`, `apps/admin/src/pages/tools/ToolsImportPreview.tsx`, `apps/admin/src/pages/tools/tools-page.copy.ts`, `tests/js/pages/tools/import-errors-file.test.tsx` (new) [size: S]
- [x] T4 Add the round trip to the import spec: a semicolon file with a bad row, Download errors CSV, fix, import again — `tests/e2e/specs/tools-import.spec.ts` [size: S]
- [x] T5 Document the separator and the new tests — `docs/knowledge/helpers.md`, `docs/knowledge/testing.md`, `docs/knowledge/e2e.md` [size: S]
- [x] T6 Keep long names and the phone layout on the screen (BL-94, added on the user's request on 2026-12-28): names wrap in the Rewards and Campaigns lists, page titles wrap, the quick reasons in Adjust points become two rows on a phone, and the import preview's filter scrolls inside its card — `apps/admin/src/components/layout/PageLayout.tsx`, `apps/admin/src/pro/campaigns/CampaignTable.tsx`, `apps/admin/src/pro/rewards/RewardTableRow.tsx`, `apps/admin/src/pages/customers/components/adjust-points/AdjustPointsReasonField.tsx`, `apps/admin/src/pages/tools/ToolsImportPreview.tsx` [size: S]
- [x] T7 Refuse a file whose email or note column holds letters not saved as UTF-8 (BL-96, added on the user's request on 2026-12-28), and say how to save it. JS tests — `apps/admin/src/pages/tools/tools-import.csv.ts`, `apps/admin/src/pages/tools/tools-page.copy.ts`, `tests/js/lib/tools-import.csv.test.ts` [size: S]

## Verify
- ✅ The same data with commas and with semicolons gives the same rows and the same import id, with a BOM, CRLF and trailing empty columns too (js) — proof: `yayh test run js` → passed
- ✅ A quoted note with `;` or `,` stays one note under both separators; a comma file whose extra column name holds a `;` is still read with commas; a tab file and `mail;amount` still give `missing_columns` (js) — proof: `yayh test run js` → passed
- ✅ `toCsv()` without a separator writes exactly what it writes today; with `;` it quotes `a;b` and leaves `a,b` as it is (js) — proof: `yayh test run js` → passed
- ✅ With every admin string translated, the errors file starts with `row,email,points,note,reason`, or the same with `;`, holds each row's note, and `parseImportCsv()` reads it back (js) — proof: `yayh test run js` → passed
- ✅ An expired session mid-import keeps the separator: Download errors CSV still writes semicolons (js) — proof: `yayh test run js` → passed
- ✅ The import flow still passes, with the new round trip: `@flow-tools-import`, `@smoke` (e2e) — proof: `yayh e2e run --grep "@P-51|@flow-tools-import|@smoke"` → 7 passed
- ✅ In the browser, before the change: a semicolon file, and an errors file with Vietnamese column names, are each refused with "The first row must name the columns email and points." — proof: live script on the old build → both refused with that message
- ✅ In the browser, Tools → Import balances: `excel-semicolon.csv` shows the same rows, balances and summary as `comma.csv`; import one, choose the other, and every row is "Already imported"; the balances and ledger changed once — proof: live script and database read on Pro and Free, in both orders → same rows, balances and summary; second file "Already imported"; one ledger row each
- ✅ In the browser, `quoted-notes.csv` (notes with `;`, `,`, `"`, a line break, Vietnamese and an emoji): each note is whole in the database and in the customer's Points ledger tab, with the line break stored as a space, as today — proof: live script and database read on Pro and Free, both separators → every note whole; shown in the Points ledger
- ✅ In the browser, `errors-semicolon.csv` and `errors-comma.csv` (points "1.000", an unknown email, a repeated email, one good row): Download errors CSV has the separator of the upload and each row's note; import the good row, fix the downloaded file, choose it, and the fixed rows are Ready and import with their notes — proof: live script, the downloaded file read and the database checked on Pro and Free → as written
- ✅ In the browser, the same errors file uploaded again without a fix shows the same errors and Import is off; a repeated email whose first row was imported shows "Imported before" and stays out unless ticked — proof: live script on Pro and Free → as written (the tick box itself is covered by the import spec)
- ✅ In the browser, the same round trip with the admin in Vietnamese: the screen and the reasons are translated, the column names stay English, and the fixed file imports. No Vietnamese translation ships in the repo, so the test site gets a temporary one for these strings — proof: live script on Pro with the user language set to vi and temporary translations → reasons translated, columns English, fixed file imported
- ✅ In the browser, `old-1.1.1.csv` (commas, columns in another order and case, two extra columns) imports as it does before the change — proof: live script on the old build, Pro and Free → same preview, points and notes
- ✅ In the browser, `tabs.csv`, `mail;amount` and an empty file each show today's message — proof: live script on Pro and Free, also a file with only the header → today's messages
- ✅ In the browser, on the Free copy: the semicolon import, the errors round trip and the 1.1.1 file work the same — proof: live script on a copy without `includes/Pro` → 35 of 35
- ✅ In the browser: the sample CSV and the Customers export are the same as before the change — proof: downloads compared → sample header unchanged; Customers export identical by checksum on both builds
- ✅ In the browser: an errors file with points `-1,000` and `+1,000` imports once the comma is removed, and a formula after a comma in a note is written as text — proof: live script and database read on Pro and Free, both separators → as written
- ✅ In the browser, 191-character names, with and without spaces: whole in the Rewards and Campaigns lists with no sideways scroll at 1300px, and whole in the campaign editor and performance titles at 1300px and 375px; a short name's row keeps its size — proof: measured on the old and new Pro builds → 2384px and 2416px of sideways scroll before, 0 after; short row 52px on both
- ✅ In the browser at 375px: Adjust points doesn't scroll sideways and every quick reason can be picked, also with longer labels; the import filter stays in its card and its last option can be used — proof: measured with screenshots on Pro and Free → dialog 374px in 341px before, nothing over after
- ✅ In the browser: German, Vietnamese and Polish files saved in their Windows encodings, and a German one from an old Mac, are refused with "Some letters in this file can't be read. In Excel, save it as "CSV UTF-8" and choose it again." and nothing is sent; the same German and Vietnamese text in UTF-8 imports whole; a file with only plain letters, or with damaged letters only in a column the import doesn't use, still imports, as does a UTF-8 file whose own data holds a "�" — proof: live script and database read on Pro and Free → 10 of 10 on each; the old build saved the note as "Gr��e aus K�ln"

## Risks
- A comma file read as semicolons would import wrong notes or points. Commas are tried first, and semicolons only for a file that is refused today.
- A merchant uploads a fixed errors file whose customers were already imported. It counts as a new import, and the preview flags those customers and leaves them out, as today.
- No stored data and no server code changes, so reverting the commits is a full rollback.
