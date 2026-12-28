// @vitest-environment jsdom
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import BuiltInRewardEditor from '@/pages/rewards/BuiltInRewardEditor';

const { mutateAsync, reward } = vi.hoisted(() => ({
  mutateAsync: vi.fn(),
  reward: {
    id: 1,
    name: 'Points discount',
    status: 'active',
    config: {},
    coupon_code: 'points',
    is_builtin: true,
  },
}));

vi.mock('@/lib/queries/reward.queries', () => ({
  useRewardsQuery: () => ({ data: { data: [reward] } }),
  useUpdateRewardMutation: () => ({ mutateAsync, isPending: false }),
}));
vi.mock('@/lib/api/api', () => ({ toastApiError: vi.fn() }));
vi.mock('@/lib/helpers/reward.helper', () => ({
  flexibleDiscountSubtitle: () => '',
}));
vi.mock('@/pages/rewards/FlexibleDiscountFields', () => ({
  FlexibleDiscountFields: () => null,
}));
vi.mock('@/components/pro/UpgradeToPro', () => ({
  UpgradeToProBanner: () => null,
}));

const LIMIT = 'Use 191 characters or fewer.';

describe('the longest reward name on the Free Rewards screen @P-49', () => {
  let host: HTMLElement;
  let root: Root;

  beforeEach(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal('yayLoyaltyMeta', {
      wcMeta: {
        coupons_enabled: true,
        currency_data: { thousand_sep: ',', decimal_sep: '.' },
      },
    });
    mutateAsync.mockReset().mockImplementation(async (input) => ({ ...reward, ...input }));
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
    act(() => root.render(<BuiltInRewardEditor />));
  });

  afterEach(() => {
    act(() => root.unmount());
    host.remove();
    vi.unstubAllGlobals();
  });

  const type = (name: string) =>
    act(() => {
      const input = host.querySelector<HTMLInputElement>('input[aria-label="Name"]')!;
      Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(input, name);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
  const save = () => [...host.querySelectorAll('button')].find((button) => button.textContent === 'Save changes')!;

  it('192 characters show the limit and turn Save off', () => {
    type('a'.repeat(192));

    expect(host.textContent).toContain(LIMIT);
    expect(save().disabled).toBe(true);
  });

  it('191 emoji save', async () => {
    const name = '😀'.repeat(191);
    type(name);

    expect(host.textContent).not.toContain(LIMIT);
    await act(async () => save().click());
    expect(mutateAsync).toHaveBeenCalledWith(expect.objectContaining({ name }));
  });
});
