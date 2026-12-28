import { z } from 'zod';
import { __ } from '@wordpress/i18n';

import { dateToStored } from '@/lib/helpers/format.helper';
import { characterLimitError, isOverCharacterLimit } from '@/lib/helpers/text.helper';
import { IS_PRO_BUILD } from '@/lib/is-pro-build';
import type { RoundingMode } from '@/lib/points-math/points-math';
import { conditionListSchema } from '@/lib/schema/condition-match.schema';

/** Mirrors CampaignRestController::define_item_schema(), the source of truth. */

/** Mirrors CampaignTrigger::lite_triggers(), the source of truth. */
export const LITE_CAMPAIGN_TRIGGERS = ['purchase', 'signup', 'review'] as const;

/** Lite's triggers; the Lite build's POST accepts only these, while Pro adds more through the yayloyalty_campaign_triggers filter that CampaignTrigger::is_valid() reads. */
export type LiteCampaignTrigger = (typeof LITE_CAMPAIGN_TRIGGERS)[number];

/** The triggers the create form has an editor for: Lite's three, plus the Pro build's. */
export const CREATABLE_CAMPAIGN_TRIGGERS = [
  ...LITE_CAMPAIGN_TRIGGERS,
  'birthday',
  'social',
  'renewal',
  'first_order',
  'order_count',
  'spend_milestone',
] as const;

export type CreatableCampaignTrigger = (typeof CREATABLE_CAMPAIGN_TRIGGERS)[number];

export function isCreatableCampaignTrigger(trigger: string): trigger is CreatableCampaignTrigger {
  return (CREATABLE_CAMPAIGN_TRIGGERS as readonly string[]).includes(trigger);
}

/** Mirrors YayLoyaltyPro::ADDED_TRIGGERS, the source of truth. */
export const PRO_CAMPAIGN_TRIGGERS = ['birthday', 'first_order', 'order_count', 'spend_milestone', 'social'] as const;

/**
 * Mirrors CampaignTrigger::all_known(), the source of truth. Every trigger the API may hand back.
 * Parsing must accept Pro values in both builds, or a downgraded site's
 * campaigns list throws instead of rendering.
 */
export const ALL_KNOWN_CAMPAIGN_TRIGGERS = [
  ...LITE_CAMPAIGN_TRIGGERS,
  ...PRO_CAMPAIGN_TRIGGERS,
  'referral',
  'renewal',
] as const;

/** Mirrors CampaignTrigger::all(), the source of truth. The triggers this build offers. For UI choices only, never parsing. */
export const CAMPAIGN_TRIGGERS = IS_PRO_BUILD
  ? ([...LITE_CAMPAIGN_TRIGGERS, ...PRO_CAMPAIGN_TRIGGERS] as const)
  : LITE_CAMPAIGN_TRIGGERS;

/** Mirrors Enums\Status::all(), the source of truth. The stored statuses. No scheduled/ended: liveness is derived. */
export const STATUSES = ['active', 'paused', 'draft', 'archived'] as const;

/** Parses the full known vocabulary, in both builds. */
export const campaignTriggerSchema = z.enum(ALL_KNOWN_CAMPAIGN_TRIGGERS);
export const statusSchema = z.enum(STATUSES);

export type CampaignTrigger = z.infer<typeof campaignTriggerSchema>;

/** A trigger this build can offer, as opposed to one it merely recognises. */
export type OfferableCampaignTrigger = (typeof CAMPAIGN_TRIGGERS)[number];
export type Status = z.infer<typeof statusSchema>;

/** Mirrors Enums\Status::resolve_display(), the source of truth. Status plus the two derived, never-stored labels. */
export const DISPLAY_STATUSES = [...STATUSES, 'scheduled', 'ended'] as const;

export type DisplayStatus = (typeof DISPLAY_STATUSES)[number];

/**
 * Mirrors Enums\Status::resolve_display(), the source of truth. `at` is UTC in the stored shape;
 * pass the campaign's dates through unconverted.
 */
export function resolveDisplayStatus(
  status: Status,
  startsAt: string | null,
  endsAt: string | null,
  at: string = dateToStored(),
): DisplayStatus {
  if (status !== 'active') {
    return status;
  }

  if (startsAt && startsAt > at) {
    return 'scheduled';
  }

  if (endsAt && endsAt <= at) {
    return 'ended';
  }

  return 'active';
}

export const campaignSchema = z.object({
  id: z.number().int(),
  name: z.string(),
  /** Generated server-side and immutable after create. */
  slug: z.string(),
  trigger: campaignTriggerSchema,
  status: statusSchema,
  priority: z.number().int(),
  /** Loose on purpose: the per-trigger whitelist lives in PHP and would drift if duplicated. */
  config: z.record(z.string(), z.unknown()),
  conditions: z.union([z.record(z.string(), z.unknown()), z.array(z.unknown())]),
  starts_at: z.string().nullable(),
  /** Exclusive: a campaign is not live at exactly this instant. */
  ends_at: z.string().nullable(),
  /** Built-ins cannot be deleted and are addressed by slug across sites. */
  is_builtin: z.boolean(),
  created_by: z.number().int().nullable(),
  created_at: z.string(),
  updated_at: z.string(),
  /** Net points awarded, lifetime. Derived from the ledger at read time, never stored. */
  points_issued: z.number().int(),
  /** Whether DELETE would succeed: not built-in, and no ledger row names it. */
  is_deletable: z.boolean(),
});

export type Campaign = z.infer<typeof campaignSchema>;

/** The built-in (default) campaign for a trigger: what a non-built-in falls back to. undefined while the list loads. */
export function findBuiltinCampaign<T extends Campaign>(
  campaigns: T[] | undefined,
  trigger: CampaignTrigger,
): T | undefined {
  return campaigns?.find((candidate) => candidate.is_builtin && candidate.trigger === trigger);
}

/** App-side list params; campaign.api.ts maps them to the wire. */
export const campaignListParamsSchema = z.object({
  page: z.number().int().optional(),
  perPage: z.number().int().optional(),
  trigger: campaignTriggerSchema.optional(),
  status: statusSchema.optional(),
  search: z.string().optional(),
});

export type CampaignListParams = z.infer<typeof campaignListParamsSchema>;

// Write shapes

/**
 * Mirrors CampaignConditionType::schema(), the source of truth. It leaves out
 * UNAVAILABLE, and `tier` stays out until the PHP side offers it:
 * CampaignConditionSet rejects a save that carries one.
 */
export const CAMPAIGN_CONDITION_TYPES = [
  'user_role',
  'customer_ids',
  'currency',
  'payment_method',
  'country',
  'product_in_cart',
  'category_in_cart',
  'lifetime_points',
  'order_count',
  'lifetime_spend',
] as const;

export type CampaignConditionType = (typeof CAMPAIGN_CONDITION_TYPES)[number];

/** Mirrors the operators CampaignConditionType::schema() recognises, the source of truth. */
type CampaignConditionOperator = 'in' | 'not_in' | 'gte' | 'lte' | 'gt' | 'lt' | 'eq' | 'between';

/** Mirrors the value shapes in CampaignConditionType::schema(), the source of truth. */
type CampaignConditionValueKind = 'string_list' | 'int_list' | 'currency_list' | 'country_list' | 'int' | 'money';

interface CampaignConditionSpec {
  /** Operators this type accepts. Not interchangeable across types. */
  operators: readonly CampaignConditionOperator[];
  value: CampaignConditionValueKind;
  /** Cap on list length — only `customer_ids` sets this (100). */
  max?: number;
  /** Sub-keys the value object must carry (`country`, `lifetime_spend`). */
  requireKeys?: readonly string[];
  /** Allowed values for `country`'s `source` sub-key. */
  sourceValues?: readonly string[];
}

/** Mirrors CampaignConditionType::SOURCE_*, the source of truth. The address a `country` condition reads. */
export const COUNTRY_SOURCE_VALUES = ['shipping', 'billing', 'any'] as const;

/**
 * Mirrors CampaignConditionType::schema(), the source of truth. Offerable types only.
 * UI metadata, not a validator: CampaignConditionSet enforces on save, and
 * a duplicate here would only drift from it.
 */
export const CAMPAIGN_CONDITION_SCHEMA: Record<CampaignConditionType, CampaignConditionSpec> = {
  user_role: {
    operators: ['in', 'not_in'],
    value: 'string_list',
  },
  customer_ids: {
    operators: ['in', 'not_in'],
    value: 'int_list',
    max: 100,
  },
  currency: {
    operators: ['in', 'not_in'],
    value: 'currency_list',
  },
  payment_method: {
    operators: ['in', 'not_in'],
    value: 'string_list',
  },
  country: {
    operators: ['in', 'not_in'],
    value: 'country_list',
    requireKeys: ['source'],
    sourceValues: COUNTRY_SOURCE_VALUES,
  },
  product_in_cart: {
    operators: ['in', 'not_in'],
    value: 'int_list',
  },
  category_in_cart: {
    operators: ['in', 'not_in'],
    value: 'int_list',
  },
  lifetime_points: {
    operators: ['gte', 'lte', 'gt', 'lt', 'eq', 'between'],
    value: 'int',
  },
  order_count: {
    operators: ['gte', 'lte', 'gt', 'lt', 'eq', 'between'],
    value: 'int',
  },
  lifetime_spend: {
    operators: ['gte', 'lte', 'gt', 'lt', 'eq', 'between'],
    value: 'money',
    requireKeys: ['currency'],
  },
};

/**
 * One entry in a campaign's `conditions`. `value` stays unknown because its
 * shape varies per type (CAMPAIGN_CONDITION_SCHEMA). Plain z.object strips
 * extra keys on submit, which is fine here: a condition has a fixed shape
 * per type, unlike `config`.
 */
export const campaignConditionSchema = z.object({
  type: z.enum(CAMPAIGN_CONDITION_TYPES),
  operator: z.string(),
  value: z.unknown(),
});

export type CampaignCondition = z.infer<typeof campaignConditionSchema>;

/** Mirrors Campaign::NAME_MAX, the source of truth. */
export const CAMPAIGN_NAME_MAX = 191;

/**
 * Mirrors CampaignRestController::update_item()'s mutable fields, the source of truth.
 * The write body for PUT campaigns/{id}. No slug or trigger: both are immutable after create. No priority:
 * only the campaigns table's drag writes it, through campaigns/reorder.
 */
export const campaignUpdateInputSchema = z
  .object({
    name: z
      .string()
      .trim()
      .min(1, __('A campaign needs a name.', 'yayloyalty'))
      .refine(
        (name) => !isOverCharacterLimit(name, CAMPAIGN_NAME_MAX),
        () => ({ message: characterLimitError(CAMPAIGN_NAME_MAX) }),
      ),
    status: statusSchema,
    /** Loose on purpose; see campaignSchema.config. */
    config: z.record(z.string(), z.unknown()),
    /** { match, conditions }; the server also accepts a flat list. */
    conditions: conditionListSchema(campaignConditionSchema),
    starts_at: z.string().nullable(),
    /** Exclusive; see campaignSchema.ends_at. */
    ends_at: z.string().nullable(),
  })
  .refine((data) => isScheduleInOrder(data.starts_at, data.ends_at), {
    message: __('The campaign must end after it starts.', 'yayloyalty'),
    path: ['ends_at'],
  });

export type CampaignUpdateInput = z.infer<typeof campaignUpdateInputSchema>;

/**
 * Mirrors AbstractRestController::dates_in_order(), the source of truth. An open side passes, two
 * set dates must run forward (ends_at is exclusive, so equal is an empty run).
 * String comparison is correct: both are fixed-width UTC YYYY-MM-DD HH:mm:ss.
 */
export function isScheduleInOrder(startsAt: string | null, endsAt: string | null): boolean {
  return !startsAt || !endsAt || startsAt < endsAt;
}

/**
 * Mirrors CampaignRestController::create_item(), the source of truth. The write body for POST campaigns. `trigger` is set only here: it is immutable after create.
 * No `slug`: the server generates it from `name`.
 */
export type CampaignCreateInput = CampaignUpdateInput & { trigger: CreatableCampaignTrigger };

/** Mirrors CampaignRestController::delete_item(), the source of truth. The response of DELETE campaigns/{id}. */
export const deleteResponseSchema = z.object({
  deleted: z.boolean(),
  id: z.number().int(),
});

export type DeleteResponse = z.infer<typeof deleteResponseSchema>;

// Per-trigger config fields

/**
 * Mirrors Campaign::default_config(), the source of truth. Used only when creating: the chooser's
 * templates start from these, and switching the trigger in the builder
 * re-seeds config to the new trigger's defaults, since a stale key from the
 * old trigger would fail Campaign::config_is_valid() on save.
 */
export const DEFAULT_CAMPAIGN_CONFIG: Record<LiteCampaignTrigger, Record<string, unknown>> = {
  purchase: {
    points_per_unit: 1,
    include_tax: false,
    rounding: 'down',
    min_subtotal: 0,
    excluded_product_ids: [],
    excluded_category_ids: [],
  },
  signup: { points: 100 },
  review: { points: 50, require_verified: true, one_per_product: true },
};

/**
 * Mirrors Campaign::config_schema()['purchase'], the source of truth. Config is untyped on the wire,
 * so every key is optional: a stored row may predate one.
 */
export interface PurchaseConfig {
  points_per_unit?: number;
  include_tax?: boolean;
  rounding?: RoundingMode;
  min_subtotal?: number;
  excluded_product_ids?: number[];
  excluded_category_ids?: number[];
  max_points_per_order?: number | null;
}

/** Mirrors Campaign::config_schema()['signup'], the source of truth. */
export interface SignupConfig {
  points?: number;
}

/** Mirrors Campaign::config_schema()['review'], the source of truth. */
export interface ReviewConfig {
  points?: number;
  require_verified?: boolean;
  one_per_product?: boolean;
  media_bonus_points?: number;
}

/** Mirrors YayLoyaltyPro::add_campaign_config_schema()['birthday'], the source of truth. */
export interface BirthdayConfig {
  points?: number;
  /** 0 to BIRTHDAY_DAYS_BEFORE_MAX: how many days before the birthday it may be paid. */
  days_before?: number;
}

/** Mirrors YayLoyaltyPro::add_campaign_config_schema()['birthday']['days_before']['max'], the source of truth. */
export const BIRTHDAY_DAYS_BEFORE_MAX = 30;

/** Mirrors SocialHandler::NETWORKS, the source of truth. */
export const SOCIAL_NETWORKS = ['facebook', 'instagram', 'x', 'tiktok', 'youtube', 'linkedin', 'pinterest'] as const;

export type SocialNetwork = (typeof SOCIAL_NETWORKS)[number];

/** Mirrors SocialHandler::ACTIONS, the source of truth. */
export const SOCIAL_ACTIONS = ['follow', 'share'] as const;

export type SocialAction = (typeof SOCIAL_ACTIONS)[number];

/** Mirrors YayLoyaltyPro::add_campaign_config_schema()['social'], the source of truth. */
export interface SocialConfig {
  network?: SocialNetwork;
  action?: SocialAction;
  /** http or https only; ConfigSpec's `url` type refuses anything else. */
  url?: string;
  points?: number;
}

/** Mirrors YayLoyaltyPro::add_campaign_config_schema()['renewal'], the source of truth. */
export interface RenewalConfig {
  points?: number;
  /** True: the renewal order earns these points instead of its order points. */
  replace_purchase?: boolean;
}

/** Mirrors YayLoyaltyPro::add_campaign_config_schema()['first_order'], the source of truth. */
export interface FirstOrderConfig {
  points?: number;
  /** Store currency; 0 pays any first order. */
  min_subtotal?: number;
}

/** Mirrors YayLoyaltyPro::add_campaign_config_schema()['order_count'], the source of truth. */
export interface OrderCountConfig {
  points?: number;
  /** From 1: the completed order that pays. */
  order_count?: number;
  /** True: every multiple of order_count pays. */
  repeat?: boolean;
}

/** Mirrors YayLoyaltyPro::add_campaign_config_schema()['spend_milestone'], the source of truth. */
export interface SpendMilestoneConfig {
  points?: number;
  /** Store currency, above 0: net spend of completed orders. */
  spend_amount?: number;
  /** True: every multiple of spend_amount pays. */
  repeat?: boolean;
}

/** PHP's FILTER_VALIDATE_URL host rule: ASCII labels of letters, digits and inner hyphens. */
const HTTP_URL_START = /^https?:\/\/[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:\d+)?([/?#]|$)/i;

/** The form's side of ConfigSpec's `url` type: an absolute http or https link the server will accept. */
export function isHttpUrl(value: unknown): boolean {
  if (typeof value !== 'string' || /\s/.test(value) || !HTTP_URL_START.test(value)) {
    return false;
  }

  try {
    return new URL(value).hostname !== '';
  } catch {
    return false;
  }
}

/** The form's side of CampaignRestController::lacks_purchase_rate(): a purchase campaign with no numeric rate could never earn, so saving it is refused. */
export function lacksPurchaseRate(config: Record<string, unknown>): boolean {
  return typeof config.points_per_unit !== 'number';
}
