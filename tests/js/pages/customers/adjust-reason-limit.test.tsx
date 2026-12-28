// @vitest-environment jsdom
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { AdjustPointsReasonField } from '@/pages/customers/components/adjust-points/AdjustPointsReasonField';
import {
  initialAdjustFormState,
  submitBlockers,
} from '@/pages/customers/components/customers-adjust-points.form-state';

const LIMIT = 'Use 500 characters or fewer.';

describe('the longest reason for an adjustment @P-49', () => {
  let host: HTMLElement;
  let root: Root;

  beforeEach(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal('yayLoyaltyMeta', {
      wcMeta: { currency_data: { thousand_sep: ',', decimal_sep: '.' } },
    });
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
  });

  afterEach(() => {
    act(() => root.unmount());
    host.remove();
    vi.unstubAllGlobals();
  });

  const show = (reason: string) =>
    act(() => root.render(<AdjustPointsReasonField reason={reason} onChange={vi.fn()} />));

  it.each([
    ['501 letters', 'a'.repeat(501), ['reason_limit']],
    ['500 letters', 'a'.repeat(500), []],
    ['500 emoji', '😀'.repeat(500), []],
    ['500 letters with spaces around them', `  ${'a'.repeat(500)}  `, []],
    ['blank lines stored as one space', `${'a'.repeat(240)}\n\n\n\n${'a'.repeat(259)}`, []],
    ['one over, blank lines counted once', `${'a'.repeat(240)}\n\n\n\n${'a'.repeat(260)}`, ['reason_limit']],
  ])('%s', (_, reason, blockers) => {
    expect(submitBlockers({ ...initialAdjustFormState(reason), amount: 25 }, {})).toEqual(blockers);
  });

  it('shows the limit under the field only while the reason is over it', () => {
    show('a'.repeat(501));
    const field = host.querySelector('textarea')!;
    expect(document.getElementById(field.getAttribute('aria-describedby')!)?.textContent).toBe(LIMIT);
    expect(field.getAttribute('aria-invalid')).toBe('true');

    show('a'.repeat(500));
    expect(host.textContent).not.toContain(LIMIT);
    expect(field.getAttribute('aria-invalid')).toBe('false');
  });
});
