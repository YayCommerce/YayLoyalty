---
id: BL-82
title: Round refunded units to the order currency's own decimals
kind: deferred
status: open
from: P-37
affects: []
default: an order in another currency than the store's rounds to 0.01
decision:
created: 2026-12-24
---

# Round refunded units to the order currency's own decimals

<!-- yay:links -->
[P-37](../plans/a-partial-refund-during-the-hold-keeps-the-referra.md)
<!-- /yay:links -->

`ReferralQualifier::kept_base()` allows 0.01 of rounding on an order that isn't in the store's currency. A currency without decimals (JPY, KRW, TWD) rounds to a whole unit: on a USD store, refunding one of two units sold for TWD 2,881 as 1,441 counts as entered, which can leave an order that is exactly at the minimum a few cents under it, and the referral is rejected.

It needs an odd total, an order right at the minimum and such a currency. The fix needs the decimals of a currency that isn't the store's, which `CurrencyRate` doesn't give today; YayCurrency knows them.
