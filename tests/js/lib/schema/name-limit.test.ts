import { describe, expect, it, vi } from 'vitest';

import { campaignUpdateInputSchema } from '@/lib/schema/campaign.schema';
import { rewardFieldsSchema } from '@/lib/schema/reward.schema';

vi.stubGlobal('window', {
  yayLoyaltyMeta: {
    wcMeta: { currency_data: { thousand_sep: ',', decimal_sep: '.' } },
  },
});

const FIELDS = {
  status: 'active',
  config: {},
  conditions: [],
  starts_at: null,
  ends_at: null,
};

const errors = {
  campaign: (name: string) =>
    campaignUpdateInputSchema.safeParse({ ...FIELDS, name }).error?.flatten().fieldErrors.name,
  reward: (name: string) =>
    rewardFieldsSchema.safeParse({ ...FIELDS, cost_points: 100, name }).error?.flatten().fieldErrors.name,
};

describe.each(['campaign', 'reward'] as const)('the longest %s name @P-49', (kind) => {
  it.each([
    ['letters', 'a'.repeat(191)],
    ['emoji', '😀'.repeat(191)],
    ['letters with spaces around them', `  ${'a'.repeat(191)}  `],
  ])('takes 191 %s', (_, name) => {
    expect(errors[kind](name)).toBeUndefined();
  });

  it('refuses 192 with the limit, and still asks for a missing name', () => {
    expect(errors[kind]('a'.repeat(192))).toEqual(['Use 191 characters or fewer.']);
    expect(errors[kind]('  ')).toEqual([`A ${kind} needs a name.`]);
  });
});
