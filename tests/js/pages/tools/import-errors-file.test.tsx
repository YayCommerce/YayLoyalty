// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { setLocaleData } from '@wordpress/i18n';
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';

const { applyImport, downloadCsv } = vi.hoisted(() => ({
  applyImport: vi.fn(),
  downloadCsv: vi.fn(),
}));

vi.mock('@/lib/api/api', () => ({
  isAbortError: () => false,
  getApiErrorMessage: vi.fn(),
}));
vi.mock('@/lib/helpers/csv.helper', async (original) => ({
  ...(await original<object>()),
  downloadCsv,
}));
vi.mock('@/lib/api/tools.api', () => ({
  APPLY_CHUNK: 1,
  PREVIEW_CHUNK: 10,
  applyImport,
  previewImport: async (_id: number, rows: { row: number; points: string }[]) =>
    rows.map(({ row, points }) =>
      points === '1.000' ? { row, status: 'error', reason: 'invalid_points' } : { row, status: 'ready' },
    ),
}));

import { SessionExpiredError } from '@/lib/api/session';
import { parseImportCsv } from '@/pages/tools/tools-import.csv';
import { ToolsImportCard } from '@/pages/tools/ToolsImportCard';

let root: Root;

beforeEach(async () => {
  (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
  (window as unknown as Record<string, unknown>).yayLoyaltyMeta = {
    wcMeta: { currency_data: { thousand_sep: '.', decimal_sep: ',' } },
  };
  setLocaleData(
    {
      Row: ['Dòng'],
      Email: ['Thư'],
      Points: ['Điểm'],
      Reason: ['Lý do'],
      'Download errors CSV': ['Tải tệp lỗi'],
    },
    'yayloyalty',
  );
  const container = document.body.appendChild(document.createElement('div'));
  root = createRoot(container);
  await act(async () =>
    root.render(
      <QueryClientProvider client={new QueryClient()}>
        <ToolsImportCard />
      </QueryClientProvider>,
    ),
  );
});

afterEach(async () => {
  await act(async () => root.unmount());
  document.body.innerHTML = '';
  vi.clearAllMocks();
});

async function choose(text: string) {
  const input = document.querySelector<HTMLInputElement>('input[type=file]')!;
  Object.defineProperty(input, 'files', {
    value: [{ name: 'points.csv', text: async () => text }],
    configurable: true,
  });
  await act(async () => void input.dispatchEvent(new Event('change', { bubbles: true })));
}

async function click(label: string, last = false) {
  const found = [...document.querySelectorAll('button')].filter((button) => button.textContent?.includes(label));
  await act(async () => (last ? found[found.length - 1] : found[0]).click());
}

it.each([',', ';'])('writes an errors file split on %s that imports again in any language @P-51', async (separator) => {
  const line = (...fields: string[]) => fields.join(separator);
  await choose([line('email', 'points', 'note'), line('a@example.com', '1.000', '"Tết; tặng, thêm"')].join('\r\n'));
  await click('Tải tệp lỗi');

  const written: string = downloadCsv.mock.calls[0][1];
  expect(written.split('\r\n')[0]).toBe(line('row', 'email', 'points', 'note', 'reason'));

  expect(parseImportCsv(written.replace('1.000', '1000')).rows).toMatchObject([
    { email: 'a@example.com', points: '1000', note: 'Tết; tặng, thêm' },
  ]);
});

it('keeps the separator when the session expires mid-import @P-51', async () => {
  applyImport.mockRejectedValue(new SessionExpiredError(true));
  await choose('email;points\r\na@example.com;1.000\r\nb@example.com;5');
  await click('Import 1 row');
  await click('Import 1 row', true);
  expect(applyImport).toHaveBeenCalledTimes(1);

  await click('Tải tệp lỗi');
  expect(downloadCsv.mock.calls[0][1]).toContain('row;email;points;note;reason');
});
