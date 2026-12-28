import { afterEach, expect, test, vi } from 'vitest';

import { roleOptions } from '@/lib/helpers/meta-options.helper';

afterEach(() => vi.unstubAllGlobals());

test('a role with capitals is offered in its stored form, with its name @P-56', () => {
  vi.stubGlobal('window', {
    yayLoyaltyMeta: { wpMeta: { roles: { customer: 'Customer', Wholesale_VIP: 'Wholesale VIP', 'VIP.gold': 'Gold' } } },
  });

  expect(roleOptions()).toEqual([
    { value: 'customer', label: 'Customer' },
    { value: 'wholesale_vip', label: 'Wholesale VIP' },
    { value: 'vip.gold', label: 'Gold' },
  ]);
});
