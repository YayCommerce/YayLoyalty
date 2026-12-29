import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { __, _n, sprintf } from '@wordpress/i18n';

import { isAbortError, toastApiError } from '@/lib/api/api';
import { SessionExpiredError } from '@/lib/api/session';
import { announceExpiredSave } from '@/lib/api/session-notice';
import { useBulkAdjustPointsMutation } from '@/lib/queries/customer.queries';
import type { AdjustPointsInput, CustomerListRow } from '@/lib/schema/customer.schema';
import { useCsvExport } from '@/hooks/useCsvExport';
import { bulkKeptEarlierAdjustment, bulkSelectionChanged } from './components/customers-adjust-points.bulk.copy';
import { exportCustomersToCsv, fetchCustomersForExport } from './customers-page.export';
import type { CustomerListFilters } from './customers-page.filters';
import {
  fetchCustomerIdsToAdjust,
  isSelectionFullyLoaded,
  resolveSelectedCustomers,
} from './customers-page.matching-customers';
import { EMPTY_SELECTION, type SelectionState } from './customers-page.selection';
import type { SortDirection, SortKey } from './customers-page.sort';

/** A random id for one bulk run, a whole number JavaScript and PHP both hold exactly. */
function newRunId(): number {
  const [high, low] = crypto.getRandomValues(new Uint32Array(2));
  return (high % 2 ** 21) * 2 ** 32 + low || 1;
}

/** Bulk Export and Adjust points. */
export function useCustomersBulkActions({
  rows,
  queryFilters,
  sort,
  selection,
  setSelection,
}: {
  /** The loaded page: a selection within it needs no fetch. */
  rows: CustomerListRow[];
  queryFilters: CustomerListFilters;
  sort: { by: SortKey; dir: SortDirection };
  selection: SelectionState;
  setSelection: (selection: SelectionState) => void;
}) {
  // Aborts Adjust points' read of the customers if the owner unmounts mid-request; useCsvExport() covers Export.
  const abortRef = useRef<AbortController | null>(null);

  useEffect(() => {
    return () => abortRef.current?.abort();
  }, []);

  const { isExporting, start: handleExport } = useCsvExport({
    fetchRows: (signal) =>
      isSelectionFullyLoaded(rows, selection)
        ? Promise.resolve(resolveSelectedCustomers(rows, selection))
        : fetchCustomersForExport(queryFilters, sort, signal, selection),
    download: exportCustomersToCsv,
    emptyMessage: () => __('No selected customers to export.', 'yayloyalty'),
    errorFallback: () => __('Could not export the selected customers.', 'yayloyalty'),
  });

  const [isAdjustDialogOpen, setIsAdjustDialogOpen] = useState(false);
  // Covers the resolve step too: isPending alone left a window where a second click
  // fired two overlapping, non-idempotent batches.
  const [isAdjustSubmitting, setIsAdjustSubmitting] = useState(false);
  // Bumped to make the dialog clear its liability acknowledgement: a new count needs new consent.
  const [acknowledgementResetKey, setAcknowledgementResetKey] = useState(0);
  // The count a submit resolved when it disagreed with the dialog's. The dialog shows it until closed,
  // so the next submit is checked against a number the admin re-confirmed, not the stale preview.
  const [recountedCount, setRecountedCount] = useState<number | null>(null);
  // The run id each failed customer was sent. An adjustment can be saved although its answer was lost,
  // so a retry repeats the id and the server writes nothing for a customer already adjusted.
  const failedRunIdsRef = useRef(new Map<number, number>());
  const queryClient = useQueryClient();
  const bulkAdjustMutation = useBulkAdjustPointsMutation();

  useEffect(() => {
    if (!isAdjustDialogOpen) setRecountedCount(null);
  }, [isAdjustDialogOpen]);

  /**
   * `expectedCount` is the count the admin acknowledged in the dialog.
   * The ids are read again here anyway, so no second preview call is needed to recheck it.
   */
  async function handleAdjustSubmit(input: AdjustPointsInput, expectedCount?: number) {
    setIsAdjustSubmitting(true);
    try {
      const controller = new AbortController();
      abortRef.current = controller;
      const userIds = await fetchCustomerIdsToAdjust(rows, queryFilters, selection, controller.signal);

      if (userIds.length === 0) {
        toast.error(__('No selected customers to adjust.', 'yayloyalty'));
        return;
      }

      if (selection.mode === 'all' && expectedCount !== undefined && userIds.length !== expectedCount) {
        toast.error(bulkSelectionChanged(userIds.length, expectedCount));
        setRecountedCount(userIds.length);
        // The dialog's Before and After must be the new customers' points too.
        void queryClient.invalidateQueries({ queryKey: ['customer', 'adjust-preview'] });
        setAcknowledgementResetKey((key) => key + 1);
        return;
      }

      const failedRunIds = failedRunIdsRef.current;
      const runId = newRunId();
      const { adjusted, keptEarlier, failedTargets } = await bulkAdjustMutation.mutateAsync({
        targets: userIds.map((userId) => ({ userId, runId: failedRunIds.get(userId) ?? runId })),
        input,
      });

      userIds.forEach((userId) => failedRunIds.delete(userId));
      failedTargets.forEach((target) => failedRunIds.set(target.userId, target.runId));

      if (keptEarlier > 0) toast.warning(bulkKeptEarlierAdjustment(keptEarlier));

      if (failedTargets.length === 0) {
        if (adjusted > 0) {
          toast.success(
            sprintf(
              /* translators: %d: number of customers whose points were adjusted. */
              _n('Adjusted points for %d customer.', 'Adjusted points for %d customers.', adjusted, 'yayloyalty'),
              adjusted,
            ),
          );
        }
        setIsAdjustDialogOpen(false);
        setSelection(EMPTY_SELECTION);
      } else {
        // Keep the dialog open on the failed customers only: a retry must never reach the ones that succeeded.
        setSelection({ mode: 'partial', ids: new Set(failedTargets.map((target) => target.userId)) });
        setRecountedCount(null);
        setAcknowledgementResetKey((key) => key + 1);
        toast.error(
          sprintf(
            /* translators: 1: number of customers adjusted; 2: number of customers whose adjustment failed. */
            _n(
              '%1$d succeeded, %2$d failed. Only the failed customer is still selected.',
              '%1$d succeeded, %2$d failed. Only the failed customers are still selected.',
              failedTargets.length,
              'yayloyalty',
            ),
            adjusted,
            failedTargets.length,
          ),
        );
      }
    } catch (error) {
      // An abort can only happen during resolve, so the mutation never fired.
      if (isAbortError(error)) return;
      if (error instanceof SessionExpiredError) {
        announceExpiredSave();
        return;
      }
      await toastApiError(error, __('Could not adjust points for the selected customers.', 'yayloyalty'));
    } finally {
      setIsAdjustSubmitting(false);
    }
  }

  return {
    isExporting,
    handleExport,
    isAdjustDialogOpen,
    setIsAdjustDialogOpen,
    isAdjustSubmitting,
    handleAdjustSubmit,
    acknowledgementResetKey,
    recountedCount,
  };
}
