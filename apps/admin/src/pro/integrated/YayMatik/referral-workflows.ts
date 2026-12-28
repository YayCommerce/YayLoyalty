import type { ReferralWorkflows } from '@/types/localize.type';
import { toHandoverStatus } from '@/components/integrated/YayMatik/handover-status';
import { toTriggerLine, WorkflowLine } from '@/components/integrated/YayMatik/workflow-line';

/**
 * The Referral reward line: who sends the payout email once a workflow holds it, else as the Friend joined line.
 * The Friend joined line: whether a workflow uses the trigger, else its template.
 */
export function toReferralWorkflowLines(data: ReferralWorkflows): { reward: WorkflowLine; friendJoined: WorkflowLine } {
  const reward: WorkflowLine =
    data.reward.workflows.length > 0
      ? {
          kind: 'status',
          status: toHandoverStatus(data.reward, data.reward_email_enabled),
          triggerActive: data.reward.trigger_active,
          workflowsUrl: data.workflows_url,
        }
      : toTriggerLine(data.reward.trigger_active, data.workflows_url, data.reward_template_url);

  return {
    reward,
    friendJoined: toTriggerLine(data.friend_joined_active, data.workflows_url, data.friend_joined_template_url),
  };
}
