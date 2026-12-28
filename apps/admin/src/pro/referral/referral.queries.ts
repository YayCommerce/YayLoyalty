import { keepPreviousData, queryOptions, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { invalidatePointsViews } from '@/lib/queries/customer.queries';
import type { AdminRejectReason } from './approvals/approvals.copy';
import type { ReferralSettingsUpdate } from './referral-settings.schema';
import {
  approveReferral,
  getCustomerReferrals,
  getReferrals,
  getReferralSettings,
  postReferralSettings,
  rejectReferral,
  type ReferralListParams,
} from './referral.api';

export const REFERRAL_QUERIES = {
  settings: queryOptions({
    queryKey: ['referral', 'settings'],
    queryFn: getReferralSettings,
  }),
  list: (params: ReferralListParams) =>
    queryOptions({
      queryKey: ['referral', 'list', params],
      queryFn: ({ signal }) => getReferrals(params, signal),
      // Paging and filtering must not flash a skeleton over rows already on screen.
      placeholderData: keepPreviousData,
      retry: 1,
    }),
};

/** Keyed `['customer', kind, userId]` like the drawer's other tabs, so a bare `['customer']` invalidation reaches it. */
export function useCustomerReferralsQuery(userId: number, page: number) {
  return useQuery({
    queryKey: ['customer', 'referrals', userId, page],
    queryFn: ({ signal }) => getCustomerReferrals(userId, page, signal),
    placeholderData: keepPreviousData,
  });
}

export function useReferralListQuery(params: ReferralListParams) {
  return useQuery(REFERRAL_QUERIES.list(params));
}

/** The held count for the Approvals badges: one row is enough, the store-wide `counts` come with it. */
export function useHeldReferralCount(): number {
  const query = useReferralListQuery({ perPage: 1, status: 'on_hold' });

  return query.data?.counts.on_hold ?? 0;
}

/** Approve or reject one held referral; the referral lists and every screen that shows points refetch once it settles. */
export function useReferralDecisionMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationKey: ['referral', 'decide'],
    mutationFn: ({ id, reason }: { id: number; reason?: AdminRejectReason }) =>
      reason ? rejectReferral(id, reason) : approveReferral(id),
    onSettled: () => {
      invalidatePointsViews(queryClient);

      return queryClient.invalidateQueries({ queryKey: ['referral', 'list'] });
    },
  });
}

export function useReferralSettingsQuery() {
  return useQuery(REFERRAL_QUERIES.settings);
}

export function useSaveReferralSettingsMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationKey: ['referral', 'settings', 'save'],
    mutationFn: (data: ReferralSettingsUpdate) => postReferralSettings(data),
    onSuccess: (settings) => {
      queryClient.setQueryData(REFERRAL_QUERIES.settings.queryKey, settings);
    },
  });
}
