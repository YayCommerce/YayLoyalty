import { dateI18n } from '@wordpress/date';

import { downloadCsv, toCsv } from '@/lib/helpers/csv.helper';
import { utcToDate } from '@/lib/helpers/format.helper';
import type { CustomerListRow } from '@/lib/schema/customer.schema';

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

/** A stored UTC datetime in the site time zone, in the ledger export's sortable format. */
function siteDateCell(utc: string | null): string {
  return utc ? dateI18n('Y-m-d H:i:s', utcToDate(utc)) : '';
}

export function exportCustomersToCsv(rows: CustomerListRow[]): void {
  downloadCsv('customers', buildCustomersCsv(rows));
}
