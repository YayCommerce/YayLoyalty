import { z } from 'zod';

import { api } from '@/lib/api/api';
import { BALANCE_RANGE_OPTIONS, EXPIRING_SOON_OPTIONS } from '@/pages/customers/customers-page.filters';

/**
 * Mirrors YayLoyalty\Pro\Helpers\CustomerSegmentsHelper::FILTER_SCHEMA, the source of truth.
 * Client for POST/DELETE /customers/segments. The two converters below are the one place the
 * wire shape meets the app's camelCase CustomerListFilters.
 */

/** Keeps the value union, not `string`, so SavedSegment['filters'] is assignable to CustomerListFilters. */
function enumOfOptions<T extends string>(options: readonly { value: T }[]) {
  return z.enum(options.map((option) => option.value) as [T, ...T[]]);
}

const balanceRangeSchema = enumOfOptions(BALANCE_RANGE_OPTIONS);
const expiringSoonSchema = enumOfOptions(EXPIRING_SOON_OPTIONS);

/** What the REST route and window.yayLoyaltyAdmin.segments carry. */
const savedSegmentWireSchema = z.object({
  name: z.string(),
  filters: z.object({
    balance_range: balanceRangeSchema,
    expiring_soon: expiringSoonSchema,
    /** Tier ids as strings, a deleted tier's too, plus `none`; a segment saved before tiers has no key. */
    tier: z.array(z.string()).default([]),
  }),
});

type SavedSegmentWire = z.infer<typeof savedSegmentWireSchema>;

export const savedSegmentSchema = z.object({
  name: z.string(),
  filters: z.object({
    balanceRange: balanceRangeSchema,
    expiringSoon: expiringSoonSchema,
    /** CustomerListFilters' comma-separated spelling of the wire list. */
    tier: z.string(),
  }),
});

export type SavedSegment = z.infer<typeof savedSegmentSchema>;

function toWireFilters({ balanceRange, expiringSoon, tier }: SavedSegment['filters']): SavedSegmentWire['filters'] {
  return { balance_range: balanceRange, expiring_soon: expiringSoon, tier: tier ? tier.split(',') : [] };
}

function fromWire({ name, filters }: SavedSegmentWire): SavedSegment {
  return {
    name,
    filters: {
      balanceRange: filters.balance_range,
      expiringSoon: filters.expiring_soon,
      tier: filters.tier.join(','),
    },
  };
}

/** Parses the wire list and converts it to the app shape. */
function parseSegments(payload: unknown): SavedSegment[] {
  return z.array(savedSegmentWireSchema).parse(payload).map(fromWire);
}

export async function saveSegment(name: string, filters: SavedSegment['filters']): Promise<SavedSegment[]> {
  const payload = await api.post('customers/segments', { json: { name, filters: toWireFilters(filters) } }).json();

  return parseSegments(payload);
}

/** Mirrors CustomerSegmentsHelper::MAX_NAME_LENGTH. */
const SEGMENT_NAME_MAX = 60;

/** Cuts as CustomerSegmentsHelper::sanitize_name() does. `maxLength` counts UTF-16 units, so it can split a letter from its accent. */
export function limitSegmentName(name: string): string {
  // Firefox before 125 has no Segmenter; the server still cuts.
  if (!('Segmenter' in Intl)) return name;

  const letters = Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(name));

  return letters
    .slice(0, SEGMENT_NAME_MAX)
    .map(({ segment }) => segment)
    .join('');
}

/** `name` goes in the JSON body, not the URL: it is arbitrary text. */
export async function removeSegment(name: string): Promise<SavedSegment[]> {
  const payload = await api.delete('customers/segments', { json: { name } }).json();

  return parseSegments(payload);
}

/** The segments PHP localised at render; a broken payload degrades to an empty list. */
export function readSegmentsFromLocalize(): SavedSegment[] {
  const result = z.array(savedSegmentWireSchema).safeParse(window.yayLoyaltyAdmin?.segments ?? []);

  return result.success ? result.data.map(fromWire) : [];
}
