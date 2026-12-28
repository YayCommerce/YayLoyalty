import { describe, expect, it } from 'vitest';

import { initialAdjustFormState, submitBlockers } from '@/pages/customers/components/customers-adjust-points.form-state';

const DIRECTIONS = ['add', 'remove'] as const;

describe('the most points one adjustment moves @P-46', () => {
  it.each(DIRECTIONS)('%s: ten digits block the submit, nine do not', (direction) => {
    const state = { ...initialAdjustFormState('Correction'), direction };

    expect(submitBlockers({ ...state, amount: 1_000_000_000 }, {})).toEqual(['amount_limit']);
    expect(submitBlockers({ ...state, amount: 999_999_999 }, {})).toEqual([]);
  });
});
