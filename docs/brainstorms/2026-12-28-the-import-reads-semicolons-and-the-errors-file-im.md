---
id: BS-39
title: The import reads semicolons and the errors file imports again
status: decided
from: R-53
decision: Try commas, then semicolons, and match the errors file to the upload
picture: confirmed 2026-12-28
mockup:
created: 2026-12-28
---
# BS-39 The import reads semicolons and the errors file imports again

<!-- yay:links -->
[R-53](../roadmap/v1.1.2.md#r-53-csv-import-accepts-only-commas-and-the-errors-file-cant-be-imported-again) · [R-53 brief](../briefs/R-53-csv-import-accepts-only-commas-and-the-errors-file.md)
<!-- /yay:links -->

## Problem
A merchant whose Excel saves CSV files with semicolons can't import balances at all, and a merchant who fixes the errors file may not be able to import it again. The parser splits on commas only (`tools-import.csv.ts:36`). The errors file takes its column names from translated strings and has no note column (`ToolsImportPreview.tsx:56`).

Checked on 2026-12-28 by running today's parser and CSV writer. Not run in a browser or with a real Excel file.

| Input | Result |
|---|---|
| `email;points;note` | refused: `missing_columns` |
| Errors file with Vietnamese column names | refused: `missing_columns` |
| Errors file with English column names | read, but every note is empty |
| A note starting with `+`, written by `toCsv()` | gains a leading `'` |

## Picture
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

## Direction
**Try commas, then semicolons, and write the errors file to match the upload.** Size S, admin SPA only, no server change.

- **Reading:** `parseImportCsv()` reads the first row with commas. If email and points aren't both there, it reads it with semicolons. If neither works, the merchant gets today's message. The result also says which separator was used, and the import state carries it to the preview.
- **Quoted fields:** `records()` takes the separator as a parameter, so either character inside quotes stays in the field.
- **Import id:** `importIdForRows()` hashes the parsed rows, not the text, so it needs no change.
- **Errors file:** the header is the fixed `row, email, points, note, reason`. The reason text stays translated. `toCsv()` takes an optional separator, comma by default, and quotes a field that contains it. The other four callers keep their output.

Would change our mind: a need for tabs or other separators, which the brief rules out.

**Proof the user asked for (2026-12-28):** once built, every case runs live in a browser, on Pro and on a Lite copy, with the downloaded files opened and the database read:
- a semicolon file and the same data with commas give the same preview, and the second one is "Already imported"
- a quoted note with `;` or `,` is stored as one note
- upload with errors → Download errors CSV → fix → upload again → import, for both separators, with the note stored
- the same round with the admin in Vietnamese
- a 1.1.1-style comma file, with extra columns and another column order, still imports
- a file with neither separator still shows today's message

## Discarded
- **Count which separator appears more in the first row:** can guess wrong on a file with many extra columns, and break one that imports today.
- **A CSV library:** adds weight to the bundle, and the errors file would still need the same fix.
- **Accept translated column names:** the brief rules it out, and it depends on each language's translation.
- **Always write the errors file with commas:** an Excel that expects semicolons puts each line in one column, which is hard to fix.

## Risks and edge cases
- Most rows in an errors file are fixed after the good rows were imported. It is a new import, so a leftover duplicate row of an imported customer shows as "Imported before" and stays out unless ticked.
- `csvField()` doesn't quote a `;` today, so without the separator change a note such as `a;b` would split in a semicolon errors file.
- The formula guard in `csv.helper.ts` stays: the uploaded file may come from someone else.
- A file of 50,000 rows must not be parsed twice in full; only the first row decides.
- Letters damaged by a file not saved as UTF-8 are left for later (BL-96).

## Open questions
None.
