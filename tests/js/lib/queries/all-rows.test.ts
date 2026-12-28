import { QueryClient } from '@tanstack/react-query';
import { describe, expect, it, vi } from 'vitest';

const get = vi.hoisted(() => vi.fn());

vi.mock('@/lib/api/api', () => ({ api: { get } }));

import { setPaginatedRow } from '@/lib/helpers/paginated-row.helper';
import { CAMPAIGN_QUERIES } from '@/lib/queries/campaign.queries';
import { REWARD_QUERIES } from '@/lib/queries/reward.queries';

const DATES = { starts_at: null, ends_at: null, created_at: '2026-12-28 00:00:00', updated_at: '2026-12-28 00:00:00' };
const campaign = (id: number) => ({
  ...DATES,
  id,
  name: `Camp ${id}`,
  slug: `camp-${id}`,
  trigger: 'purchase',
  status: 'active',
  priority: id,
  config: {},
  conditions: [],
  is_builtin: false,
  created_by: 1,
  points_issued: 0,
  is_deletable: true,
});

const REWARD = {
  ...DATES,
  slug: 'reward',
  coupon_code: 'yayloyalty-abcdefgh',
  type: 'fixed_coupon',
  status: 'active',
  sort_order: 0,
  cost_points: 100,
  config: {},
  conditions: [],
  is_builtin: false,
  created_by: 1,
  is_deletable: true,
  redemption_summary: { claimed: 0, redeemed: 0, first_claimed_at: null },
};

/** A route of `total` rows that serves at most 100 a page, as the server does. */
function serve(total: number, row: (id: number) => object) {
  get.mockImplementation((_path: string, { searchParams }: { searchParams: Record<string, string> }) => {
    const perPage = Math.min(100, Number(searchParams.per_page));
    const from = (Number(searchParams.page) - 1) * perPage;
    const data = Array.from({ length: Math.min(perPage, total - from) }, (_, i) => row(from + i + 1));
    return {
      json: async () => ({
        currentPage: Number(searchParams.page),
        totalPages: Math.ceil(total / perPage),
        totalItems: total,
        perPage,
        data,
      }),
    };
  });
}

describe('lists past 100 rows @P-56', () => {
  it('loads every campaign, and a status change writes over its row', async () => {
    serve(125, campaign);
    const client = new QueryClient();
    const { data } = await client.fetchQuery(CAMPAIGN_QUERIES.list());

    expect(data.map((row) => row.id)).toEqual(Array.from({ length: 125 }, (_, i) => i + 1));

    setPaginatedRow(client, ['campaign', 'list'], { ...data[119], status: 'paused' as const });
    expect(client.getQueryData(CAMPAIGN_QUERIES.list().queryKey)?.data[119].status).toBe('paused');
  });

  it('loads every reward', async () => {
    serve(121, (id) => ({ ...REWARD, id, name: `Reward ${id}` }));
    const { data } = await new QueryClient().fetchQuery(REWARD_QUERIES.all());

    expect(data).toHaveLength(121);
    expect(data[118].name).toBe('Reward 119');
  });
});
