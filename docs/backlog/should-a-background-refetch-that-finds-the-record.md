---
id: BL-42
title: Should a background refetch that finds the record deleted (404) drop the open editor's unsaved edits?
kind: decision
status: decided
from: B-7
affects: []
default: Show Not found, as before B-7 (edits are dropped); only non-404 refetch failures keep the form
decision: Yes, as built: a deleted record shows Not found and the edits are dropped
created: 2026-12-04
settled: 2026-12-15
---
# BL-42 Should a background refetch that finds the record deleted (404) drop the open editor's unsaved edits?

<!-- yay:links -->
[B-7](../bugs/2026-12-04-failed-background-refetch-replaces-loaded-admin-sc.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-42.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
