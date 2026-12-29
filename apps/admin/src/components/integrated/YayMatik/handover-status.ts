import { EmailGroup, EmailHandover } from '@/lib/schema/emails.schema';

/**
 * Who sends one email:
 * - `sent`: the active workflows that send it in YayLoyalty's place.
 * - `stalled`: a handed-over workflow is active but YayMatik can't let it send now, so YayLoyalty does.
 * - `off`: the handed-over workflows are all off, so YayLoyalty sends again.
 * - `own`: YayLoyalty sends it; `upgradeUrl` makes a workflow.
 * - `other_workflow`: the merchant switched the email off, but an active workflow uses its trigger and may email customers;
 *   `name` and `url` are '' unless it was handed over.
 * - `switched_off`: no workflow sends it and the merchant switched the email off; `name` is '' when the link makes a workflow.
 */
export type HandoverStatus =
  | { kind: 'sent'; names: string; url: string }
  | { kind: 'stalled' | 'off' | 'other_workflow'; name: string; url: string }
  | { kind: 'own'; upgradeUrl: string }
  | { kind: 'switched_off'; name: string; url: string };

export function toHandoverStatus(handover: EmailHandover, enabled: boolean): HandoverStatus {
  const active = handover.workflows.filter((workflow) => workflow.active);

  if (handover.replaced && active.length > 0) {
    return {
      kind: 'sent',
      names: active.map((workflow) => workflow.name).join(', '),
      url: active[0].url,
    };
  }

  const workflow = active[0] ?? handover.workflows[0];

  if (!enabled && handover.trigger_active) {
    return { kind: 'other_workflow', name: active[0]?.name ?? '', url: active[0]?.url ?? '' };
  }

  if (!enabled) {
    return workflow
      ? { kind: 'switched_off', name: workflow.name, url: workflow.url }
      : { kind: 'switched_off', name: '', url: handover.upgrade_url };
  }

  if (workflow) {
    return {
      kind: active.length > 0 ? 'stalled' : 'off',
      name: workflow.name,
      url: workflow.url,
    };
  }

  return { kind: 'own', upgradeUrl: handover.upgrade_url };
}

/** Whether an active workflow may email customers for one of these emails, or for a referral payout, whose hand-over isn't on the Emails page. */
export function mayWorkflowEmail(groups: EmailGroup[], referralReward?: EmailHandover): boolean {
  const handovers = [...groups.flatMap((group) => group.items.map((item) => item.handover)), referralReward];

  return handovers.some((handover) => !!handover && (handover.replaced || handover.trigger_active));
}
