// @vitest-environment jsdom
import { QueryClient, QueryClientProvider, type QueryKey } from '@tanstack/react-query';
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const server = vi.hoisted(() => ({ approve: vi.fn(), reject: vi.fn(), adjust: vi.fn(), applyImport: vi.fn() }));

vi.mock('@/lib/api/api', () => ({ api: {}, isAbortError: () => false, getApiErrorMessage: vi.fn() }));
vi.mock('@/lib/api/customer.api', () => ({ adjustCustomerPoints: server.adjust }));
vi.mock('@/lib/api/tools.api', () => ({
  APPLY_CHUNK: 1,
  PREVIEW_CHUNK: 10,
  applyImport: server.applyImport,
  previewImport: async (_id: number, rows: { row: number }[]) => rows.map(({ row }) => ({ row, status: 'ready' })),
}));
vi.mock('@/pro/referral/referral.api', async (importOriginal) => ({
  ...(await importOriginal<object>()),
  approveReferral: server.approve,
  rejectReferral: server.reject,
}));

import { CAMPAIGN_QUERIES } from '@/lib/queries/campaign.queries';
import { CUSTOMER_QUERIES, useAdjustPointsMutation, useBulkAdjustPointsMutation } from '@/lib/queries/customer.queries';
import { DASHBOARD_QUERIES } from '@/lib/queries/dashboard.queries';
import { SETTINGS_QUERIES } from '@/lib/queries/settings.queries';
import { useToolsImport } from '@/pages/tools/tools-import.use-import';
import { DASHBOARD_PRO_QUERIES } from '@/pro/dashboard/dashboard-pro.queries';
import { STORE_LEDGER_QUERIES } from '@/pro/ledger/store-ledger.queries';
import { REFERRAL_QUERIES, useReferralDecisionMutation } from '@/pro/referral/referral.queries';
import { TIER_KEY } from '@/pro/tiers/tiers.queries';

const CUSTOMER = 7;
const POINTS_SCREENS: Record<string, QueryKey> = {
  'drawer balance': CUSTOMER_QUERIES.detail(CUSTOMER).queryKey,
  'Points ledger tab': CUSTOMER_QUERIES.ledger(CUSTOMER, { page: 1 }).queryKey,
  'Activity log tab': CUSTOMER_QUERIES.activity(CUSTOMER, { page: 1 }).queryKey,
  'Referrals tab': ['customer', 'referrals', CUSTOMER, 1],
  Customers: CUSTOMER_QUERIES.list({}).queryKey,
  'Ledger page': STORE_LEDGER_QUERIES.list({}).queryKey,
  'tier card': [...TIER_KEY, 'customer', CUSTOMER],
  Dashboard: DASHBOARD_QUERIES.overview(30).queryKey,
  'Dashboard, Pro panels': DASHBOARD_PRO_QUERIES.overview(30).queryKey,
};
const OTHER_SCREENS: Record<string, QueryKey> = {
  Approvals: REFERRAL_QUERIES.list({ status: 'on_hold' }).queryKey,
  Campaigns: CAMPAIGN_QUERIES.list({}).queryKey,
  Settings: SETTINGS_QUERIES.main.queryKey,
};
const ALL_POINTS = Object.keys(POINTS_SCREENS);

describe('screens refreshed after points move @P-52', () => {
  let client: QueryClient;
  let root: Root;

  /** Renders `useHook` over a cache where every screen was already seen, and returns its value. */
  async function open<T>(useHook: () => T): Promise<{ current: T }> {
    const hook = {} as { current: T };
    const Screen = () => {
      hook.current = useHook();
      return null;
    };
    await act(async () =>
      root.render(
        <QueryClientProvider client={client}>
          <Screen />
        </QueryClientProvider>,
      ),
    );
    return hook;
  }

  /** The screens that load again when next shown. */
  const outOfDate = () =>
    Object.entries({ ...POINTS_SCREENS, ...OTHER_SCREENS })
      .filter(([, key]) => client.getQueryState(key)?.isInvalidated)
      .map(([name]) => name);

  beforeEach(() => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    Object.values(server).forEach((mock) => mock.mockReset());
    client = new QueryClient();
    Object.values({ ...POINTS_SCREENS, ...OTHER_SCREENS }).forEach((key) => client.setQueryData(key, {}));
    root = createRoot(document.createElement('div'));
  });
  afterEach(() => act(async () => root.unmount()));

  it('refreshes them all, and the referral lists, after an approval', async () => {
    const decide = await open(useReferralDecisionMutation);
    await act(() => decide.current.mutateAsync({ id: 1 }));

    expect(server.approve).toHaveBeenCalledWith(1);
    expect(outOfDate()).toEqual([...ALL_POINTS, 'Approvals']);
  });

  it('refreshes the same screens when the server refuses the approval', async () => {
    server.approve.mockRejectedValue(new Error('409'));
    const decide = await open(useReferralDecisionMutation);
    await act(() => decide.current.mutateAsync({ id: 1 }).catch(() => undefined));

    expect(outOfDate()).toEqual([...ALL_POINTS, 'Approvals']);
  });

  it('refreshes the Referrals tab and the referral lists after a rejection', async () => {
    const decide = await open(useReferralDecisionMutation);
    await act(() => decide.current.mutateAsync({ id: 1, reason: 'not_genuine' }));

    expect(server.reject).toHaveBeenCalledWith(1, 'not_genuine');
    expect(outOfDate()).toEqual(expect.arrayContaining(['Referrals tab', 'Approvals']));
  });

  it('refreshes them all after Adjust points on one customer, and nothing else', async () => {
    const adjust = await open(() => useAdjustPointsMutation(CUSTOMER));
    await act(() => adjust.current.mutateAsync({ points: 900 } as never));

    expect(outOfDate()).toEqual(ALL_POINTS);
  });

  it('refreshes them all when the answer to Adjust points is lost', async () => {
    server.adjust.mockRejectedValue(new TypeError('Failed to fetch'));
    const adjust = await open(() => useAdjustPointsMutation(CUSTOMER));
    await act(() => adjust.current.mutateAsync({ points: 900 } as never).catch(() => undefined));

    expect(outOfDate()).toEqual(ALL_POINTS);
  });

  it('refreshes them all after a bulk Adjust points where one customer failed', async () => {
    server.adjust.mockImplementation(async (userId: number) => {
      if (userId === 8) throw new Error('500');
      return { points: 900 };
    });
    const bulk = await open(useBulkAdjustPointsMutation);
    const targets = [CUSTOMER, 8].map((userId) => ({ userId, runId: 1 }));
    const result = await act(() => bulk.current.mutateAsync({ targets, input: { points: 900 } as never }));

    expect(result).toMatchObject({ adjusted: 1, failedTargets: [{ userId: 8 }] });
    expect(outOfDate()).toEqual(ALL_POINTS);
  });

  it('refreshes them all after an import that stopped halfway', async () => {
    server.applyImport.mockResolvedValueOnce([{ row: 2, status: 'imported' }]).mockRejectedValueOnce(new Error('timeout'));
    const tool = await open(useToolsImport);
    const text = 'email,points\na@example.com,10\nb@example.com,20\n';
    await act(() => tool.current.choose({ name: 'points.csv', text: async () => text } as File));
    await act(() => tool.current.apply(false));

    expect(tool.current.state).toMatchObject({ step: 'applied', imported: 1, unconfirmed: 1 });
    expect(outOfDate()).toEqual(ALL_POINTS);
  });
});
