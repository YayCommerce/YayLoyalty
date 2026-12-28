---
area: e2e
updated: 2026-12-28
updated_ref: 1b1810f7
covers: [tests/e2e/]
---

# E2E

> Update when: the wp-env setup, the seed, a fixture or the gate bypass changes, or a flow gets a spec.

## Running

| Do | Command |
|---|---|
| Install (once) | `yayh run e2e-install` (the package is installed with `--ignore-workspace`; it isn't a pnpm workspace member) |
| Start or restart the site | `yayh e2e env start` (Docker; dev site :9190, tests site :9191 for the PHP integration suite) |
| All specs | `yayh e2e run` |
| One flow | `yayh e2e run --grep @flow-redeem-block-checkout` |
| WP-CLI in the site | `yayh e2e cli wp …` |
| Wipe and reseed | `yayh e2e env reset` |

The site runs this checkout with `YAYLOYALTY_IS_DEVELOPMENT` false, so it serves `assets/dist/`: run `./scripts/run.sh build pro` first, and again after SPA or storefront CSS changes. A Lite build left in `assets/dist/` (for example after `./scripts/run.sh release lite`) fails the Pro admin specs. WordPress 7.1.3, WooCommerce 11.2.1, PHP 8.2, block theme, block Cart and Checkout pages, HPOS **on**, WooCommerce's default for a new site, with sync off (`post.php?post=<id>&action=edit` still opens an order: it redirects to the HPOS order screen). Check with `yayh e2e cli wp option get woocommerce_custom_orders_table_enabled`; to test the other mode, `wp wc hpos sync` then `wp wc hpos disable` (and `enable` back).

`tests/e2e/mu-plugins/yayloyalty-e2e-gateway.php` is a test payment gateway: set the `yayloyalty_e2e_gateway` option to `decline`, `approve` or `leave` (back to the shop with the order still Pending, as from an off-site payment page) and it is the store's only one, each charge appended to `yayloyalty_e2e_charges`; delete the option afterwards. Both sites load `tests/e2e/mu-plugins/yayloyalty-e2e-memory.php` (a mapping), which raises PHP's 128 MB to 256M: every WP-CLI command runs WooCommerce's CLI runner, which builds data for every REST route (WordPress and WooCommerce alone peak near 119 MB, YayLoyalty adds about 12), and `wp-env start` activates the plugin before it writes the `config` constants, so `WP_MEMORY_LIMIT` there can't help.

## Seed (`tests/e2e/bin/setup-env.sh`, after every start and reset)

- Users `admin`/`password` and `customer`/`password` (Jane Smith, `customer@example.com`, billing address in San Francisco).
- `e2e-simple-product`: $10, **virtual**, so checkout needs no shipping zone. USD, US:CA, COD on, pretty permalinks.
- The free-reward spec adds its own shippable product, a $7 flat rate on the "Rest of the world" zone and the customer's shipping address, and archives its rewards afterwards (a claimed reward can't be deleted, so each run names its own).
- `yayloyalty_setup_completed` = 1, so the first-run wizard doesn't cover the admin screens.
- The licence placeholder (see Gates).
- The plugin's own installer seeds the built-ins: purchase 1 point per $1, signup 100, review 50, and the "Points discount" reward (100 points = $1, min 100, `auto_max`).

`wp user create` users get no signup points (signup awards self-registration only), so `customer` starts at 0.

## Zip site (`tests/e2e/zip-site/`)

A second wp-env site, http://localhost:9290, for testing a built zip as a store installs it: no checkout is mapped in, so it never runs unbuilt code. `tests/e2e/zip-site/install.sh <zip name in release/> [partner zips in release/partners/]` **wipes its database and captured emails**, installs the zip and seeds it. Outside HTTP is blocked, so nothing reaches a licence server.

- Emails can be asserted there: `mu-plugins/mail-capture.php` writes each one to `wp-content/uploads/qa-mail/*.json`. Loyalty emails wait in Action Scheduler; run `wp action-scheduler run --force` first.
- Specs against it run without `yayh`, which always points the browser at the checkout's own site: from `tests/e2e`, `E2E_SITE_DIR=zip-site E2E_PLUGIN=yayloyalty-pro E2E_BASE_URL=http://localhost:9290 ./node_modules/.bin/playwright test`.
- The integration tests site keeps orders as posts, so a bug that only HPOS has doesn't show there; this site runs HPOS.
- What to run on it before a release: [the compatibility checklist](../releases/compat-checklist.md).

## Fixtures

- `fixtures/test.ts`: `test`, `expect`, `wp()` (WP-CLI in the dev site) and `customerPage`. Admin is the default storage state.
- `fixtures/loyalty.ts`:
  - `userId(login)`, `balanceOf(id)`, `pendingOf(id)`: read through the admin REST route.
  - `adjustPoints(id, points)`, `setBalance(id, points)`: write through `POST /yayloyalty/v1/customers/{id}/adjust`, so `LedgerService` writes as it does for an admin. Never insert ledger rows.
  - `emptyCart(id)`: drops the persistent cart **and** the WooCommerce session, where a points intent from an earlier test otherwise survives.
- Tags: every test carries `@flow-<slug>`; the smoke spec carries `@smoke`. A plan's or bug's spec adds `@P-<n>` / `@B-<n>`.

## Gates and how the site gets past them

- **Licence:** the Pro tree is present, and AdminShell shows its "Activate Licenses" page instead of the SPA until `yayloyalty_license_key` and `yayloyalty_license_info` are stored (`vendor-prefixed/src/Menu/PluginSubmenu.php`, `LicenseState::allows_features`). The seed stores a placeholder key and `{"license":"valid","expires":"lifetime"}`. `WP_HTTP_BLOCK_EXTERNAL` in `.wp-env.json` keeps the placeholder from ever reaching the licence server.
- **Edition:** the SPA is the Pro build, so the Pro screens (campaign and reward editors, batch expiry) are what the specs see.
- **Earning gates:** the launcher and the redeem card hide for a paused program or an excluded role (`ProgramGate`).

## Traps

- To change the site language, write the `.mo` files in one WP-CLI command and set `WPLANG` in the next: WordPress silently keeps the old language when the new one wasn't installed as the command started.
- With the real WooCommerce Subscriptions installed in the dev site, `renewal-campaign.spec.ts` uses it instead of its mu-plugin stand-in (an mu-plugin loads first, and Subscriptions' unguarded `wcs_order_contains_renewal` would then fatal the site). A stand-in left behind by an aborted run must be deleted from `wp-content/mu-plugins/` by hand.
- A Lite build left in `assets/dist/` by `./scripts/run.sh release lite` turns every Pro admin route into the SPA's 404 page: rebuild with `./scripts/run.sh build pro`.
- The WordPress login page focuses the username field on a timer; `fixtures/auth.setup.ts` waits for that focus before typing, or the password lands in the username field.
- The launcher panel is `aria-modal`: while it's open the trigger leaves the accessibility tree, so read its state through `[data-yl-open]`.
- The redeem card prints `$5 off`, not `$5.00 off`; the order totals print `$5.00`.
- On-hold orders from an aborted run keep counting in the customer's pending total; assert pending relative to `pendingOf()`.
- Another plugin's wp-env running commands at the same time can stall `wp-env run` for minutes. Re-run once it's quiet.
- `yayh` checks the site over localhost; inside a network sandbox it reports the site down.
- The free YayMail 4.4.9 is installed the same way as Elementor below, and left inactive; its spec activates it and deletes the layouts YayMail stored (`yaymail_template` posts), so each test starts like a new store.
- Elementor 4.4.0 is installed in the dev site only (`env.development.plugins` in `.wp-env.json`), and the seed leaves it inactive. Its spec activates it, sets `elementor_onboarded` and deletes the `elementor_activation_redirect` transient (otherwise the next admin page is Elementor's onboarding wizard), and deactivates it after. The tests site has no builder, which the page builder integration tests rely on.
- `sendmail: can't connect` on stderr is harmless: the site has no mailer, so emails can't be asserted here.

## Flows

| flow | actor | priority | coverage | source |
|---|---|---|---|---|
| General settings save and reload | admin | important | `specs/settings-general.spec.ts` @flow-settings-general | `apps/admin/src/pages/settings/GeneralSettingsPage.tsx` |
| Adjust a customer's points | admin | critical | `specs/customer-adjust-points.spec.ts` @flow-customer-adjust-points | `apps/admin/src/pages/customers/components/CustomersAdjustPointsDialog.tsx` |
| Expired session: Save keeps the edits, the login popup works on the page and over the Adjust points dialog | admin | critical | `specs/session-expired.spec.ts` @P-41 @flow-session-expired (logs out by clearing the browser's cookies, so the shared admin session stays valid) | `apps/admin/src/lib/api/session-notice.tsx` |
| Redeem points at block cart and checkout; a discount that changed since the page was drawn stops the order once | customer | critical | `specs/redeem-block-checkout.spec.ts` @P-56 @flow-redeem-block-checkout | `includes/Engine/Redemption/Adapters/StoreApiAdapter.php` |
| Redeem points at classic cart and checkout; a discount that changed since the page was drawn stops the order once | customer | critical | `specs/redeem-classic-checkout.spec.ts` @P-56 @flow-redeem-classic-checkout | `includes/Engine/Redemption/Adapters/ClassicCheckoutAdapter.php` |
| A declined payment keeps the points discount; the retry spends once, on classic, block and the Pay page | customer | critical | `specs/redeem-declined-payment.spec.ts` @P-26 @flow-redeem-declined-payment | `includes/Engine/Redemption/RedemptionService.php`, `Adapters/` |
| Earn on a completed order, seen in My Points | customer | critical | `specs/earn-on-completed-order.spec.ts` @flow-earn-on-completed-order | `includes/Engine/Earning/Listeners/OrderListener.php` |
| Launcher opens, closes, hides for excluded roles | customer | important | `specs/launcher.spec.ts` @flow-launcher | `includes/Engine/Storefront/Launcher.php` |
| Free shipping and free product rewards at block checkout, and removing the free line | customer | critical | `specs/redeem-block-checkout.spec.ts` @P-10 @flow-redeem-block-checkout | `includes/Engine/Redemption/RewardCartLines.php`, `RewardShipping.php` |
| Add a free product reward from the catalog, which lists only products it can give | admin | important | `specs/reward-editor.spec.ts` @P-11 @P-22 @flow-reward-editor | `apps/admin/src/pro/rewards/editor/RewardEditor.tsx` |
| Redeem card below the minimum | customer | important | `specs/redeem-block-checkout.spec.ts` @flow-redeem-block-checkout | `includes/Engine/Storefront/RedeemCard.php` |
| Redeem card for a guest | guest | minor | candidate | `includes/Engine/Storefront/templates/redeem-card.php` |
| Setup wizard completes on a Vietnamese site with an English admin: untouched point names aren't stored, typed ones are, Settings and My Points agree | admin, customer | important | `specs/setup-wizard.spec.ts` @P-54 @flow-setup-wizard (writes a small Vietnamese translation, removed after) | `apps/admin/src/components/setup-wizard/SetupWizardModal.tsx` |
| Setup wizard exit never reopens | admin | minor | candidate | `apps/admin/src/components/setup-wizard/SetupWizardModal.tsx` |
| Expiry settings save with confirmation | admin | important | candidate | `apps/admin/src/pages/settings/ExpirySettingsPage.tsx` |
| Design settings save and reset | admin | minor | candidate | `apps/admin/src/pages/settings/DesignSettingsPage.tsx` |
| Email settings and weekly throttle | admin | important | candidate | `apps/admin/src/pages/settings/EmailsSettingsPage.tsx` |
| Campaign condition match (any/all) saves and reloads | admin | important | `specs/campaign-condition-match.spec.ts` @flow-campaign-condition-match | `apps/admin/src/pro/conditions/ConditionListEditor.tsx` |
| Referral settings save and reload | admin | important | `specs/referral-settings.spec.ts` @flow-referral-settings | `apps/admin/src/pro/referral/settings/ReferralSettingsPage.tsx` |
| My Account → Referrals: the offer, Copy link puts the link on the clipboard, no horizontal scroll at 375px | customer | important | `specs/referral-account.spec.ts` @flow-referral-account | `includes/Pro/Storefront/AccountReferrals.php` |
| Referral approvals: approve pays, reject with a reason, the advocate's drawer shows their link, approving two updates the drawers and Dashboard already seen | admin | important | `specs/referral-approvals.spec.ts` @flow-referral-approvals | `apps/admin/src/pro/referral/approvals/ApprovalsTab.tsx` |
| Referred friend's discount in classic and block totals, not under the minimum; an unpaid order holds it with a notice, and the same cart placed again keeps it | customer (a fresh friend per test, logged in by form) | critical | `specs/referral-checkout.spec.ts` @P-4 @P-44 @flow-referral-checkout | `includes/Pro/Referrals/ReferralCartSync.php`, `ReferralUnpaidNotice.php` |
| Social campaign create: network, action, share link and points save and reload | admin | important | `specs/campaign-social.spec.ts` @flow-campaign-social | `apps/admin/src/pro/campaigns/editor/CampaignEditorEarnSocial.tsx` |
| Social claim from My Points: pays once, redirects to the network, Earned after, guest and excluded customers get no claim | customer (a fresh one per test, logged in by form), guest | important | `specs/social-claim.spec.ts` @flow-social-claim | `includes/Pro/Social/SocialClaim.php` |
| Guest order claim link: register from the order page, land on My Points with the points; another email is refused | guest, customer | critical | `specs/guest-order-claim.spec.ts` @flow-guest-order-claim | `includes/Engine/Storefront/GuestOrderInvite.php`, `includes/Engine/Storefront/AccountClaimOrder.php` |
| Renewal campaign: card with WooCommerce Subscriptions, earns per renewal order, replaces order points, refunds claw back | admin | important | `specs/renewal-campaign.spec.ts` @flow-renewal-campaign (installs its own mu-plugin stand-in for WooCommerce Subscriptions; the last test skips while another one is active) | `includes/Pro/Renewals/RenewalTriggers.php` |
| Tier at placement: a Gold customer's block-checkout order, completed on the order screen, pays order and milestone points at Gold with the tier note | admin, customer (a fresh one, logged in by form) | critical | `specs/order-tier-awards.spec.ts` @flow-order-tier-awards (turns tiers on with the seeded Gold, off after) | `includes/Pro/Services/OrderTierSnapshot.php` |
| Early renewal from My Account ("Renew now" → block checkout's "Renew subscription"): the renewal keeps the tier held when placed, and a replacing campaign that misses earns order points once with the note | admin, customer (a fresh one, logged in by form) | important | `specs/order-tier-awards.spec.ts` @flow-order-tier-early-renewal (skips unless the real WooCommerce Subscriptions is active; it isn't in the repo or CI) | `includes/Pro/Services/OrderTierSnapshot.php`, `includes/Pro/Renewals/RenewalTriggers.php` |
| Tools import: preview errors, apply, re-upload applies nothing; a semicolon file's errors CSV imports once fixed | admin | critical | `specs/tools-import.spec.ts` @P-51 @flow-tools-import | `apps/admin/src/pages/tools/ToolsImportCard.tsx` |
| Campaign create, edit, pause | admin | important | candidate | `apps/admin/src/pro/campaigns/editor/CampaignEditor.tsx` |
| Reward create and edit | admin | important | candidate | `apps/admin/src/pro/rewards/editor/RewardEditor.tsx` |
| Customer drawer, ledger and activity tabs | admin | important | candidate | `apps/admin/src/pages/customers/drawer/CustomerDrawer.tsx` |
| Dashboard renders | admin | minor | candidate | `apps/admin/src/pages/dashboard/DashboardPage.tsx` |
| Claim a guest order from My Points: same notice for any number, nothing added until the emailed link is opened and signed in | customer (a fresh one, logged in by form), guest | critical | `specs/guest-order-claim.spec.ts` @flow-guest-order-claim-form | `includes/Engine/Storefront/AccountClaimOrder.php`, `includes/Engine/Storefront/GuestOrderClaimRequest.php` |
| Product page earn message (block theme) | guest, customer | important | candidate | `includes/Engine/Storefront/ProductEarnMessage.php` |
| Thank-you page points | customer | important | candidate | `includes/Engine/Storefront/ThankYouPoints.php` |
| My Points history filters and CSV | customer | minor | candidate | `includes/Engine/Storefront/AccountMyPoints.php` |
| Signup awards points (logged-out registration) | guest | important | candidate | `includes/Engine/Earning/Listeners/SignupListener.php` |
| Remove a loyalty coupon from an order, restore or keep points | admin | important | candidate (restore: `tests/integration/Engine/Redemption/ReversalTest.php`) | `includes/Engine/Admin/OrderCouponRemoval.php` |
| Grant missing points from the order screen | admin | important | candidate (REST: `tests/integration/Earning/OrderPointsGrantTest.php`) | `includes/Engine/Admin/OrderMissingPoints.php` |
| Orders list points column and Missing filter | admin | minor | candidate | `includes/Engine/Admin/OrderMissingPoints.php` |
| Review reversal note in the Reviews table | admin | minor | candidate | `includes/Engine/Admin/ReviewPointsNote.php` |
| Elementor widgets: editor panel and preview, live page matches the shortcodes | admin, customer | important | `specs/page-builder-elementor.spec.ts` @flow-page-builder-elementor | `includes/Integrations/PageBuilders/Elementor/` |
| Ready email designs in YayMail: defaults, library, pick and save, a stored layout stays, Reset | admin | important | `specs/yaymail-designs.spec.ts` @flow-yaymail-designs | `includes/Integrations/YayMail/Designs/`, `includes/Pro/Integrations/YayMail/Designs/` |
| Shortcodes and blocks render | guest, customer | minor | integration: `tests/php/integration/Engine/Storefront/PlacementsTest.php` | `includes/Engine/Storefront/Placements.php` |
| Two placed redeem cards stay in sync on the classic cart and block checkout | customer | critical | `specs/placement-options.spec.ts` @flow-placed-redeem-cards | `assets/storefront/redeem.js`, `includes/Engine/Storefront/RedeemCard.php` |
| Two placed referral links: each Copy link copies and says Copied on its own, no horizontal scroll at 375px | customer | important | `specs/placed-referral-tier.spec.ts` @flow-placed-referral-tier | `includes/Pro/Storefront/assets/referral-link.js`, `includes/Engine/Storefront/Placements.php` |
| Completing an order awards points | admin | critical | unit: `tests/integration/Earning/PurchaseLifecycleTest.php` | `includes/Engine/Earning/Listeners/OrderListener.php` |
| Refund, cancel or trash reverses points | admin | critical | unit: `tests/integration/Earning/ReversalFlowTest.php` | `includes/Engine/Earning/Listeners/OrderReversalListener.php` |
| Review approval awards and unapproval reverses | admin | important | unit: `tests/integration/Earning/SignupReviewFlowTest.php` | `includes/Engine/Earning/Listeners/ReviewListener.php` |
| Loyalty emails sent | system | important | unit: `tests/integration/Emails/PointsEarnedEmailTest.php` | `includes/Engine/Emails/Emails.php` |
| Expiry job expires and reminds | system | important | unit: `tests/integration/Engine/Expiry/ExpiryRemindersTest.php` | `includes/Engine/Expiry/ExpiryRunner.php` |
