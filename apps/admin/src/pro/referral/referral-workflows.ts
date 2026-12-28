import type { ReferralWorkflows } from '@/types/localize.type';
import { HandoverStatus, toHandoverStatus } from '@/components/integrated/YayMatik/handover-status';

/** What the dialog shows for one workflow: a status with a link, or a template to start from. */
export type ReferralWorkflowLine =
  { kind: 'status'; status: HandoverStatus } | { kind: 'active'; url: string } | { kind: 'template'; url: string };

/**
 * The Referral reward line: who sends the payout email once a workflow holds it, else its template.
 * The Friend joined line: whether a workflow uses the trigger, else its template.
 */
export function toReferralWorkflowLines(data: ReferralWorkflows): {
  reward: ReferralWorkflowLine;
  friendJoined: ReferralWorkflowLine;
} {
  const reward: ReferralWorkflowLine =
    data.reward.workflows.length > 0
      ? { kind: 'status', status: toHandoverStatus(data.reward, data.reward_email_enabled) }
      : { kind: 'template', url: data.reward_template_url };

  const friendJoined: ReferralWorkflowLine = data.friend_joined_active
    ? { kind: 'active', url: data.workflows_url }
    : { kind: 'template', url: data.friend_joined_template_url };

  return { reward, friendJoined };
}
