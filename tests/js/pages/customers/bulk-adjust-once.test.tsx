// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import React, { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { CustomerListRow } from '@/lib/schema/customer.schema';
import { DEFAULT_CUSTOMER_LIST_FILTERS } from '@/pages/customers/customers-page.filters';
import type { SelectionState } from '@/pages/customers/customers-page.selection';

const { get, post, toast } = vi.hoisted(() => ({
  get: vi.fn(),
  post: vi.fn(),
  toast: { success: vi.fn(), error: vi.fn(), warning: vi.fn() },
}));

vi.mock('@/lib/api/api', () => ({ api: { get, post }, isAbortError: () => false, toastApiError: vi.fn() }));
vi.mock('sonner', () => ({ toast }));

import { SessionExpiredError } from '@/lib/api/session';
import { fetchCustomerIdsToAdjust } from '@/pages/customers/customers-page.matching-customers';
import { useCustomersBulkActions } from '@/pages/customers/customers-page.bulk-actions';
import { useAdjustPointsPreviewQuery } from '@/lib/queries/customer.queries';

const ERASED = 9;
const INPUT = { points: 5, note: 'bonus', adjustLifetime: true, notify: false };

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
  erased: user_id === ERASED,
});

/** Customers whose adjustment gets no answer. */
let unanswered: Set<number>;
/** The points on the row the server answers with. */
let savedPoints: number;
let adjusted: { userId: number; runId: number }[];
let previewsRead: number;

function serve(matching: number[]) {
  get.mockReturnValue({ json: async () => ({ user_ids: matching }) });
}

beforeEach(() => {
  unanswered = new Set();
  adjusted = [];
  previewsRead = 0;
  get.mockReset();
  toast.success.mockReset();
  toast.error.mockReset();
  toast.warning.mockReset();
  savedPoints = 5;
  post.mockReset().mockImplementation((url: string, { json }) => ({
    json: async () => {
      if (url === 'customers/adjust/preview') {
        previewsRead += 1;
        return { count: 2, selected_liability_points: 10, selected_has_negative: false };
      }
      if (url === 'customers/export') return { rows: json.user_ids.map(row) };

      const userId = Number(url.split('/')[1]);
      adjusted.push({ userId, runId: json.run_id });
      if (unanswered.has(userId)) throw new Error('timeout');

      return {
        id: 1,
        user_id: userId,
        points: savedPoints,
        balance_after: 5,
        type: 'adjust',
        source: 'manual',
        reference_type: null,
        reference_id: null,
        campaign_id: null,
        tier_id: null,
        tier_multiplier: null,
        redemption_id: null,
        order_id: null,
        note: 'bonus',
        customer_note: null,
        actor_id: 1,
        created_at: '2026-12-25 00:00:00',
      };
    },
  }));
});

describe('the customers a bulk adjustment writes to @P-40', () => {
  it('reads every matching id once, past 50,000, without the unticked ones', async () => {
    const matching = Array.from({ length: 50_001 }, (_, index) => index + 1);
    serve(matching);

    const ids = await fetchCustomerIdsToAdjust([], DEFAULT_CUSTOMER_LIST_FILTERS, {
      mode: 'all',
      excludedIds: new Set([2]),
    });

    expect(ids).toEqual(matching.filter((id) => id !== 2));
    expect(get).toHaveBeenCalledTimes(1);
  });

  it('leaves erased records out of "select all" even while the list shows them', async () => {
    serve([1]);

    await fetchCustomerIdsToAdjust(
      [],
      { ...DEFAULT_CUSTOMER_LIST_FILTERS, showErased: true },
      { mode: 'all', excludedIds: new Set() },
    );

    expect(get.mock.calls[0][1].searchParams).not.toHaveProperty('erased');
  });

  it('keeps ticked customers whatever the filter matches now, except erased ones', async () => {
    serve([]);

    const ids = await fetchCustomerIdsToAdjust([row(1)], DEFAULT_CUSTOMER_LIST_FILTERS, {
      mode: 'partial',
      ids: new Set([1, 150, ERASED]),
    });

    expect(ids).toEqual([1, 150]);
  });
});

describe('a bulk adjustment run @P-40', () => {
  let root: Root;
  let actions: ReturnType<typeof useCustomersBulkActions>;
  let select: (selection: SelectionState) => void;

  function Screen() {
    const [selection, setSelection] = useState<SelectionState>({ mode: 'all', excludedIds: new Set() });
    select = setSelection;
    actions = useCustomersBulkActions({
      rows: [],
      queryFilters: DEFAULT_CUSTOMER_LIST_FILTERS,
      sort: { by: 'balance', dir: 'desc' },
      selection,
      setSelection,
    });
    useAdjustPointsPreviewQuery({ filters: DEFAULT_CUSTOMER_LIST_FILTERS, excludeIds: [] }, actions.isAdjustDialogOpen);
    return null;
  }

  const submit = (expectedCount?: number) => act(() => actions.handleAdjustSubmit(INPUT, expectedCount));

  beforeEach(async () => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    root = createRoot(document.createElement('div'));
    await act(async () =>
      root.render(
        <QueryClientProvider client={new QueryClient()}>
          <Screen />
        </QueryClientProvider>,
      ),
    );
    await act(async () => actions.setIsAdjustDialogOpen(true));
  });

  afterEach(() => act(async () => root.unmount()));

  it('adjusts nobody when the count changed, until it is confirmed again', async () => {
    serve([1, 2, 3]);

    await submit(2);

    expect(adjusted).toEqual([]);
    expect(toast.error).toHaveBeenCalledWith('3 customers match now (2 before). Continue?');
    expect(actions.recountedCount).toBe(3);

    await submit(3);

    expect(adjusted.map(({ userId }) => userId)).toEqual([1, 2, 3]);
  });

  it('reads the points of the recounted customers again @B-24', async () => {
    serve([1, 2, 3]);
    expect(previewsRead).toBe(1);

    await submit(2);

    expect(previewsRead).toBe(2);
  });

  it('says to log in and save again when the session expired while reading the ids @P-41', async () => {
    get.mockReturnValue({ json: () => Promise.reject(new SessionExpiredError(false)) });

    await submit();

    expect(adjusted).toEqual([]);
    expect(toast.error.mock.calls.map(([message]) => message)).toEqual([
      'Session expired. Log in, then save again. Nothing was lost.',
    ]);
    expect(actions.isAdjustDialogOpen).toBe(true);
  });

  it('retries only the failed customers under the same run id, then starts a new run', async () => {
    serve([1, 2, 3]);
    unanswered = new Set([2]);
    await submit(3);
    const [{ runId }] = adjusted;
    expect(Number.isSafeInteger(runId) && runId > 0).toBe(true);

    // Ticking again makes another selection of the same customer, still a retry.
    adjusted = [];
    unanswered = new Set();
    await act(async () => select({ mode: 'partial', ids: new Set([2, 4]) }));
    await submit(2);
    expect(adjusted[0]).toEqual({ userId: 2, runId });
    expect(adjusted[1].runId).not.toBe(runId);

    adjusted = [];
    await act(async () => select({ mode: 'partial', ids: new Set([2]) }));
    await submit();
    expect(adjusted[0].userId).toBe(2);
    expect(adjusted[0].runId).not.toBe(runId);
  });

  it('says so when a retry with another amount finds the first adjustment saved', async () => {
    serve([1]);
    unanswered = new Set([1]);
    await submit(1);

    unanswered = new Set();
    savedPoints = 500;
    await submit();

    expect(toast.warning).toHaveBeenCalledTimes(1);
    expect(toast.success).not.toHaveBeenCalled();
  });

  it('does not report a changed count for a ticked list that holds an erased record', async () => {
    await act(async () => select({ mode: 'partial', ids: new Set([1, ERASED]) }));

    await submit(2);

    expect(adjusted.map(({ userId }) => userId)).toEqual([1]);
    expect(toast.error).not.toHaveBeenCalled();
  });
});
