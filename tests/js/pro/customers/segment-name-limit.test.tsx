// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@/lib/api/api', () => ({ api: { post }, toastApiError: vi.fn() }));

import { CustomersSaveSegmentDialog } from '@/pro/customers/CustomersSaveSegmentDialog';

const LONG = 'Khách hàng thân thiết ở Đà Nẵng có hơn năm trăm điểm thưởng_còn hiệu lực';
const FIRST_60 = 'Khách hàng thân thiết ở Đà Nẵng có hơn năm trăm điểm thưởng_';

describe('segment name limit @P-50', () => {
  let root: Root;

  const field = () => document.querySelector('#save-segment-name') as HTMLInputElement;

  function input(value: string, isComposing = false) {
    act(() => {
      Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(field(), value);
      field().dispatchEvent(new InputEvent('input', { bubbles: true, isComposing }));
    });
  }

  beforeEach(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    post.mockReset().mockReturnValue({ json: () => Promise.resolve([]) });
    root = createRoot(document.body.appendChild(document.createElement('div')));
    act(() =>
      root.render(
        <QueryClientProvider client={new QueryClient()}>
          <CustomersSaveSegmentDialog
            open
            onOpenChange={() => {}}
            filters={{ balanceRange: 'any', expiringSoon: 'off', tier: '' }}
            onSaved={() => {}}
          />
        </QueryClientProvider>,
      ),
    );
  });

  afterEach(() => {
    act(() => root.unmount());
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
  });

  it('keeps the first 60 letters of a pasted name and saves exactly those', async () => {
    input(LONG);
    expect(field().value).toBe(FIRST_60);

    const save = [...document.querySelectorAll('button')].find((button) => button.textContent === 'Save')!;
    await act(async () => save.click());
    expect(post.mock.calls[0][1].json.name).toBe(FIRST_60);
  });

  it('counts a letter and its separate accents as one', () => {
    const letter = 'e\u0302\u0301';

    input(letter.repeat(72));
    expect(field().value).toBe(letter.repeat(60));
  });

  it('counts a Hindi name as the server does', () => {
    input('क्षि'.repeat(40));
    expect(field().value).toBe('क्षि'.repeat(30));
  });

  it('leaves the caret after a letter typed in the middle of a full name', () => {
    input('a'.repeat(60));
    act(() => {
      Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(field(), `aV${'a'.repeat(59)}`);
      field().setSelectionRange(2, 2);
      field().dispatchEvent(new InputEvent('input', { bubbles: true }));
    });

    expect(field().value).toBe(`aV${'a'.repeat(58)}`);
    expect(field().selectionStart).toBe(2);
  });

  it('waits for the input method to finish a letter before cutting', () => {
    input(LONG, true);
    expect(field().value).toBe(LONG);

    act(() => void field().dispatchEvent(new CompositionEvent('compositionend', { bubbles: true })));
    expect(field().value).toBe(FIRST_60);
  });
});
