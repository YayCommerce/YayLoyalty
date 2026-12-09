---
id: BL-53
title: Should a guest see the redeem card's sign-in prompt while the program is paused?
kind: decision
status: decided
from: P-18
affects: []
default: unchanged: RedeemCard::markup() checks only storefront_allowed(), so a guest still gets the sign-in card while General's program switch is off; members get nothing
decision: Hide it: a paused program shows a guest no redeem card either; RedeemCard::markup() returns '' for a guest while program_enabled() is false
created: 2026-12-09
settled: 2026-12-09
---
# BL-53 Should a guest see the redeem card's sign-in prompt while the program is paused?

<!-- yay:links -->
[P-18](../plans/storefront-display-settings.md)
<!-- /yay:links -->

<!-- idea: why it matters, who asked, and any links. Promote it with /yay:roadmap or /yay:brainstorm BL-53.
decision: the question, the options, and why it couldn't be decided when it came up. The work follows `default:` until it's decided.
deferred: the work left for later, where it would go (files, the plan it fits), and why it waited. -->
