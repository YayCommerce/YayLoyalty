import { beforeAll, describe, expect, it, vi } from 'vitest';

import { bulkHeaderTitle } from '@/pages/customers/components/customers-adjust-points.bulk.copy';
import { expiringBannerBody, expiringInDaysLabel } from '@/pages/customers/drawer/customer-drawer.panels.copy';
import { summary } from '@/pages/tools/tools-page.copy';

describe('counts in the admin @P-56', () => {
  beforeAll(() => {
    vi.stubGlobal('window', {
      yayLoyaltyMeta: { wcMeta: { currency_data: { thousand_sep: ',', decimal_sep: '.', decimals: 2, code: 'USD' } } },
    });
  });

  it.each([
    [bulkHeaderTitle, 'Adjust points for 1 customer', 'Adjust points for 2 customers'],
    [expiringInDaysLabel, 'Expiring in 1 day', 'Expiring in 2 days'],
    [
      (days: number) => expiringBannerBody(days, '5 points', '10'),
      'In 1 day. That is 5 points about to be lost, and 10% of the balance.',
      'In 2 days. That is 5 points about to be lost, and 10% of the balance.',
    ],
    [
      (count: number) => summary(count, count, count, count, count),
      '1 ready · +1 point   1 error   1 already imported   1 imported from an earlier file',
      '2 ready · +2 points   2 errors   2 already imported   2 imported from an earlier file',
    ],
  ])('reads right for 1 and 2: %#', (copy, one, two) => {
    expect([copy(1), copy(2)]).toEqual([one, two]);
  });
});
