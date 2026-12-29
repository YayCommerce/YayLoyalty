import { describe, expect, test } from 'vitest';

import type { ReferralWorkflows } from '@/types/localize.type';
import { toLineState, toTriggerLine } from '@/components/integrated/YayMatik/workflow-line';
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

describe('toReferralWorkflowLines @P-57', () => {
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
      triggerActive: true,
      workflowsUrl: 'https://example.test/workflows',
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

describe('toTriggerLine @P-57', () => {
  test('an active workflow opens YayMatik, none offers the template', () => {
    expect(toTriggerLine(true, 'w', 't')).toEqual({ kind: 'active', url: 'w' });
    expect(toTriggerLine(false, 'w', 't')).toEqual({ kind: 'template', url: 't' });
  });
});

describe('toLineState @P-57', () => {
  const state = (active: boolean, triggerActive: boolean, enabled = true) =>
    toLineState(
      toReferralWorkflowLines(
        data({
          reward: {
            replaced: false,
            trigger_active: triggerActive,
            workflows: [{ name: 'R', url: 'u', active }],
            upgrade_url: '',
          },
          reward_email_enabled: enabled,
        }),
      ).reward,
    );

  test('is active while another workflow uses the trigger, whether the email is on or off', () => {
    expect(state(false, true)).toBe('active');
    expect(state(false, true, false)).toBe('active');
  });

  test('needs attention when the handed-over workflow is active but cannot send', () => {
    expect(state(true, true)).toBe('attention');
  });

  test('is inactive when no workflow runs', () => {
    expect(state(false, false)).toBe('inactive');
    expect(state(false, false, false)).toBe('inactive');
  });
});
