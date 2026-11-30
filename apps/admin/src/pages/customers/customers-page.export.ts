import { downloadCsv, toCsv } from '@/lib/helpers/csv.helper';
import { formatWPDate } from '@/lib/helpers/format.helper';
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

/** A stored UTC datetime in the site time zone, sortable; null is an empty cell. */
function siteDateCell(utc: string | null): string {
  return utc ? formatWPDate(utc, 'Y-m-d H:i:s') : '';
}

export function exportCustomersToCsv(rows: CustomerListRow[]): void {
  downloadCsv('customers', buildCustomersCsv(rows));
}
