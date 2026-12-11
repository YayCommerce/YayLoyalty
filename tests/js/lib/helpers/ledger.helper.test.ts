import { describe, expect, test } from 'vitest';

import { describeLedgerEntry } from '@/lib/helpers/ledger.helper';
import { ledgerEntrySchema } from '@/lib/schema/ledger.schema';

const AUTOMATION_ROW = {
  id: 1,
  user_id: 7,
  points: 50,
  balance_after: 50,
  type: 'earn',
  source: 'automation',
  reference_type: 'automation',
  reference_id: 4503599627370495,
  campaign_id: null,
  redemption_id: null,
  order_id: null,
  note: null,
  customer_note: null,
  actor_id: null,
  created_at: '2026-12-03 00:00:00',
};

describe('ledger.helper @P-13', () => {
  test('a row a workflow awarded parses and reads as one', () => {
    expect(describeLedgerEntry(ledgerEntrySchema.parse(AUTOMATION_ROW))).toBe('Awarded by a workflow');
  });
});
