---
id: BL-96
title: Import balances damages accented letters in a CSV not saved as UTF-8
kind: deferred
status: planned:P-51
from: R-53
affects: []
default: 
decision:
created: 2026-12-28
settled: 2026-12-28
---
# BL-96 Import balances damages accented letters in a CSV not saved as UTF-8

<!-- yay:links -->
[R-53](../roadmap/v1.1.2.md#r-53-csv-import-accepts-only-commas-and-the-errors-file-cant-be-imported-again) · [R-53 brief](../briefs/R-53-csv-import-accepts-only-commas-and-the-errors-file.md)
<!-- /yay:links -->

**The work:** `choose()` in `apps/admin/src/pages/tools/tools-import.use-import.ts` reads the file with `file.text()`, which always decodes UTF-8. A file saved in another encoding, such as Windows-1252, turns "Grüße" into "Gr��e" in the note, and the preview has no note column to show it. Comma files have the same problem today.

**Options:** refuse a file that isn't valid UTF-8 and say how to save it, or decode it with a guessed encoding.

**Why it waited:** the brief for R-53 doesn't mention it, and the right encoding can't be read from the file. The user agreed to leave it out of R-53 on 2026-12-28.
