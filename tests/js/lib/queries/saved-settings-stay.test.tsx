// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import React, { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

const server = vi.hoisted(() => ({ settings: '', design: '', gets: 0 }));

vi.mock('@/lib/api/settings.api', () => ({
  getSettings: async () => {
    server.gets++;
    return { value: server.settings };
  },
  postSettings: async (data: { value: string }) => {
    server.settings = data.value;
    return data;
  },
}));
vi.mock('@/lib/api/design.api', () => ({
  getDesign: async () => {
    server.gets++;
    return { value: server.design };
  },
  postDesign: async (data: { value: string }) => {
    server.design = data.value;
    return data;
  },
  resetDesign: async () => {
    server.design = 'defaults';
    return { value: 'defaults' };
  },
}));

import { useDesignQuery, useResetDesignMutation, useSaveDesignMutation } from '@/lib/queries/design.queries';
import { SETTINGS_QUERIES, useSaveSettingsMutation, useSettingsQuery } from '@/lib/queries/settings.queries';

const MINUTE = 60_000;

let client: QueryClient;

/** Opens a page that reads `useData`; `shown` lists each value it rendered, `submit` runs `useAction`. */
async function openPage(useData: () => { data: unknown }, useAction?: () => { mutateAsync: (data: never) => Promise<unknown> }) {
  const shown: string[] = [];
  let run: (data: never) => Promise<unknown> = async () => undefined;

  function Page() {
    shown.push((useData().data as { value: string }).value);
    run = useAction?.().mutateAsync ?? run;
    return null;
  }

  const root = createRoot(document.createElement('div'));
  act(() =>
    root.render(
      <QueryClientProvider client={client}>
        <Page />
      </QueryClientProvider>,
    ),
  );
  await act(() => vi.advanceTimersByTimeAsync(10));

  return {
    shown,
    submit: (value?: string) =>
      act(async () => {
        await run({ value } as never);
        await vi.advanceTimersByTimeAsync(10);
      }),
    leave: () => act(async () => root.unmount()),
  };
}

describe('Saved settings and design stay for the whole visit @P-32', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal('yayLoyaltyAdmin', { settings: { value: 'page load' }, design: { value: 'page load' } });
    Object.assign(server, { settings: 'page load', design: 'page load', gets: 0 });
    client = new QueryClient();
  });

  afterEach(() => {
    client.clear();
    vi.unstubAllGlobals();
    vi.useRealTimers();
  });

  test.each([
    ['settings saved', useSettingsQuery, useSaveSettingsMutation, 'saved'],
    ['design saved', useDesignQuery, useSaveDesignMutation, 'saved'],
    ['design reset', useDesignQuery, useResetDesignMutation, 'defaults'],
  ])('%s: a visit 10 and 60 minutes later shows it at once, without a request', async (_, useData, useAction, expected) => {
    const page = await openPage(useData, useAction as never);
    expect(page.shown).toEqual(['page load']);
    await page.submit('saved');
    await page.leave();

    for (const minutes of [10, 60]) {
      await vi.advanceTimersByTimeAsync(minutes * MINUTE);
      const visit = await openPage(useData);
      expect(new Set(visit.shown)).toEqual(new Set([expected]));
      await visit.leave();
    }

    expect(server.gets).toBe(0);
  });

  test('settings changed by another screen are fetched on a visit 10 minutes later', async () => {
    await (await openPage(useSettingsQuery)).leave();
    server.settings = 'changed elsewhere';
    // What saving Emails or the tier settings does.
    await client.invalidateQueries({ queryKey: SETTINGS_QUERIES.main.queryKey });
    await vi.advanceTimersByTimeAsync(10 * MINUTE);

    const visit = await openPage(useSettingsQuery);

    expect(visit.shown.at(-1)).toBe('changed elsewhere');
    expect(server.gets).toBe(1);
  });
});
