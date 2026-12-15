import { __ } from '@wordpress/i18n';

import { Can, CAP } from '@/lib/access';
import { useCsvExport } from '@/hooks/useCsvExport';
import { Button, type ButtonProps } from '@/components/ui/button';
import { exportCustomersToCsv, fetchCustomersForExport } from '../customers-page.export';
import { EXPORTING_LABEL } from '../customers-page.export.copy';
import type { CustomerListFilters } from '../customers-page.filters';
import type { SortDirection, SortKey } from '../customers-page.sort';

/** Exports every row matching the current filters; the CSV is built in the browser. */
export function CustomersExportButton({
  disabled,
  queryFilters,
  sort,
  variant = 'outline',
  className,
}: {
  disabled: boolean;
  queryFilters: CustomerListFilters;
  sort: { by: SortKey; dir: SortDirection };
  variant?: ButtonProps['variant'];
  className?: string;
}) {
  const { isExporting, start } = useCsvExport({
    fetchRows: (signal) => fetchCustomersForExport(queryFilters, sort, signal),
    download: exportCustomersToCsv,
    errorFallback: () => __('Could not export customers.', 'yayloyalty'),
  });

  return (
    <Can cap={CAP.VIEW} disable>
      <Button variant={variant} size="sm" className={className} disabled={disabled || isExporting} onClick={start}>
        {isExporting ? EXPORTING_LABEL() : __('Export CSV', 'yayloyalty')}
      </Button>
    </Can>
  );
}
