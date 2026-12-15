import { getSettings, setSettings } from '@wordpress/date';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { CustomerListRow } from '@/lib/schema/customer.schema';
import { DEFAULT_CUSTOMER_LIST_FILTERS } from '@/pages/customers/customers-page.filters';

const get = vi.fn();
const post = vi.fn();

vi.mock('@/lib/api/api', () => ({
  api: { get: (...args: unknown[]) => get(...args), post: (...args: unknown[]) => post(...args) },
}));

const { buildCustomersCsv, fetchCustomersForExport } = await import('@/pages/customers/customers-page.export');

describe('buildCustomersCsv', () => {
  const original = getSettings();

  beforeEach(() => {
    setSettings({ ...original, timezone: { ...original.timezone, offset: 7, string: 'Asia/Ho_Chi_Minh' } });
  });

  afterEach(() => setSettings(original));

  it('writes last activity and expiry in the site time zone', () => {
    const row = {
      user_id: 1,
      name: 'A',
      email: 'a@example.com',
      balance: 10,
      pending_points: 0,
      lifetime_earned: 10,
      last_activity_at: '2026-11-30 20:00:00',
      expires_at: null,
    } as unknown as CustomerListRow;

    const [, line] = buildCustomersCsv([row]).split('\r\n');

    expect(line).toBe('1,A,a@example.com,10,0,10,2026-12-01 03:00:00,');
  });
});

describe('fetchCustomersForExport @P-23', () => {
  const SORT = { by: 'balance', dir: 'desc' } as const;

  /** The server: `count` customers listed highest id first, at most 1,000 rows an answer. */
  function serve(count: number): number[] {
    const ids = Array.from({ length: count }, (_, index) => count - index);
    get.mockReturnValue({ json: async () => ({ user_ids: ids }) });
    post.mockImplementation((_url: string, { json }: { json: { user_ids: number[] } }) => {
      if (json.user_ids.length > 1000) throw new Error('maxItems');
      return { json: async () => ({ rows: json.user_ids.map(row) }) };
    });
    return ids;
  }

  const row = (user_id: number): CustomerListRow => ({
    user_id,
    name: 'A',
    email: 'a@example.com',
    balance: 1,
    pending_points: 0,
    lifetime_earned: 1,
    last_activity_at: null,
    expires_at: null,
    tier_id: null,
    erased: false,
  });

  beforeEach(() => {
    get.mockReset();
    post.mockReset();
  });

  it('returns every customer once, in order, past 50,000', async () => {
    const ids = serve(50_001);

    const rows = await fetchCustomersForExport(DEFAULT_CUSTOMER_LIST_FILTERS, SORT);

    expect(rows.map((customer) => customer.user_id)).toEqual(ids);
  });

  it('returns only the selected customers', async () => {
    serve(5);

    const rows = await fetchCustomersForExport(DEFAULT_CUSTOMER_LIST_FILTERS, SORT, undefined, {
      mode: 'all',
      excludedIds: new Set([4, 2]),
    });

    expect(rows.map((customer) => customer.user_id)).toEqual([5, 3, 1]);
  });

  it('asks for no rows when nobody matches', async () => {
    serve(0);

    expect(await fetchCustomersForExport(DEFAULT_CUSTOMER_LIST_FILTERS, SORT)).toEqual([]);
    expect(post).not.toHaveBeenCalled();
  });
});
