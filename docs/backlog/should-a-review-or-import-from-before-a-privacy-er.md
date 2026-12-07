---
id: BL-45
title: Should a review or import from before a privacy erase earn into the account's new loyalty record?
kind: decision
status: decided
from: P-14
affects: []
default: Only orders are gated. A review approved before the erase and re-approved after it earns again on the new record, and re-running a pre-erase import file credits the new record, because the erase moved the old idempotency keys to the anonymous id.
decision: Gate reviews by the review's date like orders (ReviewListener::on_approved); leave imports, an admin re-running an old file is their own action.
created: 2026-12-04
settled: 2026-12-04
---
# BL-45 Should a review or import from before a privacy erase earn into the account's new loyalty record?

<!-- yay:links -->
[P-14](../plans/privacy-export-and-erase-for-loyalty-data.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-45.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
