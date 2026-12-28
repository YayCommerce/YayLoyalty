import { keepPreviousData, queryOptions, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { QueryClient } from '@tanstack/react-query';

import {
  getCustomerActivity,
  getCustomerRedemptions,
  type CustomerActivityParams,
  type DrawerPageOnlyParams,
} from '@/lib/api/customer-drawer.api';
import {
  adjustCustomerPoints,
  getCustomer,
  getCustomerLedger,
  getCustomers,
  previewAdjustPoints,
  type CustomerLedgerParams,
  type CustomerListParams,
} from '@/lib/api/customer.api';
import { settleInChunks } from '@/lib/helpers/settle-in-chunks.helper';
import type { AdjustPointsInput, AdjustPointsPreviewInput } from '@/lib/schema/customer.schema';

/** `['customer', kind, userId]`, built in one place so the drawer's keys cannot drift apart. */
function customerKeyPrefix(kind: 'detail' | 'ledger' | 'activity' | 'redemptions', userId: number) {
  return ['customer', kind, userId] as const;
}

export const CUSTOMER_QUERIES = {
  detail: (userId: number) =>
    queryOptions({
      queryKey: customerKeyPrefix('detail', userId),
      queryFn: () => getCustomer(userId),
      enabled: userId > 0,
    }),

  ledger: (userId: number, params: CustomerLedgerParams) =>
    queryOptions({
      queryKey: [...customerKeyPrefix('ledger', userId), params],
      queryFn: () => getCustomerLedger(userId, params),
      enabled: userId > 0,
      // Paging/filtering must not flash a skeleton over rows already on screen.
      placeholderData: keepPreviousData,
      retry: 1,
    }),

  list: (params: CustomerListParams) =>
    queryOptions({
      queryKey: ['customer', 'list', params],
      queryFn: () => getCustomers(params),
      // Every page/sort/filter change is a new key; without this the skeleton flashes on each.
      placeholderData: keepPreviousData,
      // Safe for an idempotent GET; the adjust mutation must never auto-retry.
      retry: 1,
    }),

  activity: (userId: number, params: CustomerActivityParams) =>
    queryOptions({
      queryKey: [...customerKeyPrefix('activity', userId), params],
      queryFn: () => getCustomerActivity(userId, params),
      enabled: userId > 0,
      placeholderData: keepPreviousData,
      retry: 1,
    }),

  redemptions: (userId: number, params: DrawerPageOnlyParams) =>
    queryOptions({
      queryKey: [...customerKeyPrefix('redemptions', userId), params],
      queryFn: () => getCustomerRedemptions(userId, params),
      enabled: userId > 0,
      placeholderData: keepPreviousData,
      retry: 1,
    }),

  /** The bulk adjust dialog's count/liability. staleTime 0: each open reads the store as it is now. */
  adjustPreview: (input: AdjustPointsPreviewInput, enabled: boolean) =>
    queryOptions({
      queryKey: ['customer', 'adjust-preview', input],
      queryFn: ({ signal }) => previewAdjustPoints(input, signal),
      enabled,
      staleTime: 0,
      refetchOnWindowFocus: false,
      retry: 1,
    }),
};

export function useCustomerQuery(userId: number) {
  return useQuery(CUSTOMER_QUERIES.detail(userId));
}

export function useCustomerLedgerQuery(userId: number, params: CustomerLedgerParams) {
  return useQuery(CUSTOMER_QUERIES.ledger(userId, params));
}

export function useCustomersQuery(params: CustomerListParams = {}) {
  return useQuery(CUSTOMER_QUERIES.list(params));
}

export function useCustomerActivityQuery(userId: number, params: CustomerActivityParams) {
  return useQuery(CUSTOMER_QUERIES.activity(userId, params));
}

export function useCustomerRedemptionsQuery(userId: number, params: DrawerPageOnlyParams) {
  return useQuery(CUSTOMER_QUERIES.redemptions(userId, params));
}

export function useAdjustPointsPreviewQuery(input: AdjustPointsPreviewInput, enabled: boolean) {
  return useQuery(CUSTOMER_QUERIES.adjustPreview(input, enabled));
}

export function useAdjustPointsMutation(userId: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationKey: ['customer', 'adjust', userId],
    mutationFn: (input: AdjustPointsInput) => adjustCustomerPoints(userId, input),
    // onSettled: when the answer is lost, the server may still have saved the points.
    onSettled: () => invalidatePointsViews(queryClient),
  });
}

/** Refreshes every screen that shows points. Every write that moves points calls it. */
export function invalidatePointsViews(queryClient: QueryClient) {
  void queryClient.invalidateQueries({ queryKey: ['customer'] });
  // TIER_KEY in src/pro/, which this file can't import.
  void queryClient.invalidateQueries({ queryKey: ['tier'] });
  void queryClient.invalidateQueries({ queryKey: ['dashboard'] });
}

export type BulkAdjustTarget = { userId: number; runId: number };

/**
 * One POST /customers/{id}/adjust per customer, through settleInChunks();
 * a failed customer does not abort the rest. Safe to repeat only with
 * the same `runId`: the server then adjusts each customer once.
 */
export function useBulkAdjustPointsMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationKey: ['customer', 'adjust', 'bulk'],
    mutationFn: async ({ targets, input }: { targets: BulkAdjustTarget[]; input: AdjustPointsInput }) => {
      let keptEarlier = 0;
      const { succeeded, failedItems } = await settleInChunks(targets, async ({ userId, runId }) => {
        const entry = await adjustCustomerPoints(userId, input, runId);
        // The server answers a repeated run id with the row it saved then.
        if (entry.points !== input.points) keptEarlier++;
      });

      return { adjusted: succeeded - keptEarlier, keptEarlier, failedTargets: failedItems };
    },
    // onSettled: a partly failed batch still moved real balances.
    onSettled: () => invalidatePointsViews(queryClient),
  });
}
