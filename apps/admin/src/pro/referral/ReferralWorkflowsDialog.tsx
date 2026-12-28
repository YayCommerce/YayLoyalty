import { ExternalLink, ZapIcon } from 'lucide-react';
import { __ } from '@wordpress/i18n';

import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from '@/components/ui/custom/dialog';
import { HandoverStatus } from '@/components/integrated/YayMatik/handover-status';
import { ReferralWorkflowLine, toReferralWorkflowLines } from './referral-workflows';

/** "Improve with YayMatik" beside the Referral tabs: the referral workflows and who sends their emails. Hidden without YayMatik. */
export function ReferralWorkflowsDialog() {
  const data = window.yayLoyaltyAdmin?.yaymatik_referral;

  if (!data) return null;

  const lines = toReferralWorkflowLines(data);

  return (
    <Dialog>
      <DialogTrigger asChild>
        <Button variant="primary-soft" size="sm">
          <ZapIcon fill="currentColor" className="size-3.5" />
          {__('Improve with YayMatik', 'yayloyalty')}
        </Button>
      </DialogTrigger>
      <DialogContent>
        <DialogHeader>
          <DialogTitle className="flex items-center gap-1.5">
            <ZapIcon fill="currentColor" className="text-primary size-4" />
            {__('Improve referrals with YayMatik', 'yayloyalty')}
          </DialogTitle>
          <DialogDescription>
            {__('Workflows that email advocates with your own timing and coupons.', 'yayloyalty')}
          </DialogDescription>
        </DialogHeader>
        <div className="flex flex-col divide-y">
          <WorkflowItem
            title={__('Referral reward', 'yayloyalty')}
            description={__(
              'When an advocate gets referral points, thank them with a coupon. It can send the referral reward email instead of YayLoyalty.',
              'yayloyalty',
            )}
            line={lines.reward}
          />
          <WorkflowItem
            title={__('Your friend joined', 'yayloyalty')}
            description={__(
              'When a referred friend signs up, tell the advocate their points are on the way.',
              'yayloyalty',
            )}
            line={lines.friendJoined}
          />
        </div>
      </DialogContent>
    </Dialog>
  );
}

function WorkflowItem({
  title,
  description,
  line,
}: {
  title: string;
  description: string;
  line: ReferralWorkflowLine;
}) {
  return (
    <div className="flex flex-col gap-1.5 py-3 first:pt-0 last:pb-0">
      <p className="text-sm font-semibold">{title}</p>
      <p className="text-muted-foreground text-xs/5">{description}</p>
      <div className="flex items-center justify-between gap-3">
        <LineText line={line} />
        <LineAction line={line} />
      </div>
    </div>
  );
}

function LineText({ line }: { line: ReferralWorkflowLine }) {
  if (line.kind === 'template') {
    return <span className="text-muted-foreground text-xs/5">{__('No workflow yet.', 'yayloyalty')}</span>;
  }

  if (line.kind === 'active') {
    return <span className="text-xs/5">{__('An active workflow uses this trigger.', 'yayloyalty')}</span>;
  }

  const { text, link } = statusText(line.status);

  return (
    <span className="text-xs/5">
      {text}{' '}
      {link && (
        <a href={link.url} className="font-medium underline underline-offset-2 hover:no-underline">
          {link.text}
        </a>
      )}
    </span>
  );
}

function LineAction({ line }: { line: ReferralWorkflowLine }) {
  if (line.kind === 'status') return null;

  return (
    <Button asChild variant="outline" size="sm" className="shrink-0">
      <a href={line.url}>
        {line.kind === 'template' ? __('Use this template', 'yayloyalty') : __('Open YayMatik', 'yayloyalty')}
        <ExternalLink className="size-3.5" />
      </a>
    </Button>
  );
}

/** The payout email's hand-over, worded as on the Emails page. */
function statusText(status: HandoverStatus): { text: string; link: { url: string; text: string } | null } {
  switch (status.kind) {
    case 'sent':
      return { text: __('Sent by YayMatik:', 'yayloyalty'), link: { url: status.url, text: status.names } };
    case 'stalled':
      return {
        text: __('Its YayMatik workflow can’t send it now, so YayLoyalty sends it:', 'yayloyalty'),
        link: { url: status.url, text: status.name },
      };
    case 'off':
      return {
        text: __('Its YayMatik workflow is off, so YayLoyalty sends it:', 'yayloyalty'),
        link: { url: status.url, text: status.name },
      };
    case 'other_workflow':
      return {
        text: __(
          'Switched off here, but an active YayMatik workflow uses this email’s trigger and may email customers.',
          'yayloyalty',
        ),
        link: status.url ? { url: status.url, text: status.name } : null,
      };
    case 'switched_off':
      return {
        text: __('Switched off, so no one sends it.', 'yayloyalty'),
        link: status.url ? { url: status.url, text: status.name } : null,
      };
    default:
      return { text: __('Sent by YayLoyalty.', 'yayloyalty'), link: null };
  }
}
