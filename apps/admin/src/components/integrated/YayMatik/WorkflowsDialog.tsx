import { ExternalLink, LucideIcon, ZapIcon } from 'lucide-react';
import { __ } from '@wordpress/i18n';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from '@/components/ui/custom/dialog';
import { HandoverStatus } from './handover-status';
import { toLineState, WorkflowLine } from './workflow-line';

export type WorkflowItem = { title: string; description: string; icon: LucideIcon; line: WorkflowLine };

/** An "Improve with YayMatik" button and its dialog: the page's workflows and who sends their emails. */
export function WorkflowsDialog({
  title,
  description,
  items,
}: {
  title: string;
  description: string;
  items: WorkflowItem[];
}) {
  return (
    <Dialog>
      <DialogTrigger asChild>
        <Button variant="primary-soft" size="sm">
          <ZapIcon fill="currentColor" className="size-3.5" />
          {__('Improve with YayMatik', 'yayloyalty')}
        </Button>
      </DialogTrigger>
      <DialogContent className="sm:max-w-xl">
        <DialogHeader className="flex-row items-start gap-3 pr-6 text-left">
          <span className="bg-primary/8 text-primary grid size-10 shrink-0 place-items-center rounded-lg">
            <ZapIcon fill="currentColor" className="size-5" />
          </span>
          <div className="flex min-w-0 flex-col">
            <DialogTitle className="leading-6">{title}</DialogTitle>
            <DialogDescription className="text-muted-foreground text-xs/5">{description}</DialogDescription>
          </div>
        </DialogHeader>
        <ul className="flex flex-col gap-2.5">
          {items.map((item) => (
            <WorkflowCard key={item.title} item={item} />
          ))}
        </ul>
      </DialogContent>
    </Dialog>
  );
}

function WorkflowCard({ item }: { item: WorkflowItem }) {
  const { icon: Icon, line } = item;
  const badge = badgeOf(line);
  const status = line.kind === 'status' ? statusText(line.status) : null;
  const action = actionOf(line);

  return (
    <li className="flex items-start gap-3 rounded-lg border p-3.5">
      <span className="bg-muted text-foreground grid size-9 shrink-0 place-items-center rounded-md">
        <Icon className="size-4.5" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col gap-1">
        <div className="flex flex-wrap items-center gap-2">
          <p className="text-sm font-semibold">{item.title}</p>
          <Badge variant={badge.variant} className="h-5 rounded-full px-2 text-[11px] font-medium">
            {badge.label}
          </Badge>
        </div>
        <p className="text-muted-foreground text-xs/5">{item.description}</p>
        {status && (
          <p className="text-xs/5">
            {status.text}
            {status.link && <span className="font-medium"> {status.link.text}</span>}
          </p>
        )}
      </div>
      {action && (
        <Button asChild variant="outline" size="sm" className="shrink-0">
          <a href={action.url}>
            {action.label}
            <ExternalLink className="size-3.5" />
          </a>
        </Button>
      )}
    </li>
  );
}

function badgeOf(line: WorkflowLine): {
  label: string;
  variant: 'success-soft' | 'warning-soft' | 'destructive-soft' | 'dimmed';
} {
  switch (toLineState(line)) {
    case 'none':
      return { label: __('No workflow', 'yayloyalty'), variant: 'dimmed' };
    case 'active':
      return { label: __('Active', 'yayloyalty'), variant: 'success-soft' };
    case 'attention':
      return { label: __('Needs attention', 'yayloyalty'), variant: 'warning-soft' };
    default:
      return { label: __('Inactive', 'yayloyalty'), variant: 'destructive-soft' };
  }
}

function actionOf(line: WorkflowLine): { label: string; url: string } | null {
  if (line.kind === 'template') return { label: __('Use template', 'yayloyalty'), url: line.url };
  if (line.kind === 'active') return { label: __('Open YayMatik', 'yayloyalty'), url: line.url };

  const link = statusText(line.status).link;

  if (link) return { label: __('Open workflow', 'yayloyalty'), url: link.url };

  return line.triggerActive ? { label: __('Open YayMatik', 'yayloyalty'), url: line.workflowsUrl } : null;
}

/** An email's hand-over, worded as on the Emails page. */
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
