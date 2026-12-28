import { describe, expect, it } from 'vitest';

import { campaignFormResolver, type CampaignFormValues } from '@/pro/campaigns/editor/campaign-editor.form';

const resolve = (config: Record<string, unknown>) =>
  campaignFormResolver(
    { name: 'Big spender', status: 'draft', config, conditions: { match: 'all', conditions: [] }, starts_at: null, ends_at: null } as CampaignFormValues,
    undefined,
    { fields: {}, shouldUseNativeValidation: false },
  );

describe('campaign config errors @P-56', () => {
  it('refuses a spend milestone of 0', async () => {
    const { errors } = await resolve({ points: 100, spend_amount: 0, repeat: false });

    expect(errors.config?.spend_amount?.message).toBe('Enter an amount above 0.');
  });

  it('accepts an amount above 0 and a campaign without one', async () => {
    expect((await resolve({ points: 100, spend_amount: 0.01, repeat: false })).errors).toEqual({});
    expect((await resolve({ points: 100 })).errors).toEqual({});
  });

  it("keeps a social campaign's link error", async () => {
    expect((await resolve({ points: 5, url: 'nope' })).errors.config?.message).toBe(
      'Enter a full link that starts with https://',
    );
  });
});
