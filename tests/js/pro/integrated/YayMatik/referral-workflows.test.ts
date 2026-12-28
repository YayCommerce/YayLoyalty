import { describe, expect, test } from 'vitest';

import type { ReferralWorkflows } from '@/types/localize.type';
import { toTriggerLine } from '@/components/integrated/YayMatik/workflow-line';
import { toReferralWorkflowLines } from '@/pro/integrated/YayMatik/referral-workflows';

const data = (overrides: Partial<ReferralWorkflows>): ReferralWorkflows => ({
  reward: {
    replaced: false,
    trigger_active: false,
    workflows: [],
    upgrade_url: '',
  },
  reward_email_enabled: true,
  reward_template_url: 'https://example.test/tpl/reward',
  friend_joined_active: false,
  friend_joined_template_url: 'https://example.test/tpl/friend',
  workflows_url: 'https://example.test/workflows',
  ...overrides,
});

describe('toReferralWorkflowLines @P-15', () => {
  test('offers both templates while no workflow is set up', () => {
    expect(toReferralWorkflowLines(data({}))).toEqual({
      reward: { kind: 'template', url: 'https://example.test/tpl/reward' },
      friendJoined: {
        kind: 'template',
        url: 'https://example.test/tpl/friend',
      },
    });
  });

  test('names the workflow that sends the payout email, and says one uses the sign-up trigger', () => {
    const lines = toReferralWorkflowLines(
      data({
        reward: {
          replaced: true,
          trigger_active: true,
          workflows: [
            {
              name: 'Referral reward',
              url: 'https://example.test/wf/9',
              active: true,
            },
          ],
          upgrade_url: '',
        },
        friend_joined_active: true,
      }),
    );

    expect(lines.reward).toEqual({
      kind: 'status',
      status: {
        kind: 'sent',
        names: 'Referral reward',
        url: 'https://example.test/wf/9',
      },
    });
    expect(lines.friendJoined).toEqual({
      kind: 'active',
      url: 'https://example.test/workflows',
    });
  });

  test('an active workflow that was not handed the payout email is not offered the template again', () => {
    const lines = toReferralWorkflowLines(
      data({ reward: { replaced: false, trigger_active: true, workflows: [], upgrade_url: '' } }),
    );

    expect(lines.reward).toEqual({ kind: 'active', url: 'https://example.test/workflows' });
  });

  test('a handed-over workflow that is off lets YayLoyalty send again', () => {
    const lines = toReferralWorkflowLines(
      data({
        reward: {
          replaced: false,
          trigger_active: false,
          workflows: [{ name: 'R', url: 'u', active: false }],
          upgrade_url: '',
        },
      }),
    );

    expect(lines.reward).toMatchObject({
      kind: 'status',
      status: { kind: 'off', name: 'R' },
    });
  });
});

describe('toTriggerLine @P-15', () => {
  test('an active workflow opens YayMatik, none offers the template', () => {
    expect(toTriggerLine(true, 'w', 't')).toEqual({ kind: 'active', url: 'w' });
    expect(toTriggerLine(false, 'w', 't')).toEqual({ kind: 'template', url: 't' });
  });
});
