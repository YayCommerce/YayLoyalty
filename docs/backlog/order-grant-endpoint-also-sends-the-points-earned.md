---
id: BL-40
title: Order grant endpoint also sends the Points earned email inside the request
kind: deferred
status: done
from: B-4
affects: [B-5]
default: 
decision: B-5: grant endpoint queues its email through Emails::queue()
created: 2026-11-30
settled: 2026-12-01
---
# BL-40 Order grant endpoint also sends the Points earned email inside the request

<!-- yay:links -->
[B-4](../bugs/2026-11-30-referral-approve-shows-an-error-although-the-advoc.md) · [B-5](../bugs/2026-12-01-adjust-points-with-notify-shows-failed-although-th.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-40.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
