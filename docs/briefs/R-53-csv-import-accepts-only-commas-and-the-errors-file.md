---
item: R-53
title: CSV import accepts only commas, and the errors file can't be imported again
status: draft
lang: en
author: Trace Bui
created: 2026-12-18
---
# R-53 CSV import accepts only commas, and the errors file can't be imported again

<!-- yay:links -->
[R-53](../roadmap/v1.1.2.md#r-53-csv-import-accepts-only-commas-and-the-errors-file-cant-be-imported-again)
<!-- /yay:links -->

## In one line
Import balances reads CSV files that spreadsheets save with semicolons, and the errors file it hands back can be fixed and imported again in any admin language.

## Problem
- Merchants moving points from another program import a CSV on YayCommerce › YayLoyalty › Tools › Import balances.
- Excel and other spreadsheets set to German, French, Vietnamese and many other regions save CSV files with semicolons, not commas. Such a file is refused with "The first row must name the columns email and points.", though it has them.
- When some rows fail, Download errors CSV gives a file with column names in the admin's language. After fixing the rows, a non-English merchant gets the same refusal. The file also leaves out each row's note.
- How we know: code review of v1.1.1, 2026-12-18.

## What the user sees
1. The merchant goes to YayCommerce › YayLoyalty › Tools and clicks Choose CSV file under Import balances.
2. They pick a file saved with semicolons. The preview opens as for a comma file: the summary, the Ready, Errors and Already imported filters, and one row per customer.
3. Some rows show an error. The merchant clicks Download errors CSV.
4. The file has the columns row, email, points, note and reason, with those English names whatever the admin language, and the note from the original row.
5. The merchant fixes the email or points in a spreadsheet, saves (with commas or semicolons) and chooses it again. The fixed rows show Ready and import.

## Rules and edge cases
- The separator is read from the first row: comma or semicolon. A merchant never picks it.
- A comma or semicolon inside a quoted field stays part of the field, as today for commas.
- Column names stay matched in any order and case; extra columns such as row and reason are ignored.
- The errors file always uses the English column names, because the import only reads those.
- Same in Lite and Pro.
- Nothing to repair from 1.1.1: a refused file imported nothing.

## Out of scope
- Tab-separated files and Excel (.xlsx) files.
- Points written with thousands separators, such as "1.000" or "1 000"; they stay an error.
- Translated column names in the import file.

## Done when
- [ ] A CSV saved by Excel with semicolons imports, and the errors file, once fixed, imports again in any admin language.
- [ ] A semicolon file and the same data with commas give the same preview.
- [ ] A quoted note holding a semicolon or a comma imports as one note.
- [ ] With the admin in Vietnamese, Download errors CSV gives English column names and each row's note.
- [ ] A comma file that imported in 1.1.1 still imports the same way.

## Open questions
- Should tab-separated files be read too? Some tools export them as .csv. Leaning: no, not until a merchant asks.
- Should the errors file keep translated column names and the import accept them too? Leaning: no, English names are simpler and match the sample CSV.

## For developers
- Cause: `apps/admin/src/pages/tools/tools-import.csv.ts:36` splits on `,` only; `ToolsImportPreview.tsx:56` writes the errors CSV headers through `__()`, which never match the literal `email`/`points` the parser looks for (`tools-import.csv.ts:63-65`); the note column is dropped.
- Fix hint: detect the separator from the header line outside quotes; write fixed lowercase header names and the note.
- The import id is a hash of the parsed rows, so the same rows with a different separator keep the same id (`importIdForRows`).
