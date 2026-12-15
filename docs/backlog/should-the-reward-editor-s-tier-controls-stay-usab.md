---
id: BL-44
title: Should the reward editor's tier controls stay usable when a background tiers refetch fails?
kind: decision
status: decided
from: B-7
affects: []
default: Unchanged: RewardEditorTier still uses isError (controls disabled, inline error, form stays mounted)
decision: No, as built: the tier controls stay disabled with an inline error until tiers load
created: 2026-12-04
settled: 2026-12-15
---
# BL-44 Should the reward editor's tier controls stay usable when a background tiers refetch fails?

<!-- yay:links -->
[B-7](../bugs/2026-12-04-failed-background-refetch-replaces-loaded-admin-sc.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-44.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
