// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import React, { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, it, vi } from 'vitest';

const { applyImport } = vi.hoisted(() => ({ applyImport: vi.fn() }));

vi.mock('@/lib/api/api', () => ({ isAbortError: () => false, getApiErrorMessage: vi.fn() }));
vi.mock('@/lib/api/tools.api', () => ({
  APPLY_CHUNK: 1,
  PREVIEW_CHUNK: 10,
  applyImport,
  previewImport: async (_id: number, rows: { row: number }[]) => rows.map(({ row }) => ({ row, status: 'ready' })),
}));

import { SessionExpiredError } from '@/lib/api/session';
import { useToolsImport } from '@/pages/tools/tools-import.use-import';

it('keeps the preview when the session expires mid-import, and counts each row once @P-41', async () => {
  (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
  let tool!: ReturnType<typeof useToolsImport>;
  const Screen = () => {
    tool = useToolsImport();
    return null;
  };
  const root = createRoot(document.createElement('div'));
  await act(async () =>
    root.render(
      <QueryClientProvider client={new QueryClient()}>
        <Screen />
      </QueryClientProvider>,
    ),
  );

  const text = 'email,points\na@example.com,10\nb@example.com,20\n';
  await act(() => tool.choose({ name: 'points.csv', text: async () => text } as File));

  // The server's memory of this import: a row sent again is a duplicate.
  const written = new Set<number>();
  let loggedIn = true;
  applyImport.mockImplementation(async (_id: number, _file: string, [{ row }]: { row: number }[]) => {
    if (!loggedIn) throw new SessionExpiredError(true);
    const status = written.has(row) ? 'duplicate' : 'imported';
    written.add(row);
    loggedIn = written.size !== 1 || status === 'duplicate';
    return [{ row, status }];
  });

  await act(() => tool.apply(false));
  expect(written.size).toBe(1);
  expect(tool.state).toMatchObject({ step: 'previewed', fileName: 'points.csv' });

  loggedIn = true;
  await act(() => tool.apply(false));
  expect(tool.state).toEqual({ step: 'applied', imported: 2, points: 30, refused: 0, failed: 0, unconfirmed: 0 });
  await act(async () => root.unmount());
});
