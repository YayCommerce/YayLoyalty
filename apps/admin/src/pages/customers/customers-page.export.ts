import { getCustomerExportIds, getCustomerExportRows } from '@/lib/api/customer.api';
import { downloadCsv, toCsv } from '@/lib/helpers/csv.helper';
import { formatWPDate } from '@/lib/helpers/format.helper';
import { CUSTOMER_EXPORT_MAX_ROWS, type CustomerListRow } from '@/lib/schema/customer.schema';
import type { CustomerListFilters } from './customers-page.filters';
import { isRowSelected, type SelectionState } from './customers-page.selection';
import type { SortDirection, SortKey } from './customers-page.sort';

const CSV_HEADERS = [
  'User ID',
  'Name',
  'Email',
  'Balance',
  'Pending points',
  'Lifetime earned',
  'Last activity',
  'Expires',
] as const;

/**
 * Every customer matching the filters, or only the selected ones, in the list's order. The ids are read
 * once up front, so a balance that changes midway can't repeat or skip a customer.
 */
export async function fetchCustomersForExport(
  filters: CustomerListFilters,
  sort: { by: SortKey; dir: SortDirection },
  signal?: AbortSignal,
  selection?: SelectionState,
): Promise<CustomerListRow[]> {
  const matching = await getCustomerExportIds({ ...filters, orderBy: sort.by, order: sort.dir }, signal);
  const ids = selection ? matching.filter((id) => isRowSelected(selection, id)) : matching;

  return fetchCustomerRows(ids, signal);
}

/** These customers' list rows, in the order given; an id with no loyalty record is left out. */
export async function fetchCustomerRows(ids: number[], signal?: AbortSignal): Promise<CustomerListRow[]> {
  const rows: CustomerListRow[] = [];

  // Sequential, like fetchAllPages(): it runs from a click, and parallel reads are worse for the server.
  for (let start = 0; start < ids.length; start += CUSTOMER_EXPORT_MAX_ROWS) {
    rows.push(...(await getCustomerExportRows(ids.slice(start, start + CUSTOMER_EXPORT_MAX_ROWS), signal)));
  }

  return rows;
}

export function buildCustomersCsv(rows: CustomerListRow[]): string {
  return toCsv(
    CSV_HEADERS,
    rows.map((row) => [
      row.user_id,
      row.name,
      row.email,
      row.balance,
      row.pending_points,
      row.lifetime_earned,
      siteDateCell(row.last_activity_at),
      siteDateCell(row.expires_at),
    ]),
  );
}

/** A stored UTC datetime in the site time zone, sortable; null is an empty cell. */
function siteDateCell(utc: string | null): string {
  return utc ? formatWPDate(utc, 'Y-m-d H:i:s') : '';
}

export function exportCustomersToCsv(rows: CustomerListRow[]): void {
  downloadCsv('customers', buildCustomersCsv(rows));
}
