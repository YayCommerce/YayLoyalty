---
id: BL-41
title: Deactivating the plugin drops queued loyalty emails
kind: decision
status: decided
from: B-5
affects: [R-26]
default: keep: ExpiryRunner::unschedule_all() clears group yayloyalty, including queued adjust/grant/referral emails
decision: Keep queued loyalty emails across deactivation and send them on reactivation, dropping any more than 7 days late. Product owner, 2026-12-04; R-26
created: 2026-12-01
settled: 2026-12-04
---
# BL-41 Deactivating the plugin drops queued loyalty emails

<!-- yay:links -->
[B-5](../bugs/2026-12-01-adjust-points-with-notify-shows-failed-although-th.md) · [R-26](../roadmap/sprint-3.md#r-26-feature-harmony-referral-discount-unlicensed-pro-and-queued-emails) · [R-26 brief](../briefs/R-26-feature-harmony-referral-discount-unlicensed-pro-a.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm --from=BL-41.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
