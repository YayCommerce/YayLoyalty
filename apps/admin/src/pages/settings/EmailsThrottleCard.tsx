import { Controller, useFormContext } from 'react-hook-form';
import { __ } from '@wordpress/i18n';

import { EmailGroup, EmailsFormValues } from '@/lib/schema/emails.schema';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { OptionalCountInput } from '@/components/ui/custom/amount-inputs';
import { mayWorkflowEmail } from '@/components/integrated/YayMatik/handover-status';

/** Weekly per-customer send cap, enforced by EmailThrottle when an email sends. */
export function EmailsThrottleCard({ groups }: { groups: EmailGroup[] }) {
  const { control } = useFormContext<EmailsFormValues>();
  const hasWorkflowNote = mayWorkflowEmail(groups, window.yayLoyaltyAdmin?.yaymatik_referral?.reward);

  return (
    <Card className="gap-3">
      <CardHeader>
        <CardTitle>{__('Throttle', 'yayloyalty')}</CardTitle>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        <div className="flex items-center gap-3">
          <Controller
            control={control}
            name="throttle_per_week"
            render={({ field }) => (
              <OptionalCountInput
                className="w-40 shrink-0"
                value={field.value}
                unit={__('per week', 'yayloyalty')}
                onValueChange={field.onChange}
              />
            )}
          />
          <span className="text-muted-foreground text-sm">
            {__('maximum loyalty emails per customer', 'yayloyalty')}
          </span>
        </div>
        <p className="text-muted-foreground text-xs">
          {__("Order and account emails from WooCommerce aren't counted toward this cap.", 'yayloyalty')}
        </p>
        {hasWorkflowNote ? (
          <p className="text-muted-foreground text-xs">
            {__('Emails sent by a YayMatik workflow may not follow this limit.', 'yayloyalty')}
          </p>
        ) : null}
        <p className="text-muted-foreground text-xs">{__('Leave empty for no limit.', 'yayloyalty')}</p>
      </CardContent>
    </Card>
  );
}
