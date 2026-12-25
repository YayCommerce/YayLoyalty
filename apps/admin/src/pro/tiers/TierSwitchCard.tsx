import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { InfoIcon } from 'lucide-react';
import { toast } from 'sonner';
import { __, _n, sprintf } from '@wordpress/i18n';

import { toastApiError } from '@/lib/api/api';
import { formatCount } from '@/lib/helpers/points.helper';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { ConfirmDialog } from '@/components/ui/custom/confirm-dialog';
import { ErrorState } from '@/components/ui/custom/error-state';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { TIER_KEY, useTierSettingsQuery, useUpdateTierSettingsMutation } from './tiers.queries';

/**
 * The tiers on/off switch, at the top of the Tiers settings panel, and the banner that follows a
 * placement or re-evaluation while it runs. The switch flips only once the merchant confirms.
 */
export function TierSwitchCard() {
  const queryClient = useQueryClient();
  const { data: settings, isPending, isLoadingError, error, refetch } = useTierSettingsQuery();
  const updateSettings = useUpdateTierSettingsMutation();
  const [confirming, setConfirming] = useState<'on' | 'off'>();

  const sweep = settings?.sweep ?? null;
  const hadSweep = useRef(false);

  // The poll stops once the sweep is gone: refresh the member counts and say so.
  useEffect(() => {
    if (hadSweep.current && !sweep) {
      void queryClient.invalidateQueries({ queryKey: TIER_KEY });
      toast.success(__('Customer tiers updated.', 'yayloyalty'));
    }

    hadSweep.current = !!sweep;
  }, [sweep, queryClient]);

  if (isLoadingError) {
    return (
      <div className="border-b p-4">
        <ErrorState
          message={__('Could not load the tier settings.', 'yayloyalty')}
          error={error}
          onRetry={() => refetch()}
        />
      </div>
    );
  }

  function save(enabled: boolean) {
    setConfirming(undefined);
    updateSettings.mutate(
      { tiers_enabled: enabled },
      {
        onError: (error) => toastApiError(error, __('Could not save the tier setting.', 'yayloyalty')),
      },
    );
  }

  return (
    <>
      <div className="flex flex-col gap-3 border-b p-4">
        <div className="flex items-start justify-between gap-4">
          <div className="flex flex-col gap-0.5">
            <label htmlFor="yayloyalty-tiers-enabled" className="text-sm font-semibold">
              {__('Enable tiers', 'yayloyalty')}
            </label>
            <p className="text-muted-foreground text-xs">
              {__("Place customers into tiers by the points they've earned.", 'yayloyalty')}
            </p>
          </div>
          {isPending ? (
            <Skeleton className="h-6 w-11 rounded-full" />
          ) : (
            <Switch
              id="yayloyalty-tiers-enabled"
              className="w-11!"
              checked={settings.tiers_enabled}
              disabled={updateSettings.isPending}
              onCheckedChange={(checked) => setConfirming(checked ? 'on' : 'off')}
            />
          )}
        </div>

        {sweep && (
          <Alert variant="outline">
            <InfoIcon />
            <AlertTitle className="line-clamp-none">
              {sprintf(
                /* translators: 1: customers evaluated so far, 2: customers to evaluate. */
                __('Updating customer tiers… %1$s of %2$s', 'yayloyalty'),
                formatCount(sweep.done),
                formatCount(sweep.total),
              )}
            </AlertTitle>
          </Alert>
        )}
      </div>

      {settings && (
        <>
          <ConfirmDialog
            open={confirming === 'on'}
            onOpenChange={(open) => !open && setConfirming(undefined)}
            title={__('Turn on tiers?', 'yayloyalty')}
            description={sprintf(
              /* translators: %s: the number of customers. */
              _n(
                '%s customer will be placed into the tier their earned points qualify for. No entry bonus is paid for this placement.',
                '%s customers will be placed into the tier their earned points qualify for. No entry bonus is paid for this placement.',
                settings.customer_count,
                'yayloyalty',
              ),
              formatCount(settings.customer_count),
            )}
            confirmLabel={__('Turn on', 'yayloyalty')}
            cancelLabel={__('Cancel', 'yayloyalty')}
            onConfirm={() => save(true)}
          />
          <ConfirmDialog
            open={confirming === 'off'}
            onOpenChange={(open) => !open && setConfirming(undefined)}
            title={__('Turn off tiers?', 'yayloyalty')}
            description={__(
              'Customers keep their current tier, but nothing changes it until you turn tiers back on. Tier columns and the customer tier card are hidden while off.',
              'yayloyalty',
            )}
            confirmLabel={__('Turn off', 'yayloyalty')}
            cancelLabel={__('Cancel', 'yayloyalty')}
            variant="destructive"
            onConfirm={() => save(false)}
          />
        </>
      )}
    </>
  );
}
