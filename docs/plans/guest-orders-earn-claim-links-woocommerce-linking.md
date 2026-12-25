---
id: P-24
title: Guest orders earn: claim links, WooCommerce linking and a cut-off
status: done
from: BS-8
roadmap: R-23
design:
picture: confirmed 2026-12-18
mockup:
type: feat
branch: feat/p-24-guest-orders-earn-claim-links-woocommerce-lin
pr: 326
editions: [pro, lite]
created: 2026-12-18
---
# P-24 Guest orders earn: claim links, WooCommerce linking and a cut-off

<!-- yay:links -->
[PR #326](https://github.com/YayCommerce/YayLoyalty/pull/326) · [BS-8](../brainstorms/2026-12-01-guest-orders-earn-without-a-hunt-claim-links-wooco.md) · [R-23](../roadmap/v1.1.2.md#r-23-guest-orders-earn-without-a-hunt-claim-links-woocommerce-order-linking-and-a-cut-off) · [R-23 brief](../briefs/R-23-guest-orders-earn-without-a-hunt-claim-links-wooco.md)
<!-- /yay:links -->

## Goal
A guest's order earns its points without anyone typing an order number, in Lite and Pro. Done means every "Done when" line of the [R-23 brief](../briefs/R-23-guest-orders-earn-without-a-hunt-claim-links-wooco.md) holds:
- A guest's thank-you page and processing and completed emails show the line with the order's points, and its button claims the order after sign-in or registration.
- Orders WooCommerce attaches to an account earn on their own.
- With a limit set, an older order is refused by the form and the link, and earns nothing when attached.
- The link is refused for an account with another email, and an order earns once whichever path comes first.

## Decisions
- **One wording for every guest**, "Sign in or create an account with this email to earn …", so the line never tells whether the email has an account (the user, 2026-12-18; the brief says "Create an account").
- **Points are scored at the order's date**, as every order is (`ContextFactory::from_order()`); the line shows the same figure (the user, 2026-12-18; the brief says "today's campaigns").
- **WooCommerce's "Create an account" block on the thank-you page counts as linking.** It sets the order's customer without firing `woocommerce_update_new_customer_past_order` (the user, 2026-12-18).
- **An order attached past the limit never earns**, even when it completes later or the limit is raised: it is marked when attached (the user, 2026-12-18; the mark is the developer's choice).
- **No separate design**: one line and a button, and one settings field (the user, 2026-12-18).
- **A linked order is recorded like a claimed one**, in the same user meta (BS-8: "exactly like a successful claim").
- **A guest order counts toward the daily limit on the day it completed**, claimed or linked, so linking several at once doesn't lose points to one day's limit (developer, after review).
- **Linking past orders sends no "Points earned" email**: an account can bring in many orders at once. A claim still sends one (developer, after review).
- **The promised points are a new account's**: role customer, no history, within the daily limit. A campaign that depends on the customer's history is not promised (developer, after review).
- **An order linked while earning was paused earns when the customer claims it later** (developer, after review).
- **Signup points don't use up a claimed order's daily limit**, so a guest who registers for the promised points gets them (the user, 2026-12-18, after browser testing).
- **A guest order staff give a customer by hand earns at once**, under the same age limit (the user, 2026-12-18).
- **A claim link sent before My Points was hidden still works**, with its notice on the dashboard; without a My account page no line is shown (the user, 2026-12-18).
- **Linked orders are settled in WooCommerce's own loop**, not queued: WooCommerce already saves each order there (developer).

**Keeps working:** the order-number form, its messages and its order note; stores that set no limit; referrals, where a claimed or linked order never counts as a friend's first order (`yayloyalty_order_awarded` stays unfired).

**Not in this plan:** R-49, the form accepting a changed account email. It is planned right after this and must ship in the same version.

## Picture
- **Thank-you page and the processing and completed emails**, near the order table, for a guest order that would earn at least 1 point: "Sign in or create an account with this email to earn 180 points for this order." and a "Get my points" button.
- **The button** opens My Points. A visitor signs in or registers there first, then sees "Order #1234 is now in your account. You earned 180 points."
- **Settings › General › Guest orders:** "Guest orders can be added for [ ] days". Empty means no limit.
- **Too old:** "This order is too old to earn points." on the form and the link.

## Tasks
- [x] T1 Add the `guest_order_days` setting (whole days, null for no limit, 0 read as null) and the age rule: an order created at most that many store-timezone days ago qualifies — `includes/Helpers/SettingsHelper.php`, `includes/Engine/Earning/GuestOrders.php` (new) [size: S]
- [x] T2 Move the claim's tail after `set_customer_id()` into one shared method, refuse orders past the limit on the form, and mark an attached order past the limit so staging, awarding and missing-points recovery skip it — `includes/Engine/Earning/GuestOrders.php`, `includes/Engine/Storefront/AccountClaimOrder.php`, `includes/Engine/Earning/Listeners/OrderListener.php`, `includes/Engine/Earning/EarningService.php` [size: M]
- [x] T3 Settle the orders WooCommerce attaches: `woocommerce_update_new_customer_past_order`, and the order the "Create an account" block assigns — `includes/Engine/Earning/Listeners/LinkedOrderListener.php` (new), `includes/YayLoyalty.php` [size: M]
- [x] T4 Claim by link: My Points takes the order key, with the form's checks and its notices; a signed-out visitor gets WooCommerce's sign-in form at the same address — `includes/Engine/Storefront/AccountClaimOrder.php` [size: S]
- [x] T5 Show the line on the thank-you page, with the points the order would earn — `includes/Engine/Storefront/GuestOrderInvite.php` (new), `includes/Engine/Storefront/templates/guest-order-invite.php` (new), `includes/Engine/Earning/EarningService.php`, `assets/storefront/thankyou-points.css`, `includes/YayLoyalty.php` [size: M]
- [x] T6 Show the line in the processing and completed emails, HTML and plain text, and in YayMail's order details through `yaymail_order_details_layout`, once per email — `includes/Engine/Storefront/GuestOrderInvite.php`, `includes/Integrations/YayMail/YayMailIntegration.php` [size: M]
- [x] T7 Add the "Guest orders" card to Settings › General — `apps/admin/src/pages/settings/GuestOrdersCard.tsx` (new), `apps/admin/src/pages/settings/GeneralSettingsPage.tsx`, `apps/admin/src/pages/settings/general-settings.form.ts`, `apps/admin/src/pages/settings/general-settings.copy.ts`, `apps/admin/src/lib/schema/settings.schema.ts` [size: S]
- [x] T8 Update the knowledge docs — `docs/knowledge/architecture.md`, `docs/knowledge/helpers.md`, `docs/knowledge/integrations.md` [size: S]

## Verify
- ✅ The limit saves as null when empty or 0, and refuses a fraction or a negative number (unit) — proof: `yayh test run unit` → OK, 259 tests
- ✅ With the limit at 30, an order created 30 store days ago qualifies and one created 31 days ago does not (unit) — proof: `yayh test run unit` → OK, 259 tests
- ✅ A completed order attached by `wc_update_new_customer_past_orders()` earns once; an open one is staged and earns on completion; an earlier partial refund is taken off (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ With the limit at 30, a 40-day-old order is refused by the form and the link, and earns nothing when attached, even when it completes later (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ An order given to a new account by WooCommerce's "Create an account" block earns (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ The link claims for the matching email, is refused for another email or another customer's order, and link then form earns once (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ A claimed or linked order never fires `yayloyalty_order_awarded` (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ The thank-you line shows for a guest order that earns, with the points the claim then pays, and not for a cancelled, zero-point, too old or customer's order, nor while the program is off (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ The processing and completed emails carry the line once, the admin's new order email never does (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ Linked orders count toward the daily limit on their completion day, send no email each, and a refunded one is not the customer's history (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ An order linked while the program is off earns when claimed later; the customer's own unpaid order can't be claimed (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ The promised points stay within the daily limit and read customer conditions as a new account (integration) — proof: `yayh test run integration` → OK, 435 tests
- ✅ A new account whose signup points reach the daily limit still gets the promised points; its own later order does not (integration) — proof: `yayh test run integration` → OK, 439 tests
- ✅ A completed guest order staff give a customer earns once, and never past the limit; a new order staff create is no guest order (integration) — proof: `yayh test run integration` → OK, 439 tests
- ✅ With My Points hidden, an older claim link claims and its notice shows on the dashboard, signed in or out; no line without a My account page (manual) — proof: guest, customer and staff flows clicked through in Chromium on the e2e site → "Order #65 is now in your account. You earned 10 points." on the dashboard, and no line
- ✅ YayMail's order details carry the line in a processing email built from its default template (manual: send one with YayMail active, then read the email) — proof: processing email rendered on the e2e site with YayMail 4.4.9 and its default template (email type registered by hand, as YayMail does not start without a licence) → the line and link once, after the order table
- ✅ Signed out, the button leads to the sign-in form, and registering there with the order's email lands on My Points with the confirmation (e2e) — proof: `yayh e2e run --grep "@P-24|@smoke"` → 8 passed
- ✅ Settings › General saves 30 days and shows it after a reload; clearing it saves no limit (e2e) — proof: `yayh e2e run --grep "@P-24|@smoke"` → 8 passed

## Risks
- **Money:** linking now pays orders that never earned before. A store with no limit pays every guest order WooCommerce attaches, however old. The release note must say so and name the setting.
- **Many orders:** attaching hundreds of guest orders at once writes a ledger row for each in one request.
- **Order key:** anyone holding the email or thank-you address also needs an account with the order's email to claim it.
- **Roll back** by reverting the PR. Points already paid stay; the setting and the order mark are ignored by older versions.
