---
id: BL-74
title: Should reward names keep < and % signs that the tier name cleaner changes?
kind: decision
status: decided
from: R-35
affects: []
default: Remove tags as tier names do, but keep a lone < and a % code as typed; tier names stay as they are
decision: Keep a lone < and a % code as typed in reward and campaign names; tags are removed; tier names stay as they are
created: 2026-12-23
settled: 2026-12-23
---
# BL-74 Should reward names keep < and % signs that the tier name cleaner changes?

<!-- yay:links -->
[R-35](../roadmap/v1.1.2.md#r-35-reward-names-print-unescaped-in-the-classic-cart-and-checkout-totals) · [R-35 brief](../briefs/R-35-reward-names-print-unescaped-in-the-classic-cart-a.md)
<!-- /yay:links -->

The R-35 brief says to clean reward and campaign names "the same way tier names already are", and also that names never show as escape codes. The tier cleaner (`sanitize_text_field()`, `includes/Models/Tier.php:140`) saves `Spend < 50` as `Spend &lt; 50` and `10%de descuento` as `10 descuento`.

- **Keep `<` and `%` (default):** names show as typed; reward and tier names are cleaned slightly differently.
- **Match tier names exactly:** one rule for all names, but the two names above change.

The user chose the default on 2026-12-23, without waiting for the product owner.
