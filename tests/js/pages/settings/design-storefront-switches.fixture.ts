import type { Design } from '@/lib/schema/design.schema';

/** DesignSchema::get_default_design(), as the form holds it. */
export const DesignDefaults: Design = {
  launcher: { brand_color: '#3858e9', corner_radius: 8 },
  visibility: {
    scope: 'all_pages',
    include_page_ids: [],
    hide_on_mobile: false,
    hide_for_roles: [],
    show_product_message: true,
    show_thankyou_message: true,
    show_launcher: true,
    show_new_points_notice: true,
    show_redeem_cart: true,
    show_redeem_checkout: true,
    show_my_points: true,
    show_section_tier: true,
    show_section_earn: true,
    show_section_redeem: true,
    show_section_claim: true,
    show_section_history: true,
  },
  panel: { layout: 'compact', show_reward_catalog: false },
  custom_css: { custom_css: '' },
};
