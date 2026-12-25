import { __ } from '@wordpress/i18n';

import { EmailHandover } from '@/lib/schema/emails.schema';
import { toHandoverStatus } from './handover-status';

/** Who sends one email, with a link to the workflow or to a new draft. */
export function HandoverLine({ title, handover, enabled }: { title: string; handover: EmailHandover; enabled: boolean }) {
  const line = toHandoverStatus(handover, enabled);
  const createText = __('Create with YayMatik', 'yayloyalty') as string;

  let status: string;
  let link: { url: string; text: string };
  let note = '';

  switch (line.kind) {
    case 'sent':
      status = __('Sent by YayMatik:', 'yayloyalty');
      link = { url: line.url, text: line.names };
      note = line.uncapped ? __('The weekly email limit doesn’t apply to emails a workflow sends.', 'yayloyalty') : '';
      break;
    case 'stalled':
      status = __('Its YayMatik workflow can’t send it now, so YayLoyalty sends it:', 'yayloyalty');
      link = { url: line.url, text: line.name };
      break;
    case 'off':
      status = __('Its YayMatik workflow is off, so YayLoyalty sends it:', 'yayloyalty');
      link = { url: line.url, text: line.name };
      break;
    case 'other_workflow':
      status = __('Switched off here, but an active YayMatik workflow uses this email’s trigger and may email customers.', 'yayloyalty');
      link = { url: line.url, text: line.name };
      break;
    case 'switched_off':
      status = __('Switched off, so no one sends it.', 'yayloyalty');
      link = { url: line.url, text: line.name || createText };
      break;
    default:
      status = __('Sent by YayLoyalty.', 'yayloyalty');
      link = { url: line.upgradeUrl, text: createText };
  }

  return (
    <li className="text-xs/5">
      <span className="font-medium">{title}</span>
      <span className="opacity-80"> – {status}</span>{' '}
      {link.url && (
        <a href={link.url} className="font-medium underline underline-offset-2 hover:no-underline">
          {link.text}
        </a>
      )}
      {note && <span className="opacity-80"> {note}</span>}
    </li>
  );
}
