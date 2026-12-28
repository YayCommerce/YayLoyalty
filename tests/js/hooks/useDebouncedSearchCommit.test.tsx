// @vitest-environment jsdom
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/access', () => ({ can: () => true, CAP: {} }));

import { useDebouncedSearchCommit } from '@/hooks/useDebouncedSearchCommit';
import { useDrawerTabQueryState } from '@/pages/customers/drawer/customer-drawer.tab-query-state';

describe('a search typed just before a filter change @P-56', () => {
  let root: Root;

  function render<T>(useHook: () => T): { current: T } {
    const hook = {} as { current: T };
    const Screen = () => {
      hook.current = useHook();
      return null;
    };
    act(() => root.render(<Screen />));
    return hook;
  }

  beforeEach(() => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    vi.useFakeTimers();
    root = createRoot(document.createElement('div'));
  });

  afterEach(() => {
    act(() => root.unmount());
    vi.useRealTimers();
  });

  it('is sent with the filter, once', () => {
    const onCommit = vi.fn();
    const search = render(() => useDebouncedSearchCommit(onCommit));

    act(() => search.current.commit(' zz '));
    expect(onCommit).not.toHaveBeenCalled();

    act(() => search.current.flush());
    act(() => void vi.advanceTimersByTime(2000));
    act(() => search.current.flush());
    expect(onCommit.mock.calls).toEqual([['zz']]);
  });

  it('waits for the last letter without a filter change, and an emptied box goes out at once', () => {
    const onCommit = vi.fn();
    const search = render(() => useDebouncedSearchCommit(onCommit));

    act(() => search.current.commit('a'));
    act(() => search.current.commit('ab'));
    act(() => void vi.advanceTimersByTime(2000));
    expect(onCommit.mock.calls).toEqual([['ab']]);

    act(() => search.current.commit('abc'));
    act(() => search.current.commit(''));
    act(() => void vi.advanceTimersByTime(2000));
    expect(onCommit.mock.calls).toEqual([['ab'], ['']]);
  });

  it("reaches a drawer tab's request with the new filter", () => {
    const tab = render(() => useDrawerTabQueryState<'all' | 'earn'>('all'));

    act(() => tab.current.setSearch('refund'));
    act(() => tab.current.setFilter('earn'));
    expect(tab.current.filter).toBe('earn');
    expect(tab.current.pageParams.search).toBe('refund');
  });
});
