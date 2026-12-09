import { __, sprintf } from '@wordpress/i18n';

/**
 * Every label, helper and toast string for the Design settings tab.
 * Functions, not constants: `__()` must run after the locale loads.
 */

// Page actions

export const SAVE_BUTTON_LABEL = () => __('Save changes', 'yayloyalty');
export const SAVE_SUCCESS_TOAST = () => __('Design saved.', 'yayloyalty');
export const SAVE_ERROR_FALLBACK = () => __('Could not save the design.', 'yayloyalty');
export const RESET_ERROR_FALLBACK = () => __('Could not reset the design.', 'yayloyalty');
export const RESET_CONFIRM_LABEL = () => __('Reset', 'yayloyalty');
export const CANCEL_LABEL = () => __('Cancel', 'yayloyalty');

/** Whole-tab reset, in the save-action row. */
export const RESET_WHOLE_TAB_BUTTON_LABEL = () => __('Reset all Design settings', 'yayloyalty');
export const RESET_WHOLE_TAB_CONFIRM_TITLE = () => __('Reset every Design setting?', 'yayloyalty');
export const RESET_WHOLE_TAB_CONFIRM_DESCRIPTION = () =>
  __(
    'This replaces every Design setting — launcher, visibility and the Pro sections — with the defaults. This cannot be undone.',
    'yayloyalty',
  );
export const RESET_WHOLE_TAB_SUCCESS_TOAST = () => __('Design reset to defaults.', 'yayloyalty');

// Launcher section

export const LAUNCHER_SECTION_TITLE = () => __('Launcher', 'yayloyalty');
export const LAUNCHER_SECTION_DESCRIPTION = () =>
  __('How the floating rewards button looks on the storefront.', 'yayloyalty');
export const LAUNCHER_BRAND_COLOR_LABEL = () => __('Brand colour', 'yayloyalty');
export const LAUNCHER_CORNER_RADIUS_LABEL = () => __('Corner radius', 'yayloyalty');
export const LAUNCHER_CORNER_RADIUS_DESCRIPTION = () => __('0 is square, 24 is fully rounded.', 'yayloyalty');

// Visibility section

export const VISIBILITY_SECTION_TITLE = () => __('Visibility', 'yayloyalty');
export const VISIBILITY_SECTION_DESCRIPTION = () =>
  __(
    'Which YayLoyalty elements show on the storefront, and where. Elements you place yourself always show.',
    'yayloyalty',
  );
export const VISIBILITY_SCOPE_LABEL = () => __('Show on', 'yayloyalty');
export const VISIBILITY_INCLUDE_PAGES_LABEL = () => __('Show on these pages', 'yayloyalty');
export const VISIBILITY_INCLUDE_PAGES_PLACEHOLDER = () => __('Select pages…', 'yayloyalty');
export const VISIBILITY_INCLUDE_PAGES_SEARCH_PLACEHOLDER = () => __('Search pages…', 'yayloyalty');
export const VISIBILITY_INCLUDE_PAGES_EMPTY = () => __('No published pages match.', 'yayloyalty');
export const VISIBILITY_INCLUDE_PAGES_LIMIT_NOTE = () =>
  /* translators: %d: how many pages the picker lists at once. */
  __('Showing the first %d pages. Search to find others.', 'yayloyalty');
export const VISIBILITY_HIDE_ON_MOBILE_LABEL = () => __('Hide on mobile', 'yayloyalty');
export const VISIBILITY_PRODUCT_MESSAGE_LABEL = () => __('Earning line on product pages', 'yayloyalty');
export const VISIBILITY_THANKYOU_MESSAGE_LABEL = () => __('Points on the thank-you page', 'yayloyalty');
export const VISIBILITY_HIDE_FOR_ROLES_LABEL = () => __('Hide for roles', 'yayloyalty');
export const VISIBILITY_HIDE_FOR_ROLES_PLACEHOLDER = () => __('Select roles…', 'yayloyalty');
export const VISIBILITY_HIDE_FOR_ROLES_DESCRIPTION = () =>
  __(
    'Store staff are hidden by default, so you will not see the launcher while signed in as one. Preview it in a private window.',
    'yayloyalty',
  );

export const VISIBILITY_SHOW_LAUNCHER_LABEL = () => __('Rewards launcher', 'yayloyalty');
export const VISIBILITY_SHOW_LAUNCHER_DESCRIPTION = () =>
  __('The floating button that opens the rewards panel.', 'yayloyalty');
export const VISIBILITY_NEW_POINTS_NOTICE_LABEL = () => __('New points notice', 'yayloyalty');
export const VISIBILITY_NEW_POINTS_NOTICE_DESCRIPTION = () =>
  __('The “You earned 40 new points.” line at the top of the panel.', 'yayloyalty');
export const VISIBILITY_PRODUCT_MESSAGE_DESCRIPTION = () =>
  __('How many points the product earns, under its price.', 'yayloyalty');
export const VISIBILITY_REDEEM_LABEL = () => __('Redeem card', 'yayloyalty');
export const VISIBILITY_REDEEM_DESCRIPTION = () => __('Where shoppers spend their points.', 'yayloyalty');
export const VISIBILITY_REDEEM_CART_LABEL = () => __('Cart', 'yayloyalty');
export const VISIBILITY_REDEEM_CHECKOUT_LABEL = () => __('Checkout', 'yayloyalty');
export const VISIBILITY_REDEEM_WARNING = () =>
  __('Customers can’t spend points at checkout unless you place a redeem card yourself.', 'yayloyalty');
export const VISIBILITY_THANKYOU_MESSAGE_DESCRIPTION = () => __('How many points the order earns.', 'yayloyalty');
export const VISIBILITY_MY_POINTS_LABEL = () => __('My Points tab in My Account', 'yayloyalty');
export const VISIBILITY_MY_POINTS_DESCRIPTION = () =>
  __('The balance, points history and the claim-an-order form.', 'yayloyalty');
export const VISIBILITY_MY_POINTS_WARNING = () =>
  __(
    'Customers lose their points history and the claim-an-order form. Placements you’ve added still show.',
    'yayloyalty',
  );
export const VISIBILITY_MY_POINTS_SECTIONS_LABEL = () => __('Sections in the tab', 'yayloyalty');
export const VISIBILITY_SECTION_TIER_LABEL = () => __('Your tier', 'yayloyalty');
export const VISIBILITY_SECTION_EARN_LABEL = () => __('Ways to earn', 'yayloyalty');
export const VISIBILITY_SECTION_REDEEM_LABEL = () => __('Ways to redeem', 'yayloyalty');
export const VISIBILITY_SECTION_CLAIM_LABEL = () => __('Claim an order', 'yayloyalty');
export const VISIBILITY_SECTION_HISTORY_LABEL = () => __('Points history', 'yayloyalty');
export const VISIBILITY_CACHE_NOTE = () =>
  __('If your store uses a page cache, clear it after saving so shoppers see the change.', 'yayloyalty');

// Panel section (Pro)

export const PANEL_SECTION_TITLE = () => __('Panel', 'yayloyalty');
export const PANEL_SECTION_DESCRIPTION = () => __('The panel’s optional blocks.', 'yayloyalty');
export const PANEL_SHOW_REWARD_CATALOG_LABEL = () => __('Show reward catalog', 'yayloyalty');
export const PANEL_SHOW_REWARD_CATALOG_DESCRIPTION = () =>
  __('Lists redeemable rewards inside the panel.', 'yayloyalty');
export const PANEL_SECTION_UPSELL = () =>
  __('Choose the panel’s optional blocks, such as the reward catalog. Available in YayLoyalty Pro.', 'yayloyalty');

// Custom CSS section (Pro)

export const CUSTOM_CSS_SECTION_TITLE = () => __('Custom CSS', 'yayloyalty');
export const CUSTOM_CSS_SECTION_DESCRIPTION = () =>
  __('CSS for the rewards launcher and the other YayLoyalty elements on the storefront.', 'yayloyalty');
export const CUSTOM_CSS_FIELD_LABEL = () => __('Custom CSS', 'yayloyalty');
export const CUSTOM_CSS_FIELD_DESCRIPTION = () =>
  __('Applies to the rewards launcher and the other YayLoyalty elements on the storefront.', 'yayloyalty');
export const CUSTOM_CSS_REMOVED_TITLE = () => __('Removed for safety:', 'yayloyalty');
export const CUSTOM_CSS_SECTION_UPSELL = () =>
  __('Style the rewards launcher with your own CSS. Available in YayLoyalty Pro.', 'yayloyalty');

// Preview

export const PREVIEW_TITLE = () => __('Preview', 'yayloyalty');
export const PREVIEW_DEVICE_DESKTOP = () => __('Desktop', 'yayloyalty');
export const PREVIEW_DEVICE_MOBILE = () => __('Mobile', 'yayloyalty');
export const PREVIEW_VIEWER_MEMBER = () => __('Signed in', 'yayloyalty');
export const PREVIEW_VIEWER_GUEST = () => __('Guest', 'yayloyalty');
export const PREVIEW_COLLAPSED = () => __('Collapsed', 'yayloyalty');
export const PREVIEW_EXPANDED = () => __('Expanded', 'yayloyalty');
export const PREVIEW_HIDDEN_ON_MOBILE = () =>
  sprintf(
    /* translators: %s: the "Hide on mobile" setting's label. */
    __('Hidden on mobile. Turn off “%s” under Visibility › Rewards launcher to show it.', 'yayloyalty'),
    VISIBILITY_HIDE_ON_MOBILE_LABEL(),
  );
export const PREVIEW_ERROR = () => __('The preview could not be loaded.', 'yayloyalty');
