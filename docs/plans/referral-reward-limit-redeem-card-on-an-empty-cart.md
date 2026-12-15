---
id: P-21
title: Referral reward limit, redeem card on an empty cart, wholesale points estimate
status: done
from: 
roadmap: 
design:
picture: confirmed 2026-12-15
mockup:
type: feat
branch: feat/p-21-referral-cap-and-last-1-1-1-notes
pr:
editions: [pro, lite]
created: 2026-12-15
---
# P-21 Referral reward limit, redeem card on an empty cart, wholesale points estimate

<!-- yay:links -->
[branch `feat/p-21-referral-cap-and-last-1-1-1-notes`](https://github.com/YayCommerce/YayLoyalty/tree/feat/p-21-referral-cap-and-last-1-1-1-notes)
<!-- /yay:links -->

## Goal
The last backlog notes the product owner wanted in 1.1.1 (2026-12-15): an advocate is rewarded for at most 5 referrals (Pro, BL-8), a placed redeem card shows up when a product is added to an empty cart (BL-56), the product page's points estimate follows the YayWholesale price (BL-57), and a duplicated table check goes (BL-11).

## Decisions
- D1 The limit is a setting, default 5, and 0 means none. It counts an advocate's referrals still `rewarded`, for life; one clawed back in full frees its place (user).
- D2 It applies to existing stores and advocates right after the update; points already paid stay (user). Read from the live settings, not the referral's terms.
- D3 The friend keeps the discount past the limit (user).
- D4 It is checked when the first order qualifies, so the advocate is told at once, and again at payout under the advocate's row lock, since other held referrals may be paid meanwhile (developer).
- D5 Approving past the limit is refused and leaves the referral on hold; the hold's end rejects it (developer).
- D6 The estimate uses the price YayWholesale shows on the page. A cart under the role's minimum pays the normal price and so earns more than the estimate (user).
- D7 `v1.1.1` was not sent to anyone, so its tag is deleted and made again on the new release commit (user).
- D8 BL-17 and BL-38 stay as they work today. BL-3, BL-5, BL-10, BL-12 and BL-24 are dropped (user).

## Picture
- Referral › Settings has "Most rewarded referrals per advocate", 5 by default.
- My Account › Referrals counts "Rewarded 3 / 5". At 5 the offer reads "Give $10" and says new referrals earn no points; a later one reads "Reward limit reached".
- An empty cart still shows no card. Adding a product without leaving the page brings it in.
- A wholesale customer at 40% off a $100 product reads 60 points, and earns 60.

## Tasks
- [x] T1 Use `RedemptionsTable::exists()` — `includes/Repositories/RedemptionRepository.php` [size: S]
- [x] T2 Print the placed card's empty wrapper and assets on an empty cart, hidden while empty; builders keep their placeholder — `includes/Engine/Storefront/RedeemCard.php`, `assets/storefront/redeem.css`, `includes/Integrations/PageBuilders/PlacementWidgets.php` [size: S]
- [x] T3 `yayloyalty_product_estimate_price`, answered by a YayWholesale integration — `includes/Engine/Points/ContextFactory.php`, `includes/Integrations/YayWholesale/YayWholesaleIntegration.php` (new), `includes/YayLoyalty.php` [size: S]
- [x] T4 `max_rewards` and the `advocate_limit` reject reason, in settings, lifecycle, payout, approvals, My Account and Ways to earn — `includes/Pro/Referrals/`, `includes/Pro/Storefront/`, `apps/admin/src/pro/referral/` [size: M]

## Verify
- [x] The fifth referral is paid, a sixth rejected, a reversed one doesn't count, and 0 pays all (integration)
- [x] A held referral is rejected when the limit filled during its hold (integration)
- [x] Two payouts to one advocate at the same moment, with one place left: one paid, one rejected, one ledger row, 6 rounds (two WP-CLI processes, 2026-12-15)
- [x] Approve past the limit answers 409 and leaves the referral on hold (integration)
- [x] The setting saves and reloads (e2e)
- [x] The card appears after the classic and the block add-to-cart button, with no page load (e2e); for a guest too (by hand, 2026-12-15)
- [x] With YayWholesale 1.2.4 at 40% off: $100 reads 60 points, variations at $50 and $200 read 30 and 120, the cart totals $60 and a $60 order earns 60. A retail customer and a guest read the sale price's 90 (by hand, 2026-12-15)

## Risks
- A 1.1.0 store whose advocates already have 5 rewarded referrals stops paying them after the update. The changelog says so, and 0 restores the old behaviour.
- Pages with a placed card load its stylesheet and script on an empty cart too.
