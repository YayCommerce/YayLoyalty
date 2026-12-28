import { __, sprintf } from '@wordpress/i18n';

import { EmailHandover, EmailItem } from '@/lib/schema/emails.schema';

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

export type HandoverRow = { key: string; title: string; handover: EmailHandover; enabled: boolean };

/** One line per email a workflow can take over, and one more for Points earned's referral payouts once a workflow holds them. */
export function toHandoverRows(items: (EmailItem & { handover: EmailHandover })[]): HandoverRow[] {
  return items.flatMap((email) => {
    const row = { key: email.id, title: email.title, handover: email.handover, enabled: email.enabled };
    const referral = email.handover.referral;

    return referral
      ? [
          row,
          {
            key: `${email.id}-referral`,
            /* translators: %s: the email's title, e.g. "Points earned". */
            title: sprintf(__('%s for referral rewards', 'yayloyalty'), email.title),
            handover: referral,
            enabled: email.enabled,
          },
        ]
      : [row];
  });
}
