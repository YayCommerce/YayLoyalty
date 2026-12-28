import { z } from 'zod';

import { characterLimitError, isOverCharacterLimit } from '@/lib/helpers/text.helper';

/**
 * Mirrors CustomerRestController::define_item_schema(), the source of truth.
 * Every aggregate is server-owned, so there is no write shape.
 */

/** Row counts behind the drawer's tab labels. */
export const customerCountsSchema = z.object({
  ledger: z.number().int(),
  activity: z.number().int(),
  redemptions: z.number().int(),
});

/**
 * What a deleted customer leaves behind; non-null exactly when `deleted_at` is.
 * `void_coupons` and `counted_in_members` are null until their features exist.
 * `void_coupons.example` is one illustrative label ("$5 off"), not a list.
 */
export const looseEndsSchema = z.object({
  void_coupons: z
    .object({
      count: z.number().int(),
      example: z.string().nullable(),
    })
    .nullable(),
  counted_in_members: z.boolean().nullable(),
  kept_ledger_entries: z.number().int(),
});

export type LooseEnds = z.infer<typeof looseEndsSchema>;

/**
 * The expiring-batch summary. Always null until `CustomerItemFormatter` builds it from the lots.
 * `batches: null` means the inactivity model, which has no batches at all, not zero of them.
 * It carries figures only: percentages and money are derived client-side.
 */
export const drawerExpiryBatchSchema = z.object({
  earned_from: z.string(),
  earned_to: z.string(),
  points: z.number().int(),
  expires_at: z.string(),
});

export const drawerExpirySchema = z.object({
  expiring_points: z.number().int(),
  expires_at: z.string(),
  safe_points: z.number().int(),
  reminders: z.object({
    sent_at: z.string().nullable(),
    next_due_at: z.string().nullable(),
    reminder_days: z.number().int(),
  }),
  batches: z.array(drawerExpiryBatchSchema).nullable(),
});

export type DrawerExpiry = z.infer<typeof drawerExpirySchema>;

/**
 * How the balance went negative. Always null until the server walks the ledger backwards.
 * `shape` is an enum, so an unknown value fails at parse time instead of rendering a half-filled story.
 * `'other'` means an adjustment or an expiry, not a refund, caused the deficit, so the panel explains it generically.
 */
export const drawerNegativeBalanceShapeSchema = z.enum(['refund_reversal', 'other']);
export type DrawerNegativeBalanceShape = z.infer<typeof drawerNegativeBalanceShapeSchema>;

const drawerNegativeBalanceLegSchema = z.object({
  order_id: z.number().int(),
  points: z.number().int(),
  occurred_at: z.string(),
});

export const drawerNegativeBalanceSchema = z.object({
  shape: drawerNegativeBalanceShapeSchema,
  earned: drawerNegativeBalanceLegSchema.nullable(),
  spent: z
    .object({
      order_id: z.number().int(),
      points: z.number().int(),
      /** Discount value in store currency, e.g. "10.00": a string like other money values, never a formatted price. */
      value: z.string(),
    })
    .nullable(),
  reversed: drawerNegativeBalanceLegSchema.nullable(),
  /** The ledger row this story is about, which the ledger tab marks. */
  cause_ledger_id: z.number().int().nullable(),
  deficit: z.number().int(),
});

export type DrawerNegativeBalance = z.infer<typeof drawerNegativeBalanceSchema>;

/** Mirrors CustomerListFormatter::format_row(), the source of truth. One row of GET /customers, a JOIN projection with name/email. */
export const customerListRowSchema = z.object({
  user_id: z.number().int(),
  name: z.string(),
  email: z.string(),
  /** Signed: a clawback after a refund can legitimately push this below zero. */
  balance: z.number().int(),
  pending_points: z.number().int(),
  /** Signed. Unaffected by redemptions, so spending never lowers it. */
  lifetime_earned: z.number().int(),
  last_activity_at: z.string().nullable(),
  expires_at: z.string().nullable(),
  /** May name a deleted tier; null while the customer has no tier. */
  tier_id: z.number().int().nullable(),
  /** A record a privacy erase moved to an anonymous id. */
  erased: z.boolean(),
});

export type CustomerListRow = z.infer<typeof customerListRowSchema>;

/** Mirrors `CustomerExportRestController::MAX_ROWS`, the source of truth. */
export const CUSTOMER_EXPORT_MAX_ROWS = 1000;

/** Mirrors CustomerExportRestController's two answers, the source of truth. */
export const customerExportIdsSchema = z.object({ user_ids: z.array(z.number().int()) });
export const customerExportRowsSchema = z.object({ rows: z.array(customerListRowSchema) });

/**
 * GET /customers/{id}: the list row plus the drawer-only aggregates and panels.
 * It carries name and email so a deep link or a refresh has an identity to render.
 * No `tier_id`: the drawer reads the tier from Pro's own route.
 */
export const customerSchema = customerListRowSchema.omit({ tier_id: true }).extend({
  lifetime_redeemed: z.number().int(),
  joined_at: z.string().nullable(),
  updated_at: z.string().nullable(),
  /** Derived from the latest account_deleted activity row while the WP user is gone. Never a column. */
  deleted_at: z.string().nullable(),
  counts: customerCountsSchema,
  loose_ends: looseEndsSchema.nullable(),
  expiry: drawerExpirySchema.nullable(),
  negative_balance: drawerNegativeBalanceSchema.nullable(),
});

export type Customer = z.infer<typeof customerSchema>;

/**
 * Mirrors the keys of CustomerRowFilters::candidates_for_no_match(), the source of truth.
 * A "which filter to drop" suggestion, mapped in customers-page.filter-suggestions.ts.
 */
export const noMatchSuggestionSchema = z.object({
  key: z.enum(['search', 'balance_range', 'expiring_soon', 'tier']),
  count: z.number().int(),
});

export type NoMatchSuggestion = z.infer<typeof noMatchSuggestionSchema>;

/** Filter/sort value unions, here because customer.api.ts needs them and lib/ must not import pages/. */
export type CustomerBalanceRange = 'any' | 'negative' | '0-1000' | '1000-10000' | '10000-plus';
export type CustomerExpiringSoon = 'off' | '30' | '90' | 'no_expiry';
export type CustomerSortKey = 'name' | 'balance' | 'pending' | 'lifetime' | 'last_activity' | 'expires' | 'tier';
export type CustomerSortDirection = 'asc' | 'desc';

/** Mirrors `PointsMath::MAX_MANUAL_POINTS`, the source of truth. */
export const MAX_MANUAL_POINTS = 999999999;

/** Mirrors `LedgerEntry::NOTE_MAX`, the source of truth. */
export const MAX_REASON_LENGTH = 500;

/** Request body for POST /customers/{id}/adjust — `adjustLifetime`, `adjustTier` and `customerNote` map to the wire's `adjust_lifetime`, `adjust_tier` and `customer_note` in customer.api.ts; `notify` goes as is. */
export const adjustPointsSchema = z.object({
  points: z.number().int().min(-MAX_MANUAL_POINTS).max(MAX_MANUAL_POINTS),
  note: z
    .string()
    .min(1)
    .refine(
      (note) => !isOverCharacterLimit(note, MAX_REASON_LENGTH),
      () => ({ message: characterLimitError(MAX_REASON_LENGTH) }),
    ),
  adjustLifetime: z.boolean(),
  adjustTier: z.boolean().optional(),
  notify: z.boolean(),
  customerNote: z.string().optional(),
});

export type AdjustPointsInput = z.infer<typeof adjustPointsSchema>;

/** Mirrors CustomerAdjustPreviewRestController::preview(), the source of truth. `count` is null unless filters were sent. */
export const adjustPointsPreviewSchema = z.object({
  count: z.number().int().nullable(),
  /** Positive balances the selection holds; balances below zero are not liability. */
  selected_liability_points: z.number().int(),
  /** Whether any selected balance is below zero: points added there only count once the balance passes 0. */
  selected_has_negative: z.boolean(),
});

export type AdjustPointsPreview = z.infer<typeof adjustPointsPreviewSchema>;

/**
 * `filters` + `excludeIds` for "select all matching"; `userIds` for a ticked list, which knows its own
 * count. Typed structurally, not as `CustomerListFilters`, so this lib-level module
 * never imports from `pages/customers/`.
 */
export type AdjustPointsPreviewInput = {
  filters?: { search: string; balanceRange: string; expiringSoon: string; tier: string };
  userIds?: number[];
  excludeIds?: number[];
};
