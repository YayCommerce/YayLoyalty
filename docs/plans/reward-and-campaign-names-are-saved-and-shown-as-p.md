---
id: P-31
title: Reward and campaign names are saved and shown as plain text
status: done
from: BS-21
roadmap: R-35
design:
picture: confirmed 2026-12-23
mockup:
type: fix
branch: fix/p-31-reward-and-campaign-names-are-saved-and-shown
pr: 337
editions: [pro, lite]
created: 2026-12-23
---
# P-31 Reward and campaign names are saved and shown as plain text

<!-- yay:links -->
[PR #337](https://github.com/YayCommerce/YayLoyalty/pull/337) · [BS-21](../brainstorms/2026-12-23-reward-and-campaign-names-are-saved-and-shown-as-p.md) · [R-35](../roadmap/v1.1.2.md#r-35-reward-names-print-unescaped-in-the-classic-cart-and-checkout-totals) · [R-35 brief](../briefs/R-35-reward-names-print-unescaped-in-the-classic-cart-a.md)
<!-- /yay:links -->

## Goal
Reward and campaign names are saved as plain text, and a reward name always prints as text in the classic Cart and Checkout totals ([R-35 brief](../briefs/R-35-reward-names-print-unescaped-in-the-classic-cart-a.md)). Done means:
- A name typed with a bold tag and a script keeps only its words when saved, for rewards (the Lite points discount included) and campaigns, whichever role saves it.
- A name already stored with a script shows as plain characters in the classic totals, and nothing runs.
- `Tom & Jerry's "deal"` is saved and shows exactly that in the classic totals.
- The block Cart and Checkout show the same names as before.

## Decisions
- **Clean on save, escape at the classic label** (BS-21, the user).
- **Names keep `<` and `%` as typed** (BL-74, the user), so `sanitize_text_field()` isn't used. Tier names stay as they are.
- **A `<` right before a letter, `/`, `!` or `?` that is no complete tag is dropped** (developer): `a <b you` is saved as `a b you`. A browser can read it as the start of a tag, and keeping it as `&lt;` would show a code. Any other `<` stays, also with a `>` later in the name (`Spend <50 or >100`). An entity typed by hand (`&lt;b>`) is stored as typed: it is no tag.
- **`display_label()` stays unescaped** (BS-21). The brief's developer note escapes it too, but the block cart script reads it as text and would show `Jerry&#039;s`.

**Keeps working:** names stored before the update are not rewritten; existing slugs; every other coupon's label; an update that sends no name.

**Not in this plan:** reward and campaign descriptions and the shop manager's permission (out of scope in the brief); names too long for their column (R-50).

## Picture
From BS-21, confirmed by the user on 2026-12-23.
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

## Tasks
- [x] T1 Add `Text::name()`: a typed name as one line of plain text, with tags removed and `<` and `%` kept as decided above. `Text::plain()` doesn't fit: it decodes entities and cuts `a <3 you` to `a` — `includes/Utils/Text.php` [size: S]
- [x] T2 Clean reward names with it on create and update, before the empty-name check and the slug, and test it through the REST routes — `includes/Controllers/RewardRestController.php` (`create_item()`, `requested_changes()`), `tests/php/integration/Controllers/RewardRestControllerTest.php` [size: S]
- [x] T3 Clean campaign names the same way on create, in the update's empty-name check and in `apply_update()`, and test it — `includes/Controllers/CampaignRestController.php`, `tests/php/integration/Controllers/CampaignRestControllerTest.php` (new) [size: S] [after: T1]
- [x] T4 Escape both names `CouponProvider::label()` returns, leaving other coupons' labels and `display_label()` alone, and test what WooCommerce prints — `includes/Engine/Redemption/CouponProvider.php`, `tests/php/integration/Engine/Redemption/CouponLabelTest.php` (new) [size: S]
- [x] T5 Add `Text::name()` to the helpers doc — `docs/knowledge/helpers.md` [size: S] [after: T1]

## Verify
- ✅ A reward created or updated with `<b>Big</b> <img src=x onerror=alert(1)> deal` is stored as `Big deal`, the Lite points discount included; `Tom & Jerry's "deal"`, `Spend < 50`, `10%de descuento` and `Giảm 10% điểm` are stored unchanged; `Spend <50 or >100` and `I <3 Tom & Jerry's` too; `a <b you`, `&lt;b>x` and an unclosed `<img` store no tag; a name of only tags answers 400 and leaves the stored name alone (integration) — proof: `yayh test run integration --id=P-31` → 41 tests pass; 18 of the first 33 fail without the fix
- ✅ A campaign name is cleaned the same way on create and on update, and a name of only tags answers 400 (integration) — proof: same run
- ✅ With a name holding a script written straight to the database, `wc_cart_totals_coupon_label()` prints it escaped, for the points discount and for a picked reward; `Tom & Jerry's "deal"` reads right in the label and in the cart template's `data-title`, not escaped twice; another coupon's label is unchanged, and `display_label()` still returns the raw name (integration) — proof: same run
- ✅ The points discount still applies and shows on classic and block: `yayh e2e run --grep "@flow-redeem-classic-checkout|@flow-redeem-block-checkout"` (e2e) — proof: `yayh e2e run` → both flows pass
- ✅ On a Pro site, rename the points discount to `Tom & Jerry's "deal"` in YayCommerce › YayLoyalty › Rewards and apply it: the editor after saving, the classic Cart and Checkout totals, and the block Cart and Checkout totals all read exactly that — proof: temporary Playwright run on the e2e site → the editor, classic and block Cart and Checkout all read `Tom & Jerry's "deal"`
- ✅ Same site: save the name `<b>Big</b> <img src=x onerror=console.log("R35")> deal`: the editor shows `Big deal`, the classic Cart shows `Big deal`, and the browser console has no `R35` — proof: same run → `Big deal` everywhere; a script stored straight in the database ran 0 times, and 3 times with the escape removed
- ✅ `composer lint` reports nothing new in the changed files compared with `dev-1.1.2` — proof: `vendor/bin/phpcs` → product files clean; the two new test files each add one namespace-prefix error, as every file in that suite has

## Risks
- **Escaping twice.** The classic cart puts the label through `esc_attr()` as well; WordPress leaves existing entities alone, and the label test guards it.
- **A theme or plugin that reads the classic label as raw text** would now get entities. WooCommerce prints the label as HTML, so HTML is what the filter should return.
- **A merchant who styled a name with tags on purpose** sees the tags as characters in the classic totals until the reward is saved again.
- Roll back by reverting the PR. Names cleaned meanwhile stay clean, since the typed tags aren't kept.
