/**
 * The points card on the Cart and Checkout blocks: a slot fill that shows the card the server rendered
 * (the `card` field of the plugin's Store API cart extension), so the blocks and the classic pages share one template.
 * The card's ticks, points field and checkout Update stay in redeem.js; here their requests are routed through the
 * cart store, which redraws the card. The totals rows of reward coupons are relabelled with the reward's name.
 *
 * Plain script, no build step and no JSX. Its values, the Store API names included, come from
 * window.yayloyaltyRedeemBlocks (RedeemCard::enqueue_block_assets()).
 */
(function () {
  "use strict";

  var element = window.wp && window.wp.element;
  var plugins = window.wp && window.wp.plugins;
  var checkout = window.wc && window.wc.blocksCheckout;

  if (
    !element ||
    !plugins ||
    !checkout ||
    !checkout.ExperimentalDiscountsMeta
  ) {
    return;
  }

  var config = window.yayloyaltyRedeemBlocks || {};

  // Without the Store API names there is nothing to read the card from or post the points to.
  if (!config.namespace || !config.callback) {
    return;
  }

  /** WooCommerce passes every fill the cart's `extensions`. The block editor's sample cart has none of ours. */
  function Card(props) {
    var data = props.extensions && props.extensions[config.namespace];
    var html = data && typeof data.card === "string" ? data.card : "";

    // The server sends the removed-reward lines once, inside the card: with the card hidden they still show.
    // A request checkout would refuse needs the card, whatever its switch says, so the shopper can change it.
    var isRefused = data && data.requested > 0 && data.applied === 0;

    if (config.show === false && !isRefused) {
      html = alertOf(html);
    }

    if (html === "") {
      return null;
    }

    return element.createElement("div", {
      "data-yl-redeem-blocks": "",
      // The server's own template, which escapes every value it prints.
      dangerouslySetInnerHTML: { __html: html },
    });
  }

  /** The card's removed-reward alert alone, or "" when it has none. */
  function alertOf(html) {
    var holder = document.createElement("template");

    holder.innerHTML = html;
    var alert = holder.content.querySelector("[data-yl-alert]");

    // The alert's styles are scoped to the card's class.
    return alert ? '<div class="yayloyalty-redeem">' + alert.outerHTML + "</div>" : "";
  }

  plugins.registerPlugin("yayloyalty-redeem", {
    scope: "woocommerce-checkout",
    render: function () {
      return element.createElement(
        checkout.ExperimentalDiscountsMeta,
        null,
        element.createElement(Card, null),
      );
    },
  });

  /** Sends the card's `{ points }`, `{ rewards }` or both through the cart store, which answers with the new cart. */
  window.yayloyaltyRedeemTransport = function (payload) {
    return checkout.extensionCartUpdate({
      namespace: config.callback,
      data: payload,
    });
  };

  /** The plugin's cart extension data from the cart store, or undefined. */
  function cartExtension() {
    var store = window.wp.data && window.wp.data.select("wc/store/cart");
    var cart = store && store.getCartData ? store.getCartData() : null;

    return (cart && cart.extensions && cart.extensions[config.namespace]) || undefined;
  }

  var shown = null;

  /** Place Order sends the discount the page shows, so the server can tell when the discount changed since. */
  function sendShown() {
    var data = cartExtension();
    var checkoutStore = window.wp.data.dispatch("wc/store/checkout");

    if (!data || !checkoutStore || !checkoutStore.setExtensionData) {
      return;
    }

    if (shown && shown.shown_points === data.applied && shown.shown_value === data.value && shown.shown_currency === data.currency) {
      return;
    }

    // Before the call: it notifies the subscribers again.
    shown = { shown_points: data.applied, shown_value: data.value, shown_currency: data.currency };
    checkoutStore.setExtensionData(config.namespace, shown);
  }

  if (window.wp.data) {
    window.wp.data.subscribe(sendShown);
  }

  /** The applied rewards from the cart store: WooCommerce runs the `coupons` filter without the cart's extensions. */
  function appliedRewards() {
    var data = cartExtension();

    return data && Array.isArray(data.rewards) ? data.rewards : [];
  }

  /** A totals row reads the reward's name, or the flexible discount's label, never the virtual coupon's code. */
  checkout.registerCheckoutFilters("yayloyalty", {
    coupons: function (coupons) {
      if (!Array.isArray(coupons)) {
        return coupons;
      }

      var rewards = appliedRewards();

      return coupons.map(function (coupon) {
        var reward =
          coupon &&
          rewards.find(function (entry) {
            return entry && entry.code === coupon.code;
          });
        var label =
          coupon && config.code && coupon.code === config.code
            ? config.label
            : reward && reward.label;

        return label ? Object.assign({}, coupon, { label: label }) : coupon;
      });
    },
    // WooCommerce's removal notice names the code, which the shopper never saw.
    showRemoveCouponNotice: function (show, extensions, args) {
      var code = String((args && args.couponCode) || "");

      return show && (!config.prefix || code.indexOf(config.prefix) !== 0);
    },
  });
})();
