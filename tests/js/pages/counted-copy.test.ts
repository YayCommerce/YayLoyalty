import { beforeAll, describe, expect, it, vi } from 'vitest';

import {
  acknowledgeLiability,
  bulkHeaderTitle,
  bulkSubmitLabel,
  pointsTotalBadge,
} from '@/pages/customers/components/customers-adjust-points.bulk.copy';
import { singleCustomerHeader, submitLabel } from '@/pages/customers/components/customers-adjust-points.copy';
import {
  expiringBannerBody,
  expiringBannerTitle,
  expiringInDaysLabel,
} from '@/pages/customers/drawer/customer-drawer.panels.copy';
import { summary } from '@/pages/tools/tools-page.copy';
import { givesLabel } from '@/pro/campaigns/campaign-labels';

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
    [(points: number) => submitLabel('add', points), 'Add 1 point', 'Add 2 points'],
    [(points: number) => pointsTotalBadge(-points), '-1 point total', '-2 points total'],
    [(balance: number) => singleCustomerHeader('Ann', -balance), 'Ann · -1 point', 'Ann · -2 points'],
    [(count: number) => bulkSubmitLabel('remove', 1, count), 'Remove 1 point from 1 customer', 'Remove 1 point from 2 customers'],
    [
      (points: number) => acknowledgeLiability('add', points, 3),
      'I understand this adds 1 point of liability across 3 customers',
      'I understand this adds 2 points of liability across 3 customers',
    ],
    [
      (points: number) => expiringBannerTitle(points, '9,850', '14 August'),
      '1 of 9,850 points expires on 14 August',
      '2 of 9,850 points expire on 14 August',
    ],
    [(points: number) => givesLabel('signup', { points }), '1 point', '2 points'],
  ])('reads right for 1 and 2: %#', (copy, one, two) => {
    expect([copy(1), copy(2)]).toEqual([one, two]);
  });

  it('keeps the plain title while no points are entered, and groups a large figure', () => {
    expect(submitLabel('add', 0)).toBe('Adjust points');
    expect(submitLabel('remove', 9850)).toBe('Remove 9,850 points');
  });
});
