// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { get, post, shown } = vi.hoisted(() => ({
  get: vi.fn(),
  post: vi.fn(),
  // eslint-disable-next-line @typescript-eslint/no-explicit-any -- the screen's props and the picker's state
  shown: { screen: null as any, picker: null as any },
}));

vi.mock('@/lib/is-pro-build', () => ({ IS_PRO_BUILD: true }));
vi.mock('@/lib/api/api', () => ({ api: { get, post }, toastApiError: vi.fn() }));
vi.mock('react-router', () => ({ Outlet: () => null, useSearchParams: () => [new URLSearchParams()] }));
vi.mock('@/components/layout/PageLayout', () => ({
  default: ({ children }: { children: React.ReactNode }) => children,
}));
// The screen, down to the segment picker it draws.
vi.mock('@/pages/customers/components/CustomersScreen', async () => {
  const { useSavedSegmentPicker } = await import('@/pro/customers/customers-saved-segment-picker');

  return {
    CustomersScreen: (props: { filters: { value: CustomerListFilters; onChange: (patch: object) => void } }) => {
      shown.screen = props;
      shown.picker = useSavedSegmentPicker({ filters: props.filters.value, onFiltersChange: props.filters.onChange });
      return null;
    },
  };
});
vi.mock('@/pro', async () => ({
  ...(await vi.importActual<object>('@/pro/customers/CustomersTierFilter')),
  useTiersEnabled: (await vi.importActual<typeof import('@/pro/tiers/tiers.queries')>('@/pro/tiers/tiers.queries'))
    .useTiersEnabled,
}));

import type { CustomerListFilters } from '@/pages/customers/customers-page.filters';
import CustomersPage from '@/pages/customers/CustomersPage';
import { CustomersTierFilter, CustomersTierFilterNote, useTierFilterLabel } from '@/pro/customers/CustomersTierFilter';

const SILVER = {
  id: 2,
  name: 'Silver',
  threshold: 500,
  tier_rank: 1,
  multiplier: '1.25',
  entry_bonus: 0,
  color: '#C0C0C0',
  member_count: 1,
  created_at: '2026-12-25 00:00:00',
  updated_at: '2026-12-25 00:00:00',
};
const GONE = 'Tier no longer exists';
const PICK_ANOTHER = 'No customers match until you pick another tier.';
const segment = (name: string, tier: string[]) => ({
  name,
  filters: { balance_range: 'any', expiring_soon: 'off', tier },
});

let root: Root;
let page: HTMLElement;
/** What GET /tiers does. */
let tiers: () => Promise<unknown>;

const lastTierSent = () =>
  get.mock.calls.filter(([url]) => url === 'customers').at(-1)?.[1].searchParams.tier;

async function render(node: React.ReactNode, tiersEnabled = true) {
  window.yayLoyaltyAdmin = {
    settings: { tiers_enabled: tiersEnabled },
    segments: [segment('Gold members', ['3']), segment('Gold and Silver', ['3', '2'])],
  } as never;
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  await act(async () => root.render(<QueryClientProvider client={client}>{node}</QueryClientProvider>));
  await act(async () => new Promise((resolve) => setTimeout(resolve, 5)));
}

beforeEach(() => {
  (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
  tiers = async () => [SILVER];
  get.mockReset().mockImplementation((url: string) => ({
    json: () => (url === 'tiers' ? tiers() : Promise.resolve({ data: [], total: 0, page: 1, per_page: 10 })),
  }));
  page = document.createElement('div');
  root = createRoot(page);
});
afterEach(() => act(async () => root.unmount()));

describe('the Tier filter on a deleted tier @P-42', () => {
  function Filter({ value }: { value: string }) {
    return (
      <>
        <CustomersTierFilter value={value} onChange={() => {}} disabled={false} />
        <output>{useTierFilterLabel(value)}</output>
        <CustomersTierFilterNote value={value} />
      </>
    );
  }

  it('says the tier no longer exists and what to do', async () => {
    await render(<Filter value="3" />);

    expect(page.querySelector('button')!.textContent).toContain(GONE);
    expect(page.textContent).toContain(PICK_ANOTHER);
  });

  it('names the live tier beside the deleted one, without the note', async () => {
    await render(<Filter value="2,3" />);

    expect(page.querySelector('output')!.textContent).toBe(`Tier: Silver, ${GONE}`);
    expect(page.textContent).not.toContain(PICK_ANOTHER);
  });

  it.each([
    ['is loading', () => new Promise(() => {})],
    ['failed to load', () => Promise.reject(new Error('500'))],
  ])('calls no tier deleted while the tier list %s', async (_, answer) => {
    tiers = answer;
    await render(<Filter value="2,3" />);

    expect(get).toHaveBeenCalled();
    expect(page.textContent).not.toContain(GONE);
    expect(page.textContent).not.toContain(PICK_ANOTHER);
  });

  it('says tiers are off instead', async () => {
    await render(<Filter value="3" />, false);

    expect(page.textContent).toBe('Tiers are off. Turn them on to use this segment.');
  });

  it('shows nothing without a tier filter', async () => {
    await render(<Filter value="" />, false);

    expect(page.textContent).toBe('');
  });
});

describe('picking a segment that filters on a tier @P-42', () => {
  it.each([true, false])('sends its tier and keeps it selected, tiers on: %s', async (tiersEnabled) => {
    await render(<CustomersPage />, tiersEnabled);
    await act(async () => shown.picker.onSelect('Gold members'));
    await act(async () => new Promise((resolve) => setTimeout(resolve, 5)));

    expect(lastTierSent()).toBe('3');
    expect(shown.screen.queryFilters.tier).toBe('3');
    expect(shown.screen.list.isStoreEmpty).toBe(false);
    expect(shown.picker.selected).toBe('Gold members');
  });
});
