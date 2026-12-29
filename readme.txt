=== YayLoyalty — Points and Rewards for WooCommerce ===
Contributors: yaycommerce
Tags: loyalty, points, rewards, woocommerce, discount
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Loyalty program plugin for WooCommerce: customers earn points and spend them as a discount.

== Description ==

YayLoyalty adds a points and rewards program to your WooCommerce store. Customers earn points when they shop, sign up and review your products, then spend them on money off a later order.

= Earn points =

* **Purchases**: points for every order, at a rate you set (for example 1 point per $1). Choose whether the rate counts the subtotal or the total and how fractions round.
* **Sign-ups**: a one-time welcome bonus when a customer creates an account.
* **Product reviews**: points for an approved review.
* Points from an order are added when the order completes, and taken back automatically when it is refunded, cancelled or trashed.

= Spend points =

* **Flexible discount**: customers choose how many points to use on the cart or checkout page and get the matching amount off. You set the value of a point and the minimum to redeem.
* Works with both the classic and the block-based Cart and Checkout.

= Show customers their points =

* A **My Points** tab in My Account with the balance, ways to earn and redeem, and the points history, which customers can export as CSV.
* A floating **rewards launcher** on your store, styled from the Design settings, with a version for guests that invites them to join.
* A **"You'll earn X points"** message on product pages and the points earned on the order-received page.
* **Blocks and shortcodes** to place the points balance, "Ways to earn" and "Ways to redeem" anywhere: `[yayloyalty_balance]`, `[yayloyalty_ways_to_earn]` and `[yayloyalty_ways_to_redeem]`, plus `[yayloyalty_redeem]` for the redeem card.

= Manage the program =

* A dashboard with points issued and redeemed, and the value of the points customers still hold.
* A customer list with each customer's balance and ledger, and manual point adjustments with a note.
* Points expiry after a period of inactivity, with a reminder email before points expire.
* Four WooCommerce emails: points earned, points adjusted, points expiring soon and points expired. They can be customized with YayMail, whose template library includes two ready designs for the points earned email.
* Compatible with YayCurrency (multi-currency) and YayPricing, and with WooCommerce High-Performance Order Storage.

= YayLoyalty Pro =

YayLoyalty Pro is a separate plugin that replaces this one and keeps all of its data. It adds a referral program (a friend's first-order discount, points for the referrer after a hold, approvals, and a Referrals tab in My Account with each customer's link), birthday, first-order, order-count and spend-milestone campaigns, campaign conditions, coupon, free-shipping and free-product rewards, batch expiry, daily earning limits, customer segments and more emails. Everything in this plugin works without it.

== Installation ==

1. Install and activate WooCommerce.
2. In WordPress, go to Plugins > Add New, search for "YayLoyalty" and click Install, then Activate. Or upload the plugin folder to `/wp-content/plugins/` and activate it on the Plugins screen.
3. Go to YayCommerce > YayLoyalty. The setup wizard names your points, sets how customers earn and spend them, and styles the rewards launcher.
4. Fine-tune earning under Campaigns and the discount under Rewards at any time.

== Frequently Asked Questions ==

= Does YayLoyalty need WooCommerce? =

Yes. YayLoyalty is a WooCommerce extension and does nothing without it.

= Does it work with the block-based Cart and Checkout? =

Yes. The redeem card works in the classic shortcode Cart and Checkout and in the Cart and Checkout blocks.

= Does it work with Elementor, Bricks or Divi? =

Yes. Each builder gets four YayLoyalty elements: Points balance, Ways to earn, Ways to redeem and Redeem card. Drag one onto a page and it shows exactly what its shortcode shows. In the builder, an element with nothing to show for you (for example the Redeem card with an empty cart) displays a short note in its place. Divi is supported through its Divi 4 modules.

= Which shortcodes are there, and what can I change? =

* `[yayloyalty_balance]`: the points balance. Parts: `show_pending`, `show_worth`, `show_button`, `show_expiry`, `show_image`.
* `[yayloyalty_ways_to_earn]`: the ways to earn. Part, in YayLoyalty Pro: `show_limit` (the daily earning limit).
* `[yayloyalty_ways_to_redeem]`: the ways to redeem. Parts, in YayLoyalty Pro: `show_discount`, `show_rewards`.
* `[yayloyalty_redeem]`: the redeem card, for a page with a cart. Part: `show_balance`.
* `[yayloyalty_referral_link]`, in YayLoyalty Pro: the signed-in customer's referral link with a Copy link button.
* `[yayloyalty_tier_progress]`, in YayLoyalty Pro: the signed-in customer's tier and their progress to the next one.

They all take `title` (your own heading) and `show_title`. Everything shows until you set it to `no`, for example `[yayloyalty_balance title="My wallet" show_image="no"]`. The blocks have the same options in their settings, and so do the Elementor, Bricks and Divi elements of the first four.

= What happens to points when an order is refunded? =

The points earned from that order are taken back, and points the customer spent on it are returned. A partial refund takes back the matching share.

= Where do customers see their points? =

In the My Points tab of My Account, in the rewards launcher on your store, on product pages, at checkout and on the order-received page.

= Can I change what points are called? =

Yes. In Settings you can rename points, for example to "coins" or "stars", in the singular and the plural.

= Does YayLoyalty send data to an external service? =

No. YayLoyalty stores everything in your own database and your store makes no requests to outside servers. The points earned email shows pictures hosted at images.wpbrandy.com, so a customer's mail app loads them from there when it opens the email.

== Screenshots ==

1. The dashboard: points issued, redeemed and outstanding.
2. Campaigns: how customers earn points.
3. The redeem card at checkout.
4. The My Points tab in My Account.
5. The rewards launcher on the storefront.

== Source code ==

The admin app, the block editor script and the storefront stylesheet are compiled with Vite. Their source is public at https://github.com/YayCommerce/YayLoyalty:

* `assets/dist/admin/` is built from `apps/admin/src/`
* `assets/dist/blocks/` is built from `apps/admin/src/blocks/`
* `assets/dist/storefront/` is built from `apps/admin/src/storefront.css`

To build them: install Node 22 and pnpm 11, then in the repository root run `pnpm install --ignore-scripts` and `./scripts/run.sh build lite`. The PHP dependencies already ship in the plugin, in `vendor/` and `vendor-prefixed/`.

== Changelog ==

= 1.1.2 =
* New: Guest orders earn without typing an order number. The thank-you page and order emails show guests a link that adds the order's points to their account, orders WooCommerce links to an account earn on their own, and Settings › General can limit how old a guest order may be.
* New: Referral link and Tier progress, each as a shortcode and a block, to place on any page (Pro).
* New: Ready-made Points earned email, and Birthday points email (Pro), with or without YayMail; YayMail's template library has two designs for each.
* New: YayMatik workflows can start when customers earn points, reach a tier, get birthday or referral points, bring a friend, or have points about to expire, and can award points. A workflow can also send a loyalty email in YayLoyalty's place, so customers never get it twice.
* Improved: Claiming a guest order now needs a link sent to the email on that order, so nobody can claim another shopper's order by changing their account email.
* Improved: An expired session no longer costs unsaved changes: the admin renews it, or opens the login popup and keeps what you typed.
* Improved: Import balances reads CSV files split on semicolons, and the errors file can be fixed and imported again.
* Improved: Checkout stops once and shows the new total when the points discount changed after the page was shown.
* Improved: Adjust points, order grants, reasons and names say their limit instead of failing with a general error.
* Fixed: A declined payment gives the points back at once, and the retry can use them again.
* Fixed: When points can't be taken at checkout, the order no longer keeps a free product or free shipping (Pro).
* Fixed: Orders partly refunded before they complete earn only for what the customer kept.
* Fixed: A refund takes back what the refunded items earned, even after you change the campaign or the product.
* Fixed: Pending points now follow refunds, are cleared when a payment fails, and are never counted twice.
* Fixed: An order moved to another customer no longer earns points twice.
* Fixed: Shoppers who pay no tax, or another country's rate, can check out with the largest points discount on stores with tax-inclusive prices.
* Fixed: A small refund during the hold no longer cancels the whole referral reward (Pro).
* Fixed: A friend's referral discount works on one unpaid order at a time (Pro).
* Fixed: Birthday points come at least 12 months apart, even when the customer changes their birthday (Pro).
* Fixed: Rewards and campaigns start and end at the local time you picked, across daylight saving changes (Pro).
* Fixed: Bulk Adjust points adjusts every selected customer exactly once (Pro).
* Fixed: A segment that filters on a deleted tier no longer matches everyone, and long segment names in any language are kept (Pro).
* Fixed: The daily tier review no longer gets stuck on deleted customers (Pro).
* Fixed: Saving the Emails page while the license is paused no longer turns every loyalty email off (Pro).
* Fixed: Settings and Design show the saved values when you come back to them.
* Fixed: Admin screens show the new figures right after points change, such as after approving a referral.
* Fixed: Point names you leave unchanged follow the site language, and counted messages use each language's plural forms.
* Fixed: Reward and campaign names always show as plain text.
* Fixed: The loyalty elements keep their layout on Brandy, Divi, Bricks, Elementor, Twenty Twenty-One and right-to-left stores, in the Checkout block and in the classic cart on a phone.
* Fixed: The Rewards and Campaigns lists load past 100 entries, a spend milestone of 0 is refused, and role conditions match roles with capital letters.
* Fixed: On a network, turning the plugin off stops its jobs on every site, and deleting a user clears their loyalty details on every site.

= 1.1.1 =
* New: Choose what shoppers see. Design › Visibility turns the launcher, the new points notice, the redeem card on the cart and on checkout, the My Points tab and each of its sections on or off.
* New: Redeem card block, and the same options for every shortcode, block and Elementor, Bricks or Divi element: change or hide the title, and show or hide each part.
* New: Privacy requests. Tools › Export Personal Data includes a customer's loyalty data, and Erase Personal Data anonymises it without changing the store's points totals.
* New: First order, order count and spend milestone campaigns (Pro). Award points when a completed order takes a customer to the goal; a refund that takes them back under it takes the points back.
* New: A limit on rewarded referrals (Pro). Each advocate is now rewarded for 5 referrals at most, counting those already paid; friends still get their discount. Change it in Referral › Settings, or enter 0 for no limit.
* New: CSS saved in Design › Custom CSS now styles YayLoyalty on your storefront (Pro). Anything that would load from another site is removed when you save.
* Improved: Pro pauses while it has no active license key: new orders, sign-ups and reviews earn nothing and no loyalty email is sent until you activate it. An expired key keeps everything working.
* Improved: The launcher and My Points list only the rewards a customer qualifies for; guests see the others marked "For selected customers" (Pro).
* Improved: All points from one order use the VIP tier the customer held when placing it, and an order note says which (Pro).
* Improved: Redeem cards you place on a page follow the cart without a reload.
* Improved: Loyalty emails waiting to be sent are kept when the plugin is deactivated and reactivated.
* Improved: The order note about points held back by the daily earning limit names the campaign (Pro).
* Fixed: A failed background refresh no longer replaces an admin screen with an error or drops unsaved edits.
* Fixed: A redeem card placed on a page appears when the first product is added to the cart, without a reload.
* Fixed: The points estimate on product pages uses the wholesale price for YayWholesale customers.
* Fixed: A review's points come back when the review is approved again.
* Fixed: The dashboard and campaign performance no longer count refunds as orders.
* Fixed: Admin screens no longer scroll sideways on a phone or tablet.
* Fixed: Shop managers see the launcher preview in Design instead of an error.
* Fixed: A free product no longer stays alone in the cart after the paid items are removed (Pro).
* Fixed: A reward's minimum order of 0 is kept instead of becoming 0.01 (Pro).
* Fixed: PHP notices in the log when opening the orders list after a refund and when updating the plugin.
* Fixed: Small wording and number mistakes in the admin, the launcher, the redeem card and order notes.
* Fixed: An open subscription renewal no longer shows order points as pending when its campaign gives renewal points instead (Pro).
* Fixed: Points, rewards and referral discounts work on a cart with a WooCommerce Subscriptions product. They come off the first payment only; renewals charge the full price.
* Fixed: A subscription renewal no longer lowers the points a customer is waiting for from other orders, and earns at the current exchange rate.
* Fixed: Export balances works for stores with more than 50,000 customers, and no longer repeats or skips a customer whose points change during the export.
* Fixed: The product picker for a free product reward lists only products that can be given (Pro).
* Fixed: A customer's name can no longer run as a formula when you open an exported CSV in a spreadsheet.

= 1.1.0 =
* New: VIP tiers (Pro). Customers move up tiers by the points they earn, over their lifetime, a rolling window or each calendar month, quarter or year. Each tier can multiply earned points and pay a one-time entry bonus, and customers see their tier and progress in My Account and the launcher.
* New: Referral program (Pro). Each customer gets a referral link; a referred friend gets a discount on their first order, and the referrer earns points once that order completes and an optional hold period ends. Review and approve referrals from the new Referral screen, and customers follow theirs on a Referrals tab in My Account.
* New: Campaigns and rewards can apply when any of their conditions match, not only all of them (Pro).
* New: Social campaigns (Pro). Award points once for following or sharing your store on Instagram, Facebook, X, TikTok, YouTube, LinkedIn or Pinterest.
* New: Subscription renewal campaigns (Pro). Award points for each WooCommerce Subscriptions renewal order; a refunded renewal takes them back.
* New: Free shipping and free product rewards can now be redeemed in the cart and checkout, classic and block (Pro). The cart explains why a reward can't be used, and cancelling or refunding the order returns the points.
* New: Elementor widgets, Bricks elements and Divi modules for the points balance, ways to earn, ways to redeem and the redeem card.
* New: Tools page to import point balances from a CSV, with a preview and per-row errors before anything is saved, and to export every customer's balance.
* Improved: Storefront output and emails are escaped more strictly.
* Improved: The plugin stops with a notice on WordPress versions it doesn't support.
* Improved: Pro keeps the loyalty storefront (launcher, My Account tabs, redeem card) hidden until the license is activated; customers still earn points.
* Fixed: Removing all coupons from a block cart now also removes the points discount.
* Fixed: A date filter with an impossible date (such as 30 February) no longer filters from the following month.
* Fixed: The free version's admin page no longer shows the Pro name.

= 1.0.0 =
* Initial release.
* Removing a loyalty discount from an order now asks whether to return the customer's points.
