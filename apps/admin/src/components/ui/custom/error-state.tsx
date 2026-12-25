import { AlertTriangle, Ban, ServerCrash, WifiOff } from 'lucide-react';
import { __ } from '@wordpress/i18n';

import { ReadableApiError, SessionExpiredError } from '@/lib/api/session';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { LoginLink } from '@/components/ui/custom/login-link';

/** The kind of failure. Today it only picks the icon. */
export type ErrorStateKind = 'generic' | 'network' | 'not-found' | 'forbidden' | 'server';

const KIND_ICON: Record<ErrorStateKind, typeof AlertTriangle> = {
  generic: AlertTriangle,
  network: WifiOff,
  'not-found': Ban,
  forbidden: Ban,
  server: ServerCrash,
};

/**
 * Shared inline banner for a failed query or mutation. No caller passes `kind` yet.
 * `onRetry` adds a retry action. `error` replaces `message` when it says
 * more: an expired session, a blocked request or an unreadable answer.
 */
export function ErrorState({
  message,
  error,
  kind = 'generic',
  onRetry,
  className,
}: {
  message: string;
  error?: unknown;
  kind?: ErrorStateKind;
  onRetry?: () => void;
  className?: string;
}) {
  const Icon = KIND_ICON[kind];

  return (
    <Alert destructive className={className}>
      <Icon />
      <AlertDescription className="flex flex-wrap items-center gap-x-2 gap-y-1">
        <span>{error instanceof ReadableApiError ? error.message : message}</span>
        {error instanceof SessionExpiredError && <LoginLink />}
        {onRetry && (
          <Button variant="link" size="sm" className="text-destructive h-auto p-0" onClick={onRetry}>
            {__('Try again', 'yayloyalty')}
          </Button>
        )}
      </AlertDescription>
    </Alert>
  );
}
