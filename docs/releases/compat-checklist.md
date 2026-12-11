# Compatibility checklist

Run before every release, on the zips `scripts/run.sh` built, installed on [the zip site](../../tests/e2e/zip-site/). Made for [R-29](../roadmap/v1.1.1.md#r-29-compatibility-matrix-before-tagging).

## How to run it
- **Features are tested together.** One store has everything on, and one order crosses many features. Reset between scenarios, not between steps.
- **Only what was seen counts.** A pass needs the screen, order, ledger row or email looked at on the zip site. Reading code, a run on the source checkout or an older release never marks a cell.
- **Expected numbers come from the readme, roadmap items and briefs**, worked out before the run. Two sources that disagree is a question for the product owner.
- **A failure** is reproduced, then features are switched off one at a time until it passes, to name the pair that clashes.
- **Marks:** `pass`, `fail B-<n>`, `n/a`, `not run` (with why), `todo`.
- **Not covered by the matrix columns:** YayPricing on classic, YayCurrency on block, either in Lite. A pass there comes from part E.

## The everything-on store (Pro)
Tax 10% on products and shipping, prices without tax. Flat rate $7. Tee $40, Cap $25, Mug $12, all shipped. Merchant's coupon `SAVE5`, $5 off the cart.

| Feature | Setting |
|---|---|
| Purchase | 1 point per $1 |
| Sign-up, review | 100, 50 |
| First order | 200 points |
| Order count | 100 points at every 2nd order (repeat) |
| Spend milestone | 300 points at every $50 (repeat) |
| Birthday, social, renewal | 70, 30 (follow), 60 (replaces order points) |
| Any-match campaign | Order count 1, 10 points, when the shopper is a Wholesale customer **or** has spent $50 |
| Tiers (lifetime) | Bronze ×1, Silver from 600 ×1.25, Gold from 3000 ×1.5, Platinum from 5000 ×2 |
| Daily limit | 2000 |
| Referral | friend $10 off orders from $30, advocate 1000 points, held 14 days, other coupons allowed |
| Rewards | points discount 100 = $1; $5 coupon 200; 10% coupon 150, Silver and up; free shipping 100; free Mug 250 |
| Expiry | batch, 12 months |
| Design | every switch on, custom CSS with an `@import` and an outside image |

## Known, don't file again
BL-9 (a claimed guest order as a first order), BL-26 (reward label on orders and emails), BL-27 (removing a free reward's coupon from an order), BL-36 (guest launcher and conditional rewards), BL-48 (Custom CSS description), BL-52 (where the licence notice shows), BL-56 (a placed card on a cart that was empty at load), BL-57 (the points estimate at a wholesale price), BL-58 (a debug notice at the upgrade), BL-59 ("No points earned" beside earned points). In a partner: YayCheckout's coupon chips show raw codes.

## A. Screens
Each opens, saves, survives a reload, shows its empty and full state, fits 1280px and 375px, with no console or PHP error.

| Screen | Lite | Pro |
|---|---|---|
| Setup wizard | pass | pass |
| Dashboard | pass | pass |
| Customers, drawer, adjust points | pass | pass |
| Ledger | n/a | pass |
| Campaigns: list, add, create, edit, performance | pass | pass |
| Rewards: list, one editor per type, pause, archive, duplicate | pass | pass |
| Tiers | n/a | pass |
| Referral: Referrals, Approvals, Settings | n/a | pass |
| Tools: import, export | pass | pass |
| Settings › General | pass | pass |
| Settings › Expiry | pass | pass |
| Settings › Design | pass | pass |
| Settings › Emails | pass | pass |
| Order screen, Orders list, Reviews | pass | pass |
| Plugins row, Licenses (a placeholder key) | pass | pass |
| Activating a real licence, and it expiring, against the licence server | n/a | not run: outside HTTP is blocked, a person does it |
| Shop manager and customer access | pass | pass |
| Storefront: shop, product, cart, checkout, thank-you | pass | pass |
| My Points, Referrals | pass | pass |
| Launcher, guest and member | pass | pass |

## B. The matrix
Pro-only rows are `n/a` in Lite.

| Flow | Lite classic | Lite block | Pro classic | Pro block | Pro block + YayPricing | Pro classic + YayCurrency |
|---|---|---|---|---|---|---|
| Earn on a completed order | pass | pass | pass | pass | pass | pass |
| Points discount | pass | pass | pass | pass | pass | pass |
| Coupon reward | n/a | n/a | pass | pass | pass | pass |
| Free shipping reward | n/a | n/a | pass | pass | pass | pass |
| Free product reward | n/a | n/a | pass | pass | pass | pass |
| Tier multiplier | n/a | n/a | pass | pass | pass | pass |
| Friend's discount | n/a | n/a | pass | pass | pass | pass |
| Advocate payout | n/a | n/a | pass | pass | pass | pass |
| Full refund | pass | pass | pass | pass | pass | pass |
| Partial refund | pass | pass | pass | pass | pass | pass |
| Subscription renewal | n/a | n/a | pass | pass | pass | pass |
| Daily limit | n/a | n/a | pass | pass | pass | pass |
| Visibility switches | pass | pass | pass | pass | pass | pass |
| Placements | pass | pass | pass | pass | pass | pass |
| **Upgrade from 1.1.0 with data** (Pro, then Lite) | pass | pass | pass | pass | n/a | n/a |

## C. Scenarios

### 1. One customer's life
The advocate owns a referral link. All numbers are for the everything-on store.

| # | Step | Expected | Block | Classic | Block, HPOS off |
|---|---|---|---|---|---|
| 1.1 | Open the link as a guest, register | 100 points, Bronze, listed as the advocate's friend | pass | pass | pass |
| 1.2 | Staff add 1000 points, with notify, not counted toward the tier | balance 1100, still Bronze, the email arrives | pass | pass | pass |
| 1.3 | Cart: 2 Tees and a Cap ($105), `SAVE5`, friend's discount, $5 reward, free Mug, free shipping, 500 points | discounts $25, shipping $0, tax $8, **total $88**, Mug at $0, 50 points left | pass | pass | pass |
| 1.4 | Remove every paid item, then add them back | the Mug never stays alone in the cart, the total is $88 again after re-picking what was dropped | pass | pass | pass |
| 1.5 | Remove the friend's discount, change a quantity and back | it stays off in this session; the total is $99 | pass | pass | pass |
| 1.6 | New session, pay with the friend's discount back | order total $88, 1050 points spent, 50 left | pass | pass | pass |
| 1.7 | Complete the order | +80 purchase, +200 first order, +300 spend ($50); no tier note (×1 changes nothing); the customer is Silver (680) afterwards | pass | pass | pass |
| 1.8 | Compare the numbers everywhere | cart, order, email, My Points, launcher, ledger, drawer, dashboard agree | pass | pass | pass |
| 1.9 | Advocate | held 14 days, then 1000 once approved | pass | pass | pass |
| 1.10 | Second order, one Tee ($40, total $51.70) | ×1.25: 50 purchase, 125 order count, 375 for the $100 spend step ($139.70 spent) | pass | pass | pass |
| 1.11 | Refund half of the first order ($44) | 40 purchase points and the second order's 375 for the $100 spend step back ($95.70 left), first-order bonus kept, the points spent returned by their share | pass | pass | pass |
| 1.12 | Refund the rest | everything earned on it is gone, everything spent on it is back; the second order keeps its 50 purchase and 125 order count points | pass | pass | pass |
| 1.13 | Delete that refund | what it reversed comes back | pass | pass | pass |

### 2. Subscriptions, tiers and the limit

| # | Step | Expected | Mark |
|---|---|---|---|
| 2.1 | Gold customer's renewal completes | 60 × 1.5 = 90 renewal points and no order points; milestones still pay | pass |
| 2.2 | The tier changes between placing and completing | still ×1.5 | pass |
| 2.3 | The campaign's condition fails | order points instead, and a note saying why | pass |
| 2.4 | The daily limit is used up | 0 points, no order points either (BL-50), and a note saying why | pass |
| 2.5 | Early renewal from My Account | the same as 2.1 | pass |
| 2.6 | A failed payment, retried | paid once, at the tier held at the payment that succeeds | pass |
| 2.7 | Full refund | exactly 90 back | pass |

### 3. The 1.1.1 changes, crossing each other

| # | Step | Expected | Mark |
|---|---|---|---|
| 3.1 | Four placements as shortcode, block, Elementor, Bricks and Divi, on one page | the same content in all; title and part options work the same | pass |
| 3.2 | Two placed cards and the built-in one, apply 100 points in one | one $1 discount; all cards, the totals and the launcher agree without a reload | pass |
| 3.3 | Every Design switch off | built-in elements gone, placements stay, both warnings show, My Points address lands on the dashboard | pass |
| 3.4 | Points applied, then the cart card switched off | the discount stays, removable as a coupon | pass |
| 3.5 | Custom CSS | styles the launcher and placed cards on block and classic themes; outside lines removed and listed; nothing on a page without loyalty elements | pass |
| 3.6 | Remove the licence key | storefront empty, orders, sign-ups and reviews earn 0, no email, notice on Plugins (BL-52) | pass |
| 3.7 | During the pause: complete an earlier order, let a payout fall due, refund another, deactivate and reactivate | refund takes points back; nothing else moves | pass |
| 3.8 | Put the key back | the earlier order earns once, the payout is paid once, queued emails go out, pause-time orders earn nothing | pass |
| 3.9 | Expired key | everything works | pass |
| 3.10 | Export a customer with a tier, a referral, redemptions and an open order | every section of the R-9 brief is there | pass |
| 3.11 | Erase them, complete and refund the open order, use their old referral code | store totals unchanged, "Erased customer", new record stays 0, old code credits nobody; a second erase does nothing | pass |
| 3.12 | Import, adjust, expire, remind, save a segment, export | each lands in the ledger once | pass |

### 4. Lite and moving between versions

| # | Step | Expected | Mark |
|---|---|---|---|
| 4.1 | Lite: earn, spend, refund, with placements, switches, expiry, import and privacy on | works on both checkouts, no Pro feature shown | pass |
| 4.2 | Pro 1.1.0 store upgraded by upload | same balances, ledger, tier, held referral, rewards and storefront | pass |
| 4.3 | Lite 1.1.0 store upgraded by upload | same balances, ledger and storefront | pass |
| 4.4 | Lite → Pro → Lite → Pro | nothing lost; Pro rows kept in Lite | pass |

## D. New in 1.1.1

| Promise | Proved by | Mark |
|---|---|---|
| R-8 Launcher and My Points list only the rewards the shopper qualifies for | 1.8, with the Silver-only reward | pass |
| R-9 Privacy export and erase | 3.10, 3.11 | pass |
| R-15 First order, order count and spend milestones pay and reverse | 1.7, 1.10, 1.11, 1.12 | pass |
| R-24 Custom CSS | 3.5 | pass |
| R-25 One tier per order; a skipped renewal earns order points | 1.7, 1.10, 2.1-2.4 | pass |
| R-26 Friend's discount stays off; paused Pro; queued emails | 1.5, 1.6, 3.6-3.9 | pass |
| R-27 Display switches | 3.3, 3.4 | pass |
| R-28 Placements | 3.1, 3.2 | pass |
| B-4 Approving a referral never shows a false error | 1.9 | pass |
| B-5 Adjusting with notify never shows a false failure | 1.2 | pass |
| B-6 Duplicate a paused reward, create one paused | A, Rewards | pass |
| B-7 A failed background refresh keeps the screen and unsaved edits | A, Campaigns | pass |
| B-8 A free product never stays alone in the cart | 1.4 | pass |

## E. Other Yay plugins
Beyond the R-29 brief, except YayPricing and YayCurrency. Each repeats steps 1.3, 1.7 and 1.12.

Seen on the way, in the partners: YayPricing 3.6.0 on WooCommerce 11.3.1 answers the first load of the block checkout with "Your cart changed during checkout" (a reload clears it; the same with YayLoyalty off), and YayCheckout 1.0.0 hides Place order or the address in every free layout but Live receipt (the same with only WooCommerce active). YayCheckout was tested on Live receipt.

| Setup | Expected | Mark |
|---|---|---|
| YayPricing alone, block | a cart rule and a loyalty-condition rule apply; the free Mug stays $0; points follow the discounted total | pass |
| YayCurrency alone, classic, second currency | discounts converted once; points counted in the store currency; the refund returns the same points | pass |
| YayMail 4.4.8 | each loyalty email opens in the editor and arrives in its design | pass |
| YayMail Pro 4.4.9 | activates beside YayLoyalty with no error | pass |
| YayExtra | a paid option earns points and is discounted | pass |
| YayWholesale | a wholesale price and role earn and spend correctly | pass |
| YayCheckout | redeem card and friend's discount work on its checkout | pass |
| All six at once, Pro | the big order by a referred friend at a wholesale price, with `SAVE5`, every reward, a paid option and YayPricing's rules, in euros: €57.20, 565 points, and the refund returns 1100; no error; the YayCommerce menu keeps every plugin | pass |
| All six at once, Lite | earn, spend, refund | pass |

## Runs

| Release | Build | Date | Site | Result |
|---|---|---|---|---|
| 1.1.1 | rc.1, `dev-1.1.1` at `71f80d8c`. Pro sha256 `e3746282…bee614ac`, Lite `e77dfeab…512566e1` | 2026-12-10 | WordPress 7.2, WooCommerce 11.3.1, HPOS | Every part run in both editions. Five failures: B-9 to B-13. |
| 1.1.1 | rc.2, rc.1 plus the fixes of B-9 to B-13 (not merged yet). Pro sha256 `54d6fd69…f7bfca04`, Lite `4ba4790e…a33318f5` | 2026-12-10 | the same | No open failure. Rerun: the five failed screens, the big order with its refund on block and classic checkout (Pro), and earn, spend and refund (Lite). |
| 1.1.1 | rc.3, rc.2 plus the fixes of B-14 to B-17 (not merged yet). Pro sha256 `c6a24782…6665867a`, Lite `9bd5b790…950a48a9` | 2026-12-11 | the same, reinstalled | No open failure. Rerun: each new fix in the browser (Pro, and Lite after a downgrade), the big order with its refund on block and classic checkout (Pro), Lite's setup wizard, earn, spend and refund. |
| 1.1.1 | **rc.4, final**: `dev-1.1.1` at `c4dbf09e`, every fix merged. The code is rc.3's; only the version differs. Pro sha256 `512003f5db8b60f050fb2abac2431c970cbe61c1cbceaf2cea0e72b822fe5eb5`, Lite `7e83adb995fdfad28a8deb643b50eacb22d844686b4a05f14e4c615936c7d84c` | 2026-12-11 | the same, reinstalled | No open failure. Rerun: both editions upgraded from 1.1.0 by upload (same balances and ledger); every admin screen at 1280px and 375px; the big order with its refund on block and classic checkout (Pro); all six partner plugins with Pro, then with Lite; the licence pause; a referral payout held since 1.1.0; Lite's loop and setup wizard. The other marks stand from rc.1 to rc.3. Left open: a debug notice at the upgrade, also in 1.1.0 (BL-58). |
