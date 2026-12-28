import { useState } from 'react';
import { X, ZapIcon } from 'lucide-react';
import { __ } from '@wordpress/i18n';

import { EmailGroup, EmailHandover, EmailItem } from '@/lib/schema/emails.schema';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { HandoverLine } from './HandoverLine';
import { toHandoverRows } from './handover-status';

/** Customer emails a YayMatik workflow can send in YayLoyalty's place. Hidden without YayMatik. */
export function HandoverBanner({ groups }: { groups: EmailGroup[] }) {
  const [visible, setVisible] = useState(true);
  const items = groups
    .flatMap((group) => group.items)
    .filter((email): email is EmailItem & { handover: EmailHandover } => !!email.handover);

  if (!visible || !items.length) return null;

  return (
    <Card className="bg-primary/7 border-primary-accent text-primary-accent relative gap-0 border px-4 py-3">
      <Button
        type="button"
        variant="primary-soft"
        className="absolute top-3 right-3 z-1 size-2 bg-transparent"
        aria-label={__('Dismiss', 'yayloyalty')}
        onClick={() => setVisible(false)}
      >
        <X className="size-3" />
      </Button>
      <div className="flex flex-col items-start justify-start gap-0.5 pr-6 text-left">
        <p className="flex items-center gap-1.5 text-sm/5 font-semibold">
          <ZapIcon fill="currentColor" className="size-4" />
          {__('YayMatik Workflows', 'yayloyalty')}
        </p>
        <p className="text-xs/5 opacity-80">
          {__(
            'A YayMatik workflow can send these customer emails instead of YayLoyalty, with your own conditions and timing.',
            'yayloyalty',
          )}
        </p>
        <ul className="mt-1 flex flex-col gap-1">
          {toHandoverRows(items).map((row) => (
            <HandoverLine key={row.key} title={row.title} handover={row.handover} enabled={row.enabled} />
          ))}
        </ul>
      </div>
    </Card>
  );
}
