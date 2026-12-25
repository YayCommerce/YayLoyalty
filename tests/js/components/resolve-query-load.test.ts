import type { ReactElement } from 'react';
import { QueryClient, QueryObserver, type UseQueryResult } from '@tanstack/react-query';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/api', () => ({
  isNotFoundError: (error: unknown) => error instanceof Error && error.message === '404',
}));
vi.mock('@/components/ui/custom/error-state', () => ({ ErrorState: () => null }));
vi.mock('@/components/layout/PageLayout', () => ({ default: () => null }));
vi.mock('@/pages/404', () => ({ default: () => null }));

const { resolveQueryLoad } = await import('@/components/layout/resolve-query-load');

const screens = { skeleton: {} as ReactElement, title: 'Campaign', errorMessage: 'Could not load this campaign.' };

/** A real observer result: the first fetch runs `first`, then an optional refetch runs `second`. */
async function resultAfter(first: () => Promise<string>, second?: () => Promise<string>) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  let fn = first;
  const observer = new QueryObserver<string>(client, { queryKey: ['b-7'], queryFn: () => fn() });
  const unsubscribe = observer.subscribe(() => {});
  await observer.refetch();
  if (second) {
    fn = second;
    await observer.refetch();
  }
  const result = observer.getCurrentResult() as UseQueryResult<string>;
  unsubscribe();
  client.clear();
  return result;
}

const loaded = () => Promise.resolve('saved campaign');
const timeout = () => Promise.reject(new Error('504'));
const notFound = () => Promise.reject(new Error('404'));

describe('resolveQueryLoad (B-7)', () => {
  it('keeps the loaded data when a background refetch fails', async () => {
    const result = await resultAfter(loaded, timeout);

    expect(result.isError).toBe(true);
    expect(resolveQueryLoad(result, screens)).toEqual({ data: 'saved campaign' });
  });

  it('shows the error screen when the first load fails', async () => {
    expect(resolveQueryLoad(await resultAfter(timeout), screens)).toHaveProperty('screen');
  });

  it('hands the error to the error screen, which says when the session expired @P-41', async () => {
    const { screen } = resolveQueryLoad(await resultAfter(timeout), screens) as {
      screen: ReactElement<{ children: ReactElement }>;
    };

    expect(screen.props.children.props).toMatchObject({ error: new Error('504') });
  });

  it('shows Not found when a refetch finds the record deleted', async () => {
    expect(resolveQueryLoad(await resultAfter(loaded, notFound), screens)).toHaveProperty('screen');
  });

  it('returns the data after a successful load', async () => {
    expect(resolveQueryLoad(await resultAfter(loaded), screens)).toEqual({ data: 'saved campaign' });
  });
});
