import { describe, expect, test } from 'vitest';

import { EmailGroup, EmailHandover } from '@/lib/schema/emails.schema';
import { mayWorkflowEmail, toHandoverStatus } from '@/components/integrated/YayMatik/handover-status';

const workflow = (name: string, active: boolean) => ({ name, url: `https://example.test/wf/${name}`, active });

const handover = (overrides: Partial<EmailHandover>): EmailHandover => ({
  replaced: false,
  trigger_active: false,
  workflows: [],
  upgrade_url: 'https://example.test/upgrade',
  ...overrides,
});

describe('toHandoverStatus @P-14', () => {
  test('names the active workflows that send it', () => {
    expect(
      toHandoverStatus(
        handover({ replaced: true, workflows: [workflow('a', false), workflow('b', true), workflow('c', true)] }),
        true,
      ),
    ).toEqual({ kind: 'sent', names: 'b, c', url: 'https://example.test/wf/b'});
  });

  test('a workflow sends it even with the WooCommerce email switched off', () => {
    expect(toHandoverStatus(handover({ replaced: true, workflows: [workflow('a', true)] }), false).kind).toBe('sent');
  });

  test('offers a workflow while YayLoyalty sends it', () => {
    expect(toHandoverStatus(handover({}), true)).toEqual({ kind: 'own', upgradeUrl: 'https://example.test/upgrade' });
  });

  test('links the handed-over workflow while it is off', () => {
    expect(toHandoverStatus(handover({ workflows: [workflow('a', false)] }), true)).toEqual({
      kind: 'off',
      name: 'a',
      url: 'https://example.test/wf/a',
    });
  });

  test('an active workflow that is not replacing it is stalled, not off', () => {
    expect(toHandoverStatus(handover({ workflows: [workflow('a', false), workflow('b', true)] }), true)).toEqual({
      kind: 'stalled',
      name: 'b',
      url: 'https://example.test/wf/b',
    });
  });

  test('switched off while another active workflow uses the trigger: never "no one sends it"', () => {
    expect(toHandoverStatus(handover({ trigger_active: true }), false)).toEqual({
      kind: 'other_workflow',
      name: '',
      url: '',
    });
    expect(
      toHandoverStatus(handover({ trigger_active: true, workflows: [workflow('a', false), workflow('b', true)] }), false),
    ).toEqual({ kind: 'other_workflow', name: 'b', url: 'https://example.test/wf/b' });
    expect(toHandoverStatus(handover({ trigger_active: true }), true).kind).toBe('own');
  });

  test('switched off with no workflow sending it: nobody sends it', () => {
    expect(toHandoverStatus(handover({}), false)).toEqual({
      kind: 'switched_off',
      name: '',
      url: 'https://example.test/upgrade',
    });
    expect(toHandoverStatus(handover({ workflows: [workflow('a', false)] }), false)).toEqual({
      kind: 'switched_off',
      name: 'a',
      url: 'https://example.test/wf/a',
    });
  });
});

describe('mayWorkflowEmail @P-15', () => {
  const groups = (state?: EmailHandover): EmailGroup[] => [
    {
      group: 'points',
      group_label: 'Points',
      items: [
        {
          id: 'yayloyalty_points_earned',
          title: 'Points earned',
          description: '',
          recipient: 'customer',
          enabled: true,
          manual: false,
          edit_url: '',
          handover: state,
        },
      ],
    },
  ];

  test('no note without YayMatik, or while no workflow is active', () => {
    expect(mayWorkflowEmail(groups())).toBe(false);
    expect(mayWorkflowEmail(groups(handover({ workflows: [workflow('a', false)] })), handover({}))).toBe(false);
  });

  test('a note once a workflow took an email over or runs on its trigger', () => {
    expect(mayWorkflowEmail(groups(handover({ replaced: true })))).toBe(true);
    expect(mayWorkflowEmail(groups(handover({ trigger_active: true })))).toBe(true);
  });

  test('a referral payout workflow counts too', () => {
    expect(mayWorkflowEmail(groups(), handover({ trigger_active: true }))).toBe(true);
  });
});
