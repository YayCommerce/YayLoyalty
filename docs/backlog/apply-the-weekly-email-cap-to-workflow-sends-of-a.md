---
id: BL-98
title: Apply the weekly email cap to workflow sends of a handed-over email
kind: deferred
status: planned:P-57
from: P-57
affects: []
default: the Emails page says the weekly limit doesn't apply to workflow emails
decision:
created: 2026-12-25
settled: 2026-12-28
---
# BL-98 Apply the weekly email cap to workflow sends of a handed-over email

<!-- yay:links -->
[P-57](../plans/yaymatik-earn-source-fact-referral-triggers-and-fo.md)
<!-- /yay:links -->

The Points earned email is limited by `emails.throttle_per_week` (`EmailThrottle`, 3 a week by default). Once a YayMatik workflow sends it instead, its sends neither check the cap nor count toward it, so a busy customer can get more loyalty emails than the merchant allowed. Raised in the P-57 review.

Why it waited: YayLoyalty can't see or stop a workflow's email. It needs YayMatik to tell an extension when a workflow email to a customer was sent (to record it in `EmailThrottle`) and to let the extension veto a send (to apply `allows()`). Neither is in extension API 1.1. Ask the YayMatik team, then hook both in `Integrations/YayMatik/Handover.php`.
