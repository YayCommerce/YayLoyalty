import { __ } from '@wordpress/i18n';

import { cn } from '@/lib/utils';

/** Opens the login page in a new tab, so the edits on this one stay. */
export function LoginLink({ className }: { className?: string }) {
  return (
    <a
      href={window.yayLoyaltyMeta.wpMeta.loginUrl}
      target="_blank"
      rel="noreferrer"
      className={cn('font-medium whitespace-nowrap underline', className)}
    >
      {__('Log in', 'yayloyalty')}
    </a>
  );
}
