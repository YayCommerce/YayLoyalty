// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { get, post, remove } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), remove: vi.fn() }));

vi.mock('@/lib/api/api', () => ({ api: { get, post, delete: remove }, toastApiError: vi.fn() }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/helpers/points.helper', () => ({ formatCount: String, formatPoints: String, shortPoints: String }));
vi.mock('@/lib/helpers/format.helper', () => ({ formatStoreDecimal: String }));
vi.mock('@/pro/tiers/TierFormDialog', () => ({ TierFormDialog: () => null }));
// The menu's own behaviour is Radix's: draw its items as plain buttons.
vi.mock('@/components/ui/dropdown-menu', () => ({
  DropdownMenu: ({ children }: { children: React.ReactNode }) => children,
  DropdownMenuTrigger: () => null,
  DropdownMenuContent: ({ children }: { children: React.ReactNode }) => children,
  DropdownMenuItem: ({ children, onSelect }: { children: React.ReactNode; onSelect: () => void }) => (
    <button onClick={onSelect}>{children}</button>
  ),
}));

import { DEFAULT_CUSTOMER_LIST_FILTERS } from '@/pages/customers/customers-page.filters';
import { useSavedSegmentPicker } from '@/pro/customers/customers-saved-segment-picker';
import { TierCatalog } from '@/pro/tiers/TierCatalog';

const tier = (id: number, name: string) => ({
  id,
  name,
  threshold: id * 100,
  tier_rank: id,
  multiplier: '1.25',
  entry_bonus: 0,
  color: '#C0C0C0',
  member_count: 1,
  created_at: '2026-12-25 00:00:00',
  updated_at: '2026-12-25 00:00:00',
});
const segment = (name: string, ids: string[]) => ({
  name,
  filters: { balance_range: 'any', expiring_soon: 'off', tier: ids },
});

describe('the Delete tier dialog @P-42', () => {
  let root: Root;
  let client: QueryClient;
  let picker: ReturnType<typeof useSavedSegmentPicker>;

  function Picker() {
    picker = useSavedSegmentPicker({
      filters: { ...DEFAULT_CUSTOMER_LIST_FILTERS, tier: '3' },
      onFiltersChange: () => {},
    });
    return null;
  }

  /** Runs a step, then lets the requests it started answer. */
  const step = async (run: () => void) => {
    await act(async () => run());
    await act(async () => new Promise((resolve) => setTimeout(resolve, 5)));
  };
  const show = (node: React.ReactNode) =>
    step(() => root.render(<QueryClientProvider client={client}>{node}</QueryClientProvider>));
  const click = (scope: ParentNode, label: string) =>
    step(() => [...scope.querySelectorAll('button')].filter((button) => button.textContent === label).at(-1)!.click());
  const dialog = () => document.querySelector('[role="dialog"]')!;

  beforeEach(() => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    globalThis.ResizeObserver ??= class {
      observe() {}
      unobserve() {}
      disconnect() {}
    };
    window.yayLoyaltyAdmin = {
      settings: { tiers_enabled: true },
      segments: [segment('Gold members', ['2', '3']), segment('Tier 33', ['33']), segment('No tier', ['none'])],
    } as never;
    get.mockReset().mockReturnValue({ json: async () => [tier(2, 'Silver'), tier(3, 'Gold')] });
    remove.mockReset().mockReturnValue({ json: async () => ({ deleted: true, id: 3 }) });
    client = new QueryClient();
    const container = document.body.appendChild(document.createElement('div'));
    root = createRoot(container);
  });
  afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
  });

  it('lists the segments on the tier, one saved in this visit too, and still deletes', async () => {
    await show(<Picker />);
    const saved = {
      name: 'Just saved',
      filters: { balanceRange: 'any' as const, expiringSoon: 'off' as const, tier: '3' },
    };
    await act(async () => picker.onSaved([...picker.segments, saved]));
    expect(picker.selected).toBe('Just saved');

    client.setQueryData(['customer', 'list', { tier: '3' }], { data: [] });
    await show(<TierCatalog />);
    await click(document, 'Delete');

    expect([...dialog().querySelectorAll('li')].map((item) => item.textContent)).toEqual([
      'Gold members',
      'Just saved',
    ]);

    await click(dialog(), 'Delete');
    expect(remove).toHaveBeenCalledWith('tiers/3');
    expect(client.getQueryState(['customer', 'list', { tier: '3' }])!.isInvalidated).toBe(true);
  });
});
