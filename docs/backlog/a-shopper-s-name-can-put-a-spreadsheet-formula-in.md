---
id: BL-60
title: A shopper's name can put a spreadsheet formula in the CSV exports
kind: deferred
status: done
from: P-23
affects: []
default: Names are written as they are, as before P-23
decision: PR #319
created: 2026-12-15
settled: 2026-12-15
---
# BL-60 A shopper's name can put a spreadsheet formula in the CSV exports

<!-- yay:links -->
[P-23](../plans/export-every-customer-balance-however-many.md)
<!-- /yay:links -->

A display name such as `=HYPERLINK("https://evil.example","Click")` goes into the customers CSV unchanged, and Excel treats the cell as a formula when the merchant opens the file. `csvField()` (`apps/admin/src/lib/helpers/csv.helper.ts`) only quotes commas, quotes and newlines, so every CSV the admin builds is affected. It was there before P-23; its code review found it.

The fix: start a text cell with a single quote when it begins with =, +, -, @, a tab or a carriage return, and leave number cells, such as a negative balance, alone. Check that a CSV exported and then imported on Tools still matches its emails.
