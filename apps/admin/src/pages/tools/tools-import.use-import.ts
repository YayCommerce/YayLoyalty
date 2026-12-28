import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';

import { getApiErrorMessage, isAbortError } from '@/lib/api/api';
import { SessionExpiredError } from '@/lib/api/session';
import { APPLY_CHUNK, applyImport, ImportRowInput, PREVIEW_CHUNK, previewImport } from '@/lib/api/tools.api';
import type { CsvSeparator } from '@/lib/helpers/csv.helper';
import type { ImportPreviewRow } from '@/lib/schema/tools-import.schema';
import { ImportCsvRow, importIdForRows, parseImportCsv, readCsvFile } from './tools-import.csv';
import { csvError, previewFailed, readFailed } from './tools-page.copy';

/** One file row as the preview table shows it: the CSV's values with the server's verdict. */
export type PreviewRow = ImportRowInput & Omit<ImportPreviewRow, 'row'>;

/** Mirrors the `file_name` arg's maxLength in ToolsImportRouteArgs::apply(), the source of truth. */
const FILE_NAME_MAX_LENGTH = 100;

interface Previewed {
  importId: number;
  fileName: string;
  /** The uploaded file's, which its errors file uses too. */
  separator: CsvSeparator;
  rows: PreviewRow[];
  /** What this file already imported before the session expired: sent again, those rows come back `duplicate`. */
  before?: { imported: number; points: number };
}

export type ImportState =
  | { step: 'idle' }
  | { step: 'previewing'; done: number; total: number }
  | ({ step: 'previewed' } & Previewed)
  | ({ step: 'applying'; done: number; total: number } & Previewed)
  | { step: 'applied'; imported: number; points: number; refused: number; failed: number; unconfirmed: number }
  | { step: 'failed'; message: string };

/** Read → chunked preview → chunked apply, for Tools → Import balances. */
export function useToolsImport() {
  const queryClient = useQueryClient();
  const [state, setState] = useState<ImportState>({ step: 'idle' });
  const abortRef = useRef<AbortController | null>(null);

  useEffect(() => () => abortRef.current?.abort(), []);

  // Leaving mid-apply would stop the chunks; the merchant is asked first.
  useEffect(() => {
    if (state.step !== 'applying') return;

    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', warn);

    return () => window.removeEventListener('beforeunload', warn);
  }, [state.step]);

  async function choose(file: File) {
    abortRef.current?.abort();
    const controller = new AbortController();
    abortRef.current = controller;

    let read: Awaited<ReturnType<typeof readCsvFile>>;
    try {
      read = await readCsvFile(file);
    } catch {
      if (!controller.signal.aborted) setState({ step: 'failed', message: readFailed() });
      return;
    }

    // A file picked since this one started reading owns the state now.
    if (controller.signal.aborted) return;

    const parsed = parseImportCsv(read.text, read.isUtf8);
    if (parsed.error !== null) {
      setState({ step: 'failed', message: csvError(parsed.error) });
      return;
    }

    const importId = importIdForRows(parsed.rows);
    const toCheck = parsed.rows.filter((row) => !row.duplicate);
    const verdicts = new Map<number, ImportPreviewRow>();

    try {
      for (let i = 0; i < toCheck.length; i += PREVIEW_CHUNK) {
        setState({ step: 'previewing', done: i, total: toCheck.length });
        const results = await previewImport(importId, toInput(toCheck.slice(i, i + PREVIEW_CHUNK)), controller.signal);

        results.forEach((result) => verdicts.set(result.row, result));
      }
    } catch (error) {
      if (isAbortError(error)) return;
      setState({ step: 'failed', message: await getApiErrorMessage(error, previewFailed()) });
      return;
    }

    setState({
      step: 'previewed',
      importId,
      fileName: file.name.slice(0, FILE_NAME_MAX_LENGTH),
      separator: parsed.separator,
      rows: parsed.rows.map((row) => merge(row, verdicts)),
    });
  }

  /** Even a partly failed import moved real balances. */
  function refreshBalances() {
    void queryClient.invalidateQueries({ queryKey: ['customer'] });
    void queryClient.invalidateQueries({ queryKey: ['dashboard'] });
  }

  /** `includeEarlier` also imports the customers already imported from another file. */
  async function apply(includeEarlier: boolean) {
    if (state.step !== 'previewed') return;

    const { importId, fileName, separator, rows, before } = state;
    const ready = rows.filter((row) => isToApply(row, includeEarlier));
    let imported = before?.imported ?? 0;
    let points = before?.points ?? 0;
    let refused = 0;
    let failed = 0;
    let unconfirmed = 0;

    for (let i = 0; i < ready.length; i += APPLY_CHUNK) {
      const chunk = ready.slice(i, i + APPLY_CHUNK);
      setState({ step: 'applying', importId, fileName, separator, rows, done: i, total: ready.length });

      try {
        const results = await applyImport(importId, fileName, toInput(chunk));
        const byRow = new Map(chunk.map((row) => [row.row, row]));

        results.forEach((result) => {
          if (result.status === 'imported') {
            imported++;
            points += Number(byRow.get(result.row)?.points ?? 0);
          } else if (result.reason === 'would_go_negative') {
            refused++;
          } else if (result.status !== 'duplicate') {
            failed++;
          }
        });
      } catch (error) {
        if (error instanceof SessionExpiredError) {
          refreshBalances();
          // Refused before anything ran, so the same preview can be imported after logging in.
          setState({ step: 'previewed', importId, fileName, separator, rows, before: { imported, points } });
          return;
        }

        // The server may have written some of this chunk before the reply was lost; re-uploading the same file sorts it out.
        unconfirmed = ready.length - i;
        break;
      }
    }

    refreshBalances();
    setState({ step: 'applied', imported, points, refused, failed, unconfirmed });
  }

  return { state, choose, apply, reset: () => setState({ step: 'idle' }) };
}

/** Whether apply() sends this row: a ready row, or one imported before from another file when the merchant asked. */
export function isToApply(row: PreviewRow, includeEarlier: boolean): boolean {
  return row.status === 'ready' || (includeEarlier && row.status === 'imported_before');
}

function toInput(rows: readonly ImportRowInput[]): ImportRowInput[] {
  return rows.map(({ row, email, points, note }) => ({ row, email, points, note }));
}

function merge(csvRow: ImportCsvRow, verdicts: Map<number, ImportPreviewRow>): PreviewRow {
  const { duplicate, ...base } = csvRow;

  if (duplicate) return { ...base, status: 'error', reason: 'duplicate_email' };

  return { ...base, ...(verdicts.get(base.row) ?? { status: 'error', reason: null }) };
}
