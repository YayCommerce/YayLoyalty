---
id: BL-83
title: Should an order moved to another customer count toward their milestones when it already paid its first customer?
kind: decision
status: decided
from: P-38
affects: []
default: it counts, as before, but pays them no step, so the step it crosses is skipped
decision: Leave an order that paid another customer out of the new customer's milestones (the user, 2026-12-24).
created: 2026-12-24
settled: 2026-12-24
---
# BL-83 Should an order moved to another customer count toward their milestones when it already paid its first customer?

<!-- yay:links -->
[P-38](../plans/an-order-moved-to-another-customer-earns-points-on.md)
<!-- /yay:links -->

Found by the review of PR #348 (Pro only). A campaign pays a bonus on the 5th order and B has 4. Staff move A's completed, already paid order to B: B now has 5 orders, but that order pays only A. Completing it again pays B nothing, and B's next own order goes from 5 to 6, so B never gets the bonus of the 5th. Before P-38, completing the moved order again paid B the bonus. Without that step B already missed it.

Options:
- Leave an order that paid someone else out of B's standing, so B's next own order is the 5th. Recommended.
- Keep the default.

P-38 left B's later milestones out of scope, so this waits for a decision. Where: `includes/Pro/Milestones/MilestoneStanding.php` (`for_user()`).
