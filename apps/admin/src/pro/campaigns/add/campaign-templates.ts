import { __ } from '@wordpress/i18n';

import {
  BirthdayConfig,
  CreatableCampaignTrigger,
  DEFAULT_CAMPAIGN_CONFIG,
  FirstOrderConfig,
  OrderCountConfig,
  RenewalConfig,
  SocialConfig,
  SpendMilestoneConfig,
} from '@/lib/schema/campaign.schema';
import { emptyConditionList } from '@/lib/schema/condition-match.schema';
import { CampaignFormValues } from '../editor/campaign-editor.form';

/** One card on the "Add a campaign" chooser: one per creatable trigger, each opening an empty campaign of that kind. */
export interface CampaignTemplate {
  /** The URL segment at campaigns/new/:trigger; the trigger itself. */
  id: CreatableCampaignTrigger;
  title: string;
  description: string;
  /** The card's footer line: something this kind can be set up to do, never an invented benefit. */
  example: string;
  trigger: CreatableCampaignTrigger;
  /** A function, not a static object: each call returns fresh values that no other visit or template shares. */
  seed: () => CampaignFormValues;
}

/**
 * Every kind opens Active with a starter name and no dates; "Save as draft" saves it without going live.
 *
 * A function, not a module-level const: Rollup keeps a module-level call to __() even when its
 * result is unused, which would ship this Pro-only copy in the Lite bundle.
 */
export function getCampaignTemplates(): CampaignTemplate[] {
  const templates: CampaignTemplate[] = [
    {
      id: 'purchase',
      title: __('Order placed', 'yayloyalty'),
      description: __('Earn points on completed orders, at a rate per amount spent.', 'yayloyalty'),
      example: __('e.g. double points on one category for a weekend', 'yayloyalty'),
      trigger: 'purchase',
      seed: () => emptySeed('purchase', __('Points for orders', 'yayloyalty')),
    },
    {
      id: 'signup',
      title: __('Account created', 'yayloyalty'),
      description: __('A one-off bonus the first time a customer creates an account.', 'yayloyalty'),
      example: __('e.g. a 100-point welcome bonus', 'yayloyalty'),
      trigger: 'signup',
      seed: () => emptySeed('signup', __('Signup bonus', 'yayloyalty')),
    },
    {
      id: 'review',
      title: __('Review published', 'yayloyalty'),
      description: __('Points for each approved product review.', 'yayloyalty'),
      example: __('e.g. 50 points for verified buyers', 'yayloyalty'),
      trigger: 'review',
      seed: () => emptySeed('review', __('Review bonus', 'yayloyalty')),
    },
    {
      id: 'birthday',
      title: __('Birthday', 'yayloyalty'),
      description: __("Bonus points once a year on each customer's birthday.", 'yayloyalty'),
      example: __('e.g. 200 points, a week early', 'yayloyalty'),
      trigger: 'birthday',
      seed: () => emptySeed('birthday', __('Birthday bonus', 'yayloyalty')),
    },
    {
      id: 'social',
      title: __('Social follow or share', 'yayloyalty'),
      description: __(
        'Points once per customer for following you or sharing your store on a social network.',
        'yayloyalty',
      ),
      example: __('e.g. 20 points to follow you on Instagram', 'yayloyalty'),
      trigger: 'social',
      seed: () => emptySeed('social', __('Follow us', 'yayloyalty')),
    },
    {
      id: 'first_order',
      title: __('First order', 'yayloyalty'),
      description: __("Bonus points on a customer's first completed order.", 'yayloyalty'),
      example: __('e.g. 100 points on a first order over a minimum', 'yayloyalty'),
      trigger: 'first_order',
      seed: () => emptySeed('first_order', __('First order bonus', 'yayloyalty')),
    },
    {
      id: 'order_count',
      title: __('Order count reached', 'yayloyalty'),
      description: __('Bonus points when a customer completes a set number of orders.', 'yayloyalty'),
      example: __('e.g. 200 points on every 5th order', 'yayloyalty'),
      trigger: 'order_count',
      seed: () => emptySeed('order_count', __('Order milestone', 'yayloyalty')),
    },
    {
      id: 'spend_milestone',
      title: __('Spend milestone reached', 'yayloyalty'),
      description: __("Bonus points when a customer's total spend reaches an amount.", 'yayloyalty'),
      example: __('e.g. 500 points each time spend passes another 500', 'yayloyalty'),
      trigger: 'spend_milestone',
      seed: () => emptySeed('spend_milestone', __('Spend milestone', 'yayloyalty')),
    },
  ];

  if (window.yayLoyaltyAdmin?.has_subscriptions) {
    templates.push({
      id: 'renewal',
      title: __('Subscription renewal', 'yayloyalty'),
      description: __('Flat points for each completed WooCommerce Subscriptions renewal order.', 'yayloyalty'),
      example: __('e.g. 50 points per renewal, on top of order points', 'yayloyalty'),
      trigger: 'renewal',
      seed: () => emptySeed('renewal', __('Renewal bonus', 'yayloyalty')),
    });
  }

  return templates;
}

/** Config a new campaign starts from. Pro's triggers have no built-in campaign, so no Campaign::default_config() entry. */
const SEED_CONFIG: Record<CreatableCampaignTrigger, Record<string, unknown>> = {
  ...DEFAULT_CAMPAIGN_CONFIG,
  birthday: { points: 100, days_before: 0 } satisfies BirthdayConfig,
  social: { network: 'instagram', action: 'follow', url: '', points: 20 } satisfies SocialConfig,
  renewal: { points: 50, replace_purchase: false } satisfies RenewalConfig,
  first_order: { points: 100, min_subtotal: 0 } satisfies FirstOrderConfig,
  order_count: { points: 200, order_count: 5, repeat: false } satisfies OrderCountConfig,
  spend_milestone: { points: 500, spend_amount: 500, repeat: false } satisfies SpendMilestoneConfig,
};

function emptySeed(trigger: CreatableCampaignTrigger, name: string): CampaignFormValues {
  return {
    name,
    status: 'active',
    config: structuredClone(SEED_CONFIG[trigger]),
    conditions: emptyConditionList(),
    starts_at: null,
    ends_at: null,
  };
}

export function findTemplate(id: string): CampaignTemplate | undefined {
  return getCampaignTemplates().find((template) => template.id === id);
}
