import { useFormContext } from 'react-hook-form';
import { __, sprintf } from '@wordpress/i18n';

import {
  BIRTHDAY_DAYS_BEFORE_MAX,
  BirthdayConfig,
  CampaignTrigger,
  ReviewConfig,
  SignupConfig,
} from '@/lib/schema/campaign.schema';
import { AMOUNT_INPUT_WIDTH } from '@/components/ui/custom/amount-inputs';
import { Field, FieldContent, FieldDescription, FieldLabel } from '@/components/ui/field';
import { NumberInputInput, NumberInputRoot, NumberInputUnit } from '@/components/ui/number-input';
import { Switch } from '@/components/ui/switch';
import { triggerLabel } from '../campaign-labels';
import { CampaignFormValues, useCampaignEditorContext } from './campaign-editor.form';
import { CampaignEditorEarnMilestone } from './CampaignEditorEarnMilestone';
import { CampaignEditorEarnPurchase } from './CampaignEditorEarnPurchase';
import { CampaignEditorEarnRenewal } from './CampaignEditorEarnRenewal';
import { CampaignEditorEarnSocial } from './CampaignEditorEarnSocial';

/** Reward section: the per-trigger field maps behind the editor's third card. */

/** Dispatches on the effective trigger (context's `trigger`, not campaign.trigger — see CampaignEditorContextValue); anything without a field map falls back to EarnFieldsUnknown. */
export function CampaignEditorEarn() {
  const { trigger } = useCampaignEditorContext();

  switch (trigger) {
    case 'purchase':
      return <CampaignEditorEarnPurchase />;
    case 'signup':
      return <EarnFieldsSignup />;
    case 'review':
      return <EarnFieldsReview />;
    case 'birthday':
      return <EarnFieldsBirthday />;
    case 'social':
      return <CampaignEditorEarnSocial />;
    case 'renewal':
      return <CampaignEditorEarnRenewal />;
    case 'first_order':
    case 'order_count':
    case 'spend_milestone':
      return <CampaignEditorEarnMilestone trigger={trigger} />;
    default:
      return <EarnFieldsUnknown trigger={trigger} />;
  }
}

function EarnFieldsSignup() {
  const { watch, setValue } = useFormContext<CampaignFormValues>();
  const config = watch('config') as SignupConfig;

  return (
    <Field>
      <FieldLabel htmlFor="reward-signup-points">{__('Award', 'yayloyalty')}</FieldLabel>
      <FieldContent>
        <NumberInputRoot
          size="small"
          className={AMOUNT_INPUT_WIDTH}
          min={0}
          value={config.points ?? 0}
          onValueChange={(points) =>
            setValue('config', { ...config, points }, { shouldDirty: true, shouldValidate: true })
          }
        >
          <NumberInputInput id="reward-signup-points" />
          <NumberInputUnit unit={__('points', 'yayloyalty')} />
        </NumberInputRoot>
        <FieldDescription>
          {__('Awarded once, the first time a customer creates an account.', 'yayloyalty')}
        </FieldDescription>
      </FieldContent>
    </Field>
  );
}

function EarnFieldsReview() {
  const { watch, setValue } = useFormContext<CampaignFormValues>();
  const config = watch('config') as ReviewConfig;

  function patchConfig(patch: Partial<ReviewConfig>) {
    setValue('config', { ...config, ...patch }, { shouldDirty: true, shouldValidate: true });
  }

  return (
    <>
      <Field>
        <FieldLabel htmlFor="reward-review-points">{__('Award', 'yayloyalty')}</FieldLabel>
        <FieldContent>
          <NumberInputRoot
            size="small"
            className={AMOUNT_INPUT_WIDTH}
            min={0}
            value={config.points ?? 0}
            onValueChange={(points) => patchConfig({ points })}
          >
            <NumberInputInput id="reward-review-points" />
            <NumberInputUnit unit={__('points', 'yayloyalty')} />
          </NumberInputRoot>
          <FieldDescription>{__('Per approved product review.', 'yayloyalty')}</FieldDescription>
        </FieldContent>
      </Field>

      <Field>
        <FieldLabel htmlFor="reward-review-media-bonus">{__('Media bonus', 'yayloyalty')}</FieldLabel>
        <FieldContent>
          <NumberInputRoot
            size="small"
            className={AMOUNT_INPUT_WIDTH}
            min={0}
            value={config.media_bonus_points ?? 0}
            onValueChange={(media_bonus_points) => patchConfig({ media_bonus_points })}
          >
            <NumberInputInput id="reward-review-media-bonus" />
            <NumberInputUnit unit={__('points', 'yayloyalty')} />
          </NumberInputRoot>
          <FieldDescription>
            {__('Extra points when the review includes a photo or video.', 'yayloyalty')}
          </FieldDescription>
        </FieldContent>
      </Field>

      <Field>
        <FieldLabel htmlFor="reward-review-verified">{__('Verified purchases only', 'yayloyalty')}</FieldLabel>
        <Switch
          id="reward-review-verified"
          className="w-11!"
          checked={!!config.require_verified}
          onCheckedChange={(require_verified) => patchConfig({ require_verified })}
        />
      </Field>

      <Field>
        <FieldLabel htmlFor="reward-review-one-per-product">{__('One review per product', 'yayloyalty')}</FieldLabel>
        <Switch
          id="reward-review-one-per-product"
          className="w-11!"
          checked={!!config.one_per_product}
          onCheckedChange={(one_per_product) => patchConfig({ one_per_product })}
        />
      </Field>
    </>
  );
}

function EarnFieldsBirthday() {
  const { watch, setValue } = useFormContext<CampaignFormValues>();
  const config = watch('config') as BirthdayConfig;

  function patchConfig(patch: Partial<BirthdayConfig>) {
    setValue('config', { ...config, ...patch }, { shouldDirty: true, shouldValidate: true });
  }

  return (
    <>
      <Field>
        <FieldLabel htmlFor="reward-birthday-points">{__('Award', 'yayloyalty')}</FieldLabel>
        <FieldContent>
          <NumberInputRoot
            size="small"
            className={AMOUNT_INPUT_WIDTH}
            min={0}
            value={config.points ?? 0}
            onValueChange={(points) => patchConfig({ points })}
          >
            <NumberInputInput id="reward-birthday-points" />
            <NumberInputUnit unit={__('points', 'yayloyalty')} />
          </NumberInputRoot>
          <FieldDescription>
            {__('Once a year, to customers who added their birthday in My Account.', 'yayloyalty')}
          </FieldDescription>
        </FieldContent>
      </Field>

      <Field>
        <FieldLabel htmlFor="reward-birthday-days-before">{__('Award early', 'yayloyalty')}</FieldLabel>
        <FieldContent>
          <NumberInputRoot
            size="small"
            className="w-36"
            min={0}
            max={BIRTHDAY_DAYS_BEFORE_MAX}
            value={config.days_before ?? 0}
            onValueChange={(days_before) => patchConfig({ days_before })}
          >
            <NumberInputInput id="reward-birthday-days-before" />
            <NumberInputUnit unit={__('days before', 'yayloyalty')} />
          </NumberInputRoot>
          <FieldDescription>{__('0 awards on the birthday itself.', 'yayloyalty')}</FieldDescription>
        </FieldContent>
      </Field>
    </>
  );
}

/**
 * Fallback for a trigger with no field map (referral, or one a newer build adds). Binds
 * nothing back to config: the seeded clone must round-trip untouched, or
 * this would erase on the client what the server preserves for a downgrade.
 */
function EarnFieldsUnknown({ trigger }: { trigger: CampaignTrigger }) {
  const { watch } = useFormContext<CampaignFormValues>();
  const config = watch('config');
  const entries = Object.entries(config ?? {});

  return (
    <div className="flex flex-col gap-3">
      <FieldDescription>
        {sprintf(
          /* translators: %s: the trigger's display label, e.g. "Birthday". */
          __(
            'This build has no editor for the "%s" trigger yet. Its settings are shown below for reference and are saved back unchanged.',
            'yayloyalty',
          ),
          triggerLabel(trigger),
        )}
      </FieldDescription>

      {entries.length === 0 ? (
        <p className="text-muted-foreground text-sm">{__('No settings stored.', 'yayloyalty')}</p>
      ) : (
        // Plain text nodes only; these values are campaign-supplied and untyped.
        <dl className="flex flex-col gap-1.5 text-sm">
          {entries.map(([key, value]) => (
            <div key={key} className="flex items-baseline justify-between gap-3">
              <dt className="text-muted-foreground font-mono text-xs">{key}</dt>
              <dd className="text-right font-mono text-xs break-all">{formatUnknownConfigValue(value)}</dd>
            </div>
          ))}
        </dl>
      )}
    </div>
  );
}

function formatUnknownConfigValue(value: unknown): string {
  if (value === null || value === undefined) {
    return '—';
  }

  if (typeof value === 'object') {
    return JSON.stringify(value);
  }

  return String(value);
}
