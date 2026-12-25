import { z } from 'zod';

import { api } from '@/lib/api/api';
import { toDrawerSearchParams, type DrawerPageParams } from '@/lib/api/customer-drawer.api';
import { paginatedSchema } from '@/lib/api/paginated';
import { READ_ONLY } from '@/lib/api/session';
import {
  AdjustPointsInput,
  AdjustPointsPreview,
  AdjustPointsPreviewInput,
  adjustPointsPreviewSchema,
  Customer,
  CustomerBalanceRange,
  CustomerExpiringSoon,
  customerExportIdsSchema,
  customerExportRowsSchema,
  CustomerListRow,
  customerListRowSchema,
  customerSchema,
  CustomerSortDirection,
  CustomerSortKey,
  noMatchSuggestionSchema,
} from '@/lib/schema/customer.schema';
import { LedgerEntry, ledgerEntrySchema, ledgerEnvelopeSchema, LedgerFilterType } from '@/lib/schema/ledger.schema';

/** Every response is parsed, not cast: `.json<T>()` is unchecked, and a bad shape would white-screen a component. */

export async function getCustomer(userId: number): Promise<Customer> {
  return customerSchema.parse(await api.get(`customers/${userId}`).json());
}

export type CustomerLedgerParams = DrawerPageParams & { type?: LedgerFilterType; order?: 'asc' | 'desc' };

/** `GET /customers/{id}/ledger`. Parsed with `ledgerEnvelopeSchema`, not `parsePaginated()`, which would drop `type_counts`. */
export async function getCustomerLedger(userId: number, params: CustomerLedgerParams = {}, signal?: AbortSignal) {
  const searchParams = toDrawerSearchParams(params);

  if (params.type && params.type !== 'all') searchParams.type = params.type;
  if (params.order) searchParams.order = params.order;

  const payload = await api.get(`customers/${userId}/ledger`, { searchParams, signal }).json();

  return ledgerEnvelopeSchema.parse(payload);
}

/** `runId` names the bulk run this belongs to: sent again with the same id, the server writes nothing new. */
export async function adjustCustomerPoints(
  userId: number,
  input: AdjustPointsInput,
  runId?: number,
): Promise<LedgerEntry> {
  const json = {
    points: input.points,
    note: input.note,
    adjust_lifetime: input.adjustLifetime,
    notify: input.notify,
    ...(input.adjustTier === undefined ? {} : { adjust_tier: input.adjustTier }),
    ...(input.customerNote === undefined ? {} : { customer_note: input.customerNote }),
    ...(runId === undefined ? {} : { run_id: runId }),
  };

  return ledgerEntrySchema.parse(await api.post(`customers/${userId}/adjust`, { json }).json());
}

/**
 * `POST /customers/adjust/preview`: the bulk adjust dialog's count and the selection's liability.
 * This only respells camelCase as snake_case.
 */
export async function previewAdjustPoints(
  input: AdjustPointsPreviewInput,
  signal?: AbortSignal,
): Promise<AdjustPointsPreview> {
  const json = {
    ...(input.filters
      ? {
          filters: {
            search: input.filters.search,
            balance_range: input.filters.balanceRange,
            expiring_soon: input.filters.expiringSoon,
            tier: input.filters.tier,
          },
        }
      : {}),
    user_ids: input.userIds ?? [],
    exclude_ids: input.excludeIds ?? [],
  };

  return adjustPointsPreviewSchema.parse(
    await api.post('customers/adjust/preview', { json, signal, context: READ_ONLY }).json(),
  );
}

/** App-side params for getCustomers(); the wire spelling exists only in the request builder. */
export type CustomerListParams = {
  page?: number;
  perPage?: number;
  orderBy?: CustomerSortKey;
  order?: CustomerSortDirection;
  search?: string;
  balanceRange?: CustomerBalanceRange;
  expiringSoon?: CustomerExpiringSoon;
  /** Comma-separated tier ids and/or `none`; '' is no filter. */
  tier?: string;
  showErased?: boolean;
};

const customerListEnvelopeSchema = paginatedSchema(customerListRowSchema).extend({
  // Absent whenever the result is not empty.
  suggestions: z.array(noMatchSuggestionSchema).optional(),
});

/** GET /customers: search, filter, sort and paginate server-side. `signal` lets a multi-page walk cancel. */
export async function getCustomers(params: CustomerListParams = {}, signal?: AbortSignal) {
  const searchParams = toListSearchParams(params);

  if (params.page) searchParams.page = String(params.page);
  if (params.perPage) searchParams.per_page = String(params.perPage);

  const payload = await api.get('customers', { searchParams, signal }).json();

  return customerListEnvelopeSchema.parse(payload);
}

/** GET /customers/export: every matching customer's id, in the list's order. */
export async function getCustomerExportIds(
  params: Omit<CustomerListParams, 'page' | 'perPage'>,
  signal?: AbortSignal,
): Promise<number[]> {
  const payload = await api.get('customers/export', { searchParams: toListSearchParams(params), signal }).json();

  return customerExportIdsSchema.parse(payload).user_ids;
}

/** POST /customers/export: the list rows of up to CUSTOMER_EXPORT_MAX_ROWS customers, in the order given. */
export async function getCustomerExportRows(userIds: number[], signal?: AbortSignal): Promise<CustomerListRow[]> {
  // It only reads, so retry it as ky does a GET: one failed answer would lose the whole export.
  const payload = await api
    .post('customers/export', { json: { user_ids: userIds }, signal, retry: { methods: ['post'] }, context: READ_ONLY })
    .json();

  return customerExportRowsSchema.parse(payload).rows;
}

/** The list's filters and sort as query params. */
function toListSearchParams(params: CustomerListParams): Record<string, string> {
  const searchParams: Record<string, string> = {};

  if (params.orderBy) searchParams.orderby = params.orderBy;
  if (params.order) searchParams.order = params.order;
  if (params.search?.trim()) searchParams.search = params.search.trim();
  if (params.balanceRange && params.balanceRange !== 'any') searchParams.balance_range = params.balanceRange;
  if (params.expiringSoon && params.expiringSoon !== 'off') searchParams.expiring_soon = params.expiringSoon;
  if (params.tier) searchParams.tier = params.tier;
  if (params.showErased) searchParams.erased = 'show';

  return searchParams;
}
