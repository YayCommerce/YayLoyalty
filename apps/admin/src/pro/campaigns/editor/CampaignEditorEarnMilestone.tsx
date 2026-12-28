import { useFormContext } from 'react-hook-form';
import { __ } from '@wordpress/i18n';

import { storeCurrency } from '@/lib/helpers/format.helper';
import type { FirstOrderConfig, OrderCountConfig, SpendMilestoneConfig } from '@/lib/schema/campaign.schema';
import { AMOUNT_INPUT_WIDTH, MoneyInput } from '@/components/ui/custom/amount-inputs';
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { NumberInputInput, NumberInputRoot, NumberInputUnit } from '@/components/ui/number-input';
import { Switch } from '@/components/ui/switch';
import { CampaignFormValues } from './campaign-editor.form';

type MilestoneTrigger = 'first_order' | 'order_count' | 'spend_milestone';

type MilestoneConfig = FirstOrderConfig & OrderCountConfig & SpendMilestoneConfig;

/** Reward fields for the milestone triggers: flat points once a shopper's completed orders reach a milestone. */
export function CampaignEditorEarnMilestone({ trigger }: { trigger: MilestoneTrigger }) {
  const { watch, setValue, formState } = useFormContext<CampaignFormValues>();
  const config = watch('config') as MilestoneConfig;
  const currency = storeCurrency();
  const spendAmountError = formState.errors.config?.spend_amount;

  function patchConfig(patch: Partial<MilestoneConfig>) {
    setValue('config', { ...config, ...patch }, { shouldDirty: true, shouldValidate: true });
  }

  return (
    <>
      <Field>
        <FieldLabel htmlFor="reward-milestone-points">{__('Award', 'yayloyalty')}</FieldLabel>
        <FieldContent>
          <NumberInputRoot
            size="small"
            className={AMOUNT_INPUT_WIDTH}
            min={0}
            value={config.points ?? 0}
            onValueChange={(points) => patchConfig({ points })}
          >
            <NumberInputInput id="reward-milestone-points" />
            <NumberInputUnit unit={__('points', 'yayloyalty')} />
          </NumberInputRoot>
          <FieldDescription>
            {__('Paid once, when a completed order reaches the milestone.', 'yayloyalty')}
          </FieldDescription>
        </FieldContent>
      </Field>

      {trigger === 'first_order' ? (
        <Field>
          <FieldLabel htmlFor="reward-first-order-min">{__('Minimum order', 'yayloyalty')}</FieldLabel>
          <FieldContent>
            <MoneyInput
              id="reward-first-order-min"
              value={config.min_subtotal ?? 0}
              currency={currency}
              onValueChange={(min_subtotal) => patchConfig({ min_subtotal })}
            />
            <FieldDescription>{__('0 pays any first order.', 'yayloyalty')}</FieldDescription>
          </FieldContent>
        </Field>
      ) : null}

      {trigger === 'order_count' ? (
        <Field>
          <FieldLabel htmlFor="reward-order-count">{__('Order number', 'yayloyalty')}</FieldLabel>
          <FieldContent>
            <NumberInputRoot
              size="small"
              className={AMOUNT_INPUT_WIDTH}
              min={1}
              value={config.order_count ?? 1}
              onValueChange={(order_count) => patchConfig({ order_count })}
            >
              <NumberInputInput id="reward-order-count" />
              <NumberInputUnit unit={__('orders', 'yayloyalty')} />
            </NumberInputRoot>
            <FieldDescription>{__("Counts the customer's completed orders.", 'yayloyalty')}</FieldDescription>
          </FieldContent>
        </Field>
      ) : null}

      {trigger === 'spend_milestone' ? (
        <Field>
          <FieldLabel htmlFor="reward-spend-amount">{__('Spend amount', 'yayloyalty')}</FieldLabel>
          <FieldContent>
            <MoneyInput
              id="reward-spend-amount"
              value={config.spend_amount ?? 0}
              currency={currency}
              onValueChange={(spend_amount) => patchConfig({ spend_amount })}
            />
            {spendAmountError ? (
              <FieldError errors={[spendAmountError]} />
            ) : (
              <FieldDescription>
                {__('Total of completed orders after refunds, in the store currency.', 'yayloyalty')}
              </FieldDescription>
            )}
          </FieldContent>
        </Field>
      ) : null}

      {trigger !== 'first_order' ? (
        <Field>
          <FieldLabel htmlFor="reward-milestone-repeat">
            {trigger === 'order_count'
              ? __('Repeat every N orders', 'yayloyalty')
              : __('Repeat every time', 'yayloyalty')}
          </FieldLabel>
          <Switch
            id="reward-milestone-repeat"
            className="w-11!"
            checked={!!config.repeat}
            onCheckedChange={(repeat) => patchConfig({ repeat })}
          />
        </Field>
      ) : null}
    </>
  );
}
