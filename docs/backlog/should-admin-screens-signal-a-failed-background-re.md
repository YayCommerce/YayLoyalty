---
id: BL-43
title: Should admin screens signal a failed background refresh (isRefetchError) while keeping the old data?
kind: decision
status: decided
from: B-7
affects: []
default: No signal: the screen keeps its last data and React Query retries on the next focus or mount
decision: No, as built: the screen keeps its last data and retries on the next focus or mount
created: 2026-12-04
settled: 2026-12-15
---
# BL-43 Should admin screens signal a failed background refresh (isRefetchError) while keeping the old data?

<!-- yay:links -->
[B-7](../bugs/2026-12-04-failed-background-refetch-replaces-loaded-admin-sc.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-43.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
