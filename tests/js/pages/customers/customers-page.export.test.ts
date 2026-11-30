import { getSettings, setSettings } from '@wordpress/date';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

import type { CustomerListRow } from '@/lib/schema/customer.schema';
import { buildCustomersCsv } from '@/pages/customers/customers-page.export';

describe('buildCustomersCsv', () => {
  const original = getSettings();

  beforeEach(() => {
    setSettings({ ...original, timezone: { ...original.timezone, offset: 7, string: 'Asia/Ho_Chi_Minh' } });
  });

  afterEach(() => setSettings(original));

  it('writes last activity and expiry in the site time zone', () => {
    const row = {
      user_id: 1,
      name: 'A',
      email: 'a@example.com',
      balance: 10,
      pending_points: 0,
      lifetime_earned: 10,
      last_activity_at: '2026-11-30 20:00:00',
      expires_at: null,
    } as unknown as CustomerListRow;

    const [, line] = buildCustomersCsv([row]).split('\r\n');

    expect(line).toBe('1,A,a@example.com,10,0,10,2026-12-01 03:00:00,');
  });
});
