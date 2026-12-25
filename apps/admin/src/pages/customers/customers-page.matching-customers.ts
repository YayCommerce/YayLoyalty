import { getCustomerExportIds } from '@/lib/api/customer.api';
import type { CustomerListRow } from '@/lib/schema/customer.schema';
import { fetchCustomerRows } from './customers-page.export';
import type { CustomerListFilters } from './customers-page.filters';
import { isRowSelected, type SelectionState } from './customers-page.selection';

/**
 * The customers a bulk adjustment writes to, erased records left out. Read once before the first write, so a
 * balance that changes midway can't repeat or skip a customer.
 */
export async function fetchCustomerIdsToAdjust(
  loadedRows: CustomerListRow[],
  filters: CustomerListFilters,
  selection: SelectionState,
  signal?: AbortSignal,
): Promise<number[]> {
  if (selection.mode === 'all') {
    const matching = await getCustomerExportIds({ ...filters, showErased: false }, signal);
    return matching.filter((id) => isRowSelected(selection, id));
  }

  const rows = isSelectionFullyLoaded(loadedRows, selection)
    ? resolveSelectedCustomers(loadedRows, selection)
    : await fetchCustomerRows([...selection.ids], signal);

  return rows.filter((row) => !row.erased).map((row) => row.user_id);
}

/** Narrows a matching set to the rows the user picked. */
export function resolveSelectedCustomers(rows: CustomerListRow[], selection: SelectionState): CustomerListRow[] {
  return rows.filter((row) => isRowSelected(selection, row.user_id));
}

/**
 * Whether every selected row is already in `loadedRows`, so a bulk action
 * can skip the fetch. Never true for 'all' mode, which includes rows never fetched.
 */
export function isSelectionFullyLoaded(loadedRows: CustomerListRow[], selection: SelectionState): boolean {
  if (selection.mode !== 'partial') return false;

  const loadedIds = new Set(loadedRows.map((row) => row.user_id));
  return [...selection.ids].every((id) => loadedIds.has(id));
}
