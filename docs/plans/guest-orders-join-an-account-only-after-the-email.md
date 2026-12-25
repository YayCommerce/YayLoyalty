---
id: P-25
title: Guest orders join an account only after the email is confirmed
status: done
from: R-49
roadmap: R-49
design:
picture: confirmed 2026-12-18
mockup:
type: fix
branch: fix/p-25-guest-orders-join-an-account-only-after-the-e
pr: 327
editions: [pro, lite]
created: 2026-12-18
---
# P-25 Guest orders join an account only after the email is confirmed

<!-- yay:links -->
[PR #327](https://github.com/YayCommerce/YayLoyalty/pull/327) · [R-49](../roadmap/v1.1.2.md#r-49-a-guest-order-can-be-claimed-by-changing-the-account-email-to-the-buyers) · [R-49 brief](../briefs/R-49-a-guest-order-can-be-claimed-by-changing-the-accou.md)
<!-- /yay:links -->

## Goal
A guest order joins an account, with its points, only after the shopper proves they own the order's email, in Lite and Pro. Done means every "Done when" line of the [R-49 brief](../briefs/R-49-a-guest-order-can-be-claimed-by-changing-the-accou.md) holds, with the one change under Decisions:
- Changing the account email to a guest buyer's address neither claims nor shows that buyer's orders.
- Claim points sends a confirmation email to the order's billing address and adds nothing until its link is opened, signed in to the account that asked.
- The link works once, for 24 hours. The notice is the same for a right, wrong, missing or someone else's order number, and a second request within the hour sends nothing.
- An account whose current email WooCommerce 11 has confirmed claims at once, as today.

## Decisions
- **On WooCommerce 11, an account with an unconfirmed email gets our link too** (the user, 2026-12-18; the brief accepts only WooCommerce's confirmation). WooCommerce shows no way to confirm when its email or guest checkout is off, and links past orders only once, so orders placed after the confirmation still need the form.
- **At most 5 confirmation emails per account in 24 hours** (the user, 2026-12-18; the brief gives no number).
- **The confirmation email stays out of the weekly email cap**: it is neither stopped by it nor counted. Counted, three requests used up the default cap and the "You earned points" email was lost (the user, 2026-12-18, after the prototype).
- **The email is queued, not sent in the request.** Sent in the request, a matching number answered in 83 ms against 26 ms, which tells a stranger the number is right; queued, 31 ms against 25 ms. It then arrives within about a minute on a visited store (the user, 2026-12-18).
- **A failed send doesn't count**: the shopper can ask again at once (the user, 2026-12-18).
- **The button gets the store's email base colour as its background.** With the markup the other loyalty emails use, it shows as plain bold text in WooCommerce's current email design (the user, 2026-12-18).
- **The email greets nobody by name**: the name would come from the account that asked, which may be a stranger's (developer).
- **The merchant can edit the email but not turn it off**, as without it the form can't work (the user, 2026-12-18).
- **The key is created when the email is sent**, and only its hash is stored, so the queue never holds a working link (developer).
- **A new link replaces the old one only once its email is out** (developer, after review).
- **The limits are checked under the customer's row lock**, as claims sent at the same moment passed them all (developer, after browser testing).
- **WooCommerce's confirmed status is read from its user meta** `_wc_email_verified_<site prefix>`, which must equal the account's current email. WooCommerce has no public function for it. If it changes, the shopper gets our link instead, so it fails safe (developer).
- **The hour between requests for an order holds only while the account that asked still has its email**, so a stranger who borrowed the email and gave it back can't hold off the buyer (QA, 2026-12-22).
- **An email that is never sent doesn't count**: also when the account email changed before the queue ran, or the queue dropped it while emails are held (QA, 2026-12-22).
- **Opening the link spends it under the customer's row lock**, and a refused claim puts it back: opened twice at once, it added one order note per request (QA, 2026-12-22).
- **An order number with letters after it, as "43abc", still names order 43**: WooCommerce's own `wc_sanitize_order_id` on the order tracking filter reads it so, and checking before the filter would break prefixed numbers of sequential-number plugins (QA, 2026-12-22).
- **No separate design**: one email in the existing loyalty layout (the user, 2026-12-18).

**Keeps working:** the claim link on the order page and in order emails (P-24), which carries the order's secret key; WooCommerce's own linking and staff picking a customer; an order already in the account that was linked while earning was paused, which the form still pays at once.

**Not in this plan:** making WooCommerce confirm a changed account email (the brief). The button colour in the other loyalty emails, which share the markup: not checked yet.

## Picture
- **My Account › My Points, Claim points:** "Check your email. If the order matches your account, the link we sent will add it and its points." The same for any number.
- **The email**, to the order's billing address: subject and heading "Add your order #1234 to your rewards"; "Someone signed in to [site] asked to add this order to their rewards account. If that was you, click below within 24 hours. If not, ignore this email."; button "Add my order".
- **The link**, signed in to the account that asked: "Order #1234 is now in your account. You earned 180 points." Signed out, My Account asks to sign in first, then adds it.
- **Used, expired, from another account, or after the account email changed:** "This link is no longer valid. Claim the order again to get a new one."
- **Email confirmed by WooCommerce 11:** Claim points adds the order at once. A wrong number shows today's "We could not find a guest order with that number for your email address."
- **Too old or cancelled order, email not confirmed:** the usual notice, and no email.
- **WooCommerce › Settings › Emails:** "Confirm a guest order", with subject, heading, additional content and preview, and no on/off box. It can also be designed in YayMail.

## Tasks
- [x] T1 Add the claim request: one per order (account, request time, key hash and send time) in order meta `_yayloyalty_claim_request`, and the account's sends of the last 24 hours in user meta `_yayloyalty_claim_emails`. It decides whether a request may send (one per order per hour, 5 per account per 24 hours), creates and checks the key (24 hours from sending, same account, emails still match), and spends or drops a request — `includes/Engine/Storefront/GuestOrderClaimRequest.php` (new) [size: M]
- [x] T2 Add the "Confirm a guest order" email, HTML and plain, with a coloured button and sample data for WooCommerce's preview. Its action takes the order id; it creates the key as it sends, skips the weekly cap and its count, and drops the request when the send fails. Let `EmailQueue` hold and release its action — `includes/Engine/Emails/GuestOrderConfirmEmail.php` (new), `includes/Engine/Emails/templates/emails/yayloyalty-guest-order-confirm.php` (new), `includes/Engine/Emails/templates/emails/plain/yayloyalty-guest-order-confirm.php` (new), `includes/Engine/Emails/Emails.php`, `includes/Engine/Emails/EmailQueue.php`, `includes/Engine/Emails/LoyaltyEmail.php`, `apps/admin/src/pages/settings/EmailsTable.tsx` (its always-on tooltip named the adjust-points tick) [size: M]
- [x] T3 Make the form ask for the email: `claim()` claims at once only for an order already in the account or an email WooCommerce confirmed; otherwise it queues the email when the order matches and can still earn, and always answers with the one notice. Open the confirmation link, signed in or after signing in, and also while My Points is hidden, through `claim_order()`. Update the older claim suite to the new flow — `includes/Engine/Storefront/AccountClaimOrder.php`, `includes/Engine/Storefront/AccountMyPoints.php`, `tests/php/integration/Engine/Storefront/GuestOrderClaimConfirmTest.php` (new), `tests/php/integration/Engine/Earning/GuestOrderEarningTest.php`, `tests/integration/Storefront/ClaimGuestOrderTest.php` [size: M]
- [x] T4 Register the email and its shortcodes (message, order number, button) with YayMail — `includes/Integrations/YayMail/GuestOrderConfirmYayMailEmail.php` (new), `includes/Integrations/YayMail/GuestOrderConfirmShortcodes.php` (new), `includes/Integrations/YayMail/YayMailIntegration.php` [size: S] [after: T2]
- [x] T5 Update the knowledge docs: the claim's proof, the two meta keys, the email and its place outside the cap, the flow row, and that the free YayMail 4.4.9 starts without a licence — `docs/knowledge/architecture.md`, `docs/knowledge/helpers.md`, `docs/knowledge/integrations.md`, `docs/knowledge/e2e.md`, `docs/knowledge/testing.md` [size: S] [after: T3]

## Verify
- ✅ An account whose email was changed to a guest buyer's gets the notice, the order keeps no customer, and the email goes to the buyer (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ The confirmation link adds the order once and pays its points; a second opening, another account, a changed account email and a link 24 hours old add nothing (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ A missing, cancelled, too old (31 days with a limit of 30), already earned and another email's order all return the matching order's notice and send nothing; an order exactly 30 days old sends (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ A second request for one order within the hour, and an account's sixth in 24 hours, send nothing and return the same notice; after a failed send the next request sends (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ An email WooCommerce confirmed claims at once; after the account email changes it needs the link again (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ With a weekly cap of 3, three confirmation emails leave the next "Points earned" email unaffected, and a reached cap doesn't stop a confirmation email (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ The stored request and the queued action never contain the key itself (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ The order email's claim link, and an own order linked while earning was paused, are still paid at once (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ A shopper submits the form, sees the notice, opens the emailed link signed out, signs in, and sees the order's points on My Points (e2e) — proof: `yayh e2e run --grep "@P-25|@P-24|@smoke"` → 9 passed
- ✅ On WooCommerce 10.0.7 and 10.9.5, the form, the email and the link behave the same: run the flow once on each on the test site (manual) — proof: browser suite on a local mail catcher → every form, email and link case passed on 10.0.7 and 10.9.5; only deferred email on 10.0.7 could not be proven, as WooCommerce's own deferred emails do not arrive there either
- ✅ The HTML email shows a coloured button, fits a 375 px screen, and the plain email's link works; the settings screen has no on/off box and its preview shows order #1234 (manual) — proof: screenshots on the test site → dark button with white text, 375 px wide at 375, the plain link added the order, no on/off box, preview shows #1234
- ✅ With the free YayMail 4.4.9, the email uses its YayMail design while that template is on and WooCommerce's while it is off, with no raw shortcodes (manual) — proof: browser suite with YayMail 4.4.9 active → both designs arrived, no raw codes, and a subject code names the real order
- ✅ `yayh test run all` → exit 0 — proof: `yayh check --plan=P-25` → tests passed (unit 259, integration 455, js 97)
- ✅ `./scripts/run.sh build lite` → exit 0 — proof: `./scripts/run.sh build lite` → exit 0
- ✅ Eight claims sent at the same moment send at most five emails (manual) — proof: 8 browser tabs at once, 3 rounds → 5 each time (8 before the lock)
- ✅ Asked again after an hour, the first link works until the new email is out, and still does when that send fails (integration) — proof: `yayh test run integration` → OK, 455 tests
- ✅ A crashing mailer or a locked customer row shows the usual notice and costs no request (integration) — proof: `yayh test run integration` → OK, 455 tests

- ✅ A stranger who gave the email back doesn't hold off the buyer; an email not sent because the account email changed, or dropped by a held queue, costs no request; a refused link works again (integration) — proof: `yayh test run integration` → OK, 459 tests
- ✅ A confirmation link opened 8 times at once adds the order once with one order note (manual) — proof: curl, 8 parallel requests, 3 rounds → 1 earn row and 1 note each time (2 notes before the fix)

## Risks
- **Shoppers wait for an email** where the form used to pay at once. On a store with few visits the queue runs late, as every WordPress scheduled task does. A store whose email doesn't work can't use the form; the links in order emails depend on email too, but the order page's link doesn't.
- **A shopper whose order is too old or cancelled is told to check an email that never comes.** Saying why would reveal whose order it is.
- **Strangers can make the store email a buyer**, at most once an hour per order and 5 a day per account.
- **Data:** two new meta keys, nothing to migrate. Orders already claimed stay where they are, including any taken through the old form: the release note should say so.
- **Roll back** by reverting the PR, which reopens the hole. Links already sent stop working; the meta is ignored.
