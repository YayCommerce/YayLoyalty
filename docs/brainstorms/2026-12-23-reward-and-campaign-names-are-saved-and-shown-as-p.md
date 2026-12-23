---
id: BS-21
title: Reward and campaign names are saved and shown as plain text
status: decided
from: R-35
decision: Clean on save, escape at the classic label
picture: confirmed 2026-12-23
mockup:
created: 2026-12-23
---
# BS-21 Reward and campaign names are saved and shown as plain text

<!-- yay:links -->
[R-35](../roadmap/v1.1.2.md#r-35-reward-names-print-unescaped-in-the-classic-cart-and-checkout-totals) · [R-35 brief](../briefs/R-35-reward-names-print-unescaped-in-the-classic-cart-a.md)
<!-- /yay:links -->

## Problem
Anyone who may edit rewards can type HTML into a reward's name, and the classic Cart and Checkout totals print it as it is. A script in it runs for every shopper and admin who applies the reward, so a shop manager can act as an administrator. It hits the Lite points discount and every Pro reward. Campaign names are stored as typed too. The brief for R-35 is ready and settles the behaviour.

**Checked in the code (not reproduced in a browser):**
- The name is saved with `trim()` only: `includes/Controllers/RewardRestController.php:162`, `:310`; campaigns `includes/Controllers/CampaignRestController.php:164`, `:295`.
- `CouponProvider::label()` (`includes/Engine/Redemption/CouponProvider.php:122`) returns it raw to `woocommerce_cart_totals_coupon_label`, which WooCommerce echoes unescaped (`wc_cart_totals_coupon_label()`).
- Tier names go through `sanitize_text_field()` (`includes/Models/Tier.php:140`). Run on the local site, it saves `Spend < 50` as `Spend &lt; 50` and `10%de descuento` as `10 descuento`. The brief asks for the tier cleaning and also for no escape codes, so the two rules conflict.
- `CouponProvider::display_label()` also feeds the block cart's script (`includes/Engine/Storefront/RedeemCard.php:243`), the Reward claimed email and a notice. The brief's developer note escapes there too, which could show `Jerry&#039;s` in the block cart.

## Picture
```
Reward names print as text in the classic totals (proposed, nothing built)
Rests on: brief R-35 (ready). Its flow, rules and done when hold.

Typed                                   Saved and shown
  Tom & Jerry's "deal"                  the same
  <b>Big</b> <img ...script...> deal    Big deal
  Spend < 50                            the same
  10%de descuento                       the same
Adds:
  - A name made only of tags is empty once cleaned, so saving stops with today's
    "A reward needs a name." or "A campaign needs a name."
  - A name already saved with tags isn't rewritten. Until it is saved again, the
    classic totals show the tags as plain characters, and no script runs.
Data: new and edited names only. No migration.
Decided: tags are removed as for tier names, but < and % are kept as typed.
   Tier names stay as they are. (BL-74)
Assumption: the name is escaped only where the classic totals print it.
```

## Direction
**Clean on save, escape at the classic label.** Size S.

- One shared name cleaner, used by the reward and campaign controllers on create and update: it removes tags and line breaks and trims, as `sanitize_text_field()` does, but keeps a lone `<` and a `%` code. The empty-name checks run on the cleaned name.
- `esc_html()` in `CouponProvider::label()` on the names it returns, and not in `display_label()`, whose other readers escape or render text themselves.

Why: the escape closes the hole for names already stored, the cleaning keeps tags out of every other place that reads a name, and both hold for every role and both editions.

What would change my mind: a decision that reward names must match tier names exactly. Then the cleaner is `sanitize_text_field()`.

## Discarded
- **Use the tier cleaner exactly:** least code, but it changes `Spend < 50` and `10%de descuento`.
- **Escape on print only:** closes the hole, but names are still saved with tags, which the brief rules out.

## Risks and edge cases
- **Double escaping.** The classic cart also puts the label through `esc_attr()` for `data-title`. WordPress doesn't encode an existing entity twice, so `Tom & Jerry's "deal"` must still read right there.
- **Typed entities.** `&lt;b>` can turn into a literal tag when `<` is put back. The escape makes it harmless in the totals, but the cleaner must not store a tag that way.
- Names stored before the upgrade stay as they are, tags included, in every place that reads them.
- A new reward's slug is built from its name, so it must use the cleaned one; existing slugs don't change.
- `label()` must leave every other coupon's label untouched.

## Open questions
None. The user settled BL-74 on 2026-12-23, without waiting for the product owner: reward and campaign names keep `<` and `%` as typed.
