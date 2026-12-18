import { Controller, useFormContext } from 'react-hook-form';
import { __ } from '@wordpress/i18n';

import { GUEST_ORDER_DAYS_MAX } from '@/lib/schema/settings.schema';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { AMOUNT_INPUT_WIDTH } from '@/components/ui/custom/amount-inputs';
import { Label } from '@/components/ui/label';
import { NumberInputInput, NumberInputRoot, NumberInputUnit } from '@/components/ui/number-input';
import {
  GUEST_ORDERS_DESCRIPTION,
  GUEST_ORDERS_HINT,
  GUEST_ORDERS_LABEL,
  GUEST_ORDERS_TITLE,
} from './general-settings.copy';
import type { GeneralSettingsFormValues } from './general-settings.form';

const FIELD_ID = 'yayloyalty-guest-order-days';

/** How old a guest order may be and still earn once it joins an account. GuestOrders (PHP) applies it. */
export function GuestOrdersCard() {
  const { control } = useFormContext<GeneralSettingsFormValues>();

  return (
    <Card className="gap-3">
      <CardHeader>
        <CardTitle>{GUEST_ORDERS_TITLE()}</CardTitle>
        <CardDescription>{GUEST_ORDERS_DESCRIPTION()}</CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-2">
        <Label htmlFor={FIELD_ID}>{GUEST_ORDERS_LABEL()}</Label>
        <Controller
          control={control}
          name="guest_order_days"
          render={({ field }) => (
            // Not OptionalCountInput: its minimum of 1 would turn a typed 0, which means no limit here, into one day.
            <NumberInputRoot
              size="small"
              className={AMOUNT_INPUT_WIDTH}
              nullable
              min={0}
              max={GUEST_ORDER_DAYS_MAX}
              value={field.value}
              onValueChange={(days) => field.onChange(days || null)}
            >
              <NumberInputInput id={FIELD_ID} placeholder={__('No limit', 'yayloyalty')} />
              <NumberInputUnit unit={__('days', 'yayloyalty')} />
            </NumberInputRoot>
          )}
        />
        <p className="text-muted-foreground text-xs">{GUEST_ORDERS_HINT()}</p>
      </CardContent>
    </Card>
  );
}
