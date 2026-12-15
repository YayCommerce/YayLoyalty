import { ReactNode, useState } from 'react';
import { Package } from 'lucide-react';
import { FieldError as HookFieldError, useFormContext, useWatch } from 'react-hook-form';
import { __, _n, sprintf } from '@wordpress/i18n';

import { numberConfig } from '@/lib/helpers/reward.helper';
import { useProductSummaryQuery } from '@/lib/queries/lookup.queries';
import { isCatalogRewardType, REWARD_CONDITION_TYPES, RewardType } from '@/lib/schema/reward.schema';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { MoneyInput, OptionalMoneyInput, PointsInput } from '@/components/ui/custom/amount-inputs';
import { LookupMultiSelect } from '@/components/ui/custom/lookup-multi-select';
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { NumberInputInput, NumberInputRoot, NumberInputUnit } from '@/components/ui/number-input';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { FlexibleDiscountConfig, FlexibleDiscountFields } from '@/pages/rewards/FlexibleDiscountFields';
import { rewardCouponCodeCopy } from '@/pages/rewards/reward-coupon-code.copy';
import { ConditionListEditor } from '../../conditions/ConditionListEditor';
import { RewardFormValues } from './reward-editor.form';
import { RewardEditorStatusFields } from './RewardEditorStatusFields';
import { RewardEditorTier } from './RewardEditorTier';
import { RewardModalSection } from './RewardModalSection';

/**
 * The modal's sections for one reward type: basics, the built-in's rate or a catalog reward's cost and value,
 * who can redeem it, then status and schedule. `typePicker` sits beside the name; `couponCode` is the saved
 * reward's, absent while creating.
 */
export function RewardEditorSections({
  type,
  typePicker,
  couponCode,
  isBuiltin,
}: {
  type: RewardType;
  typePicker: ReactNode;
  couponCode?: string;
  isBuiltin: boolean;
}) {
  const isCatalog = isCatalogRewardType(type);

  return (
    <div className="flex flex-col divide-y">
      <RewardModalSection title={__('Basics', 'yayloyalty')}>
        <Field>
          <FieldLabel>{__('Type', 'yayloyalty')}</FieldLabel>
          {typePicker}
        </Field>
        <RewardEditorBasics />
        {couponCode && <RewardEditorCouponCode code={couponCode} />}
      </RewardModalSection>

      <RewardModalSection title={isCatalog ? __('Cost and value', 'yayloyalty') : __('The rate', 'yayloyalty')}>
        {isCatalog ? <RewardEditorValue type={type} /> : <RewardEditorFlexibleDiscount />}
      </RewardModalSection>

      {(type === 'fixed_coupon' || type === 'percent_coupon') && (
        <RewardModalSection title={__('Tier eligibility', 'yayloyalty')}>
          <RewardEditorTier />
        </RewardModalSection>
      )}

      {isCatalog && (
        <RewardModalSection title={__('Who can redeem', 'yayloyalty')}>
          <div className={CONDITION_CHIP_TRUNCATE}>
            <ConditionListEditor
              types={REWARD_CONDITION_TYPES}
              emptyTitle={__('No conditions — every customer can redeem this reward', 'yayloyalty')}
              emptyDescription={__('Add one to limit it, for example to a customer role.', 'yayloyalty')}
            />
          </div>
        </RewardModalSection>
      )}

      <RewardModalSection title={__('Status and schedule', 'yayloyalty')}>
        <RewardEditorStatusFields isBuiltin={isBuiltin} />
      </RewardModalSection>
    </div>
  );
}

/** The chip label is a bare text node, so the chip itself becomes the truncating block and its ✕ sits on top. */
const CONDITION_CHIP_TRUNCATE = [
  '[&_[role=combobox]>span:first-child]:min-w-0 [&_[role=combobox]>span:first-child]:flex-1',
  '**:data-[slot=badge]:relative **:data-[slot=badge]:block **:data-[slot=badge]:max-w-full **:data-[slot=badge]:truncate **:data-[slot=badge]:pe-5 **:data-[slot=badge]:leading-6',
  '[&_[data-slot=badge]>svg]:absolute [&_[data-slot=badge]>svg]:top-1/2 [&_[data-slot=badge]>svg]:right-0.5 [&_[data-slot=badge]>svg]:-translate-y-1/2',
].join(' ');

/* ─── form access ────────────────────────────────────────────────────── */

const EDIT = { shouldDirty: true, shouldValidate: true } as const;

/** The live config plus a merge-patch writer; config is one form field, so every key edit replaces it whole. */
function useRewardConfig() {
  const { control, setValue, formState } = useFormContext<RewardFormValues>();
  const config = useWatch({ control, name: 'config' });

  function patchConfig(next: Record<string, unknown>) {
    setValue('config', { ...config, ...next }, EDIT);
  }

  // RHF types errors.config by the loose record; the per-type schema reports per key.
  const configErrors = (formState.errors.config ?? {}) as Record<string, HookFieldError | undefined>;

  return { config, patchConfig, configErrors };
}

// Basics

function RewardEditorBasics() {
  const { register, formState } = useFormContext<RewardFormValues>();

  return (
    <Field>
      <FieldLabel htmlFor="reward-basics-name">{__('Reward name', 'yayloyalty')}</FieldLabel>
      <FieldContent>
        <Input id="reward-basics-name" aria-invalid={!!formState.errors.name} {...register('name')} />
        <FieldError errors={[formState.errors.name]} />
        <FieldDescription>
          {__('Customers see this name in the launcher and in My Account.', 'yayloyalty')}
        </FieldDescription>
      </FieldContent>
    </Field>
  );
}

function RewardEditorCouponCode({ code }: { code: string }) {
  const copy = rewardCouponCodeCopy();

  return (
    <Field>
      <FieldLabel htmlFor="reward-basics-coupon-code">{copy.label}</FieldLabel>
      <FieldContent>
        <Input id="reward-basics-coupon-code" value={code} readOnly className="font-mono" />
        <FieldDescription>{copy.description}</FieldDescription>
      </FieldContent>
    </Field>
  );
}

// Cost and value

function RewardEditorFlexibleDiscount() {
  const { config, patchConfig } = useRewardConfig();

  return (
    <FlexibleDiscountFields
      value={config as unknown as FlexibleDiscountConfig}
      onChange={(next) => patchConfig(next as Record<string, unknown>)}
    />
  );
}

function RewardEditorValue({ type }: { type: RewardType }) {
  const { control, setValue, formState } = useFormContext<RewardFormValues>();
  const costPoints = useWatch({ control, name: 'cost_points' });
  const { config, patchConfig, configErrors } = useRewardConfig();
  const currency = String(config.currency ?? '');

  const full = 'w-full max-w-none';

  return (
    <>
      {type === 'free_product' && <RewardEditorProduct />}

      <div className="grid gap-4 sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
        <RewardField
          id="reward-cost-points"
          label={__('Points cost', 'yayloyalty')}
          error={formState.errors.cost_points}
        >
          <PointsInput
            id="reward-cost-points"
            className={full}
            value={costPoints ?? 0}
            min={0}
            onValueChange={(next) => setValue('cost_points', next, EDIT)}
          />
        </RewardField>

        {type === 'fixed_coupon' && (
          <RewardField label={__('Discount amount', 'yayloyalty')} error={configErrors.amount}>
            <MoneyInput
              className={full}
              value={numberConfig(config, 'amount') ?? 0}
              currency={currency}
              onValueChange={(amount) => patchConfig({ amount })}
            />
          </RewardField>
        )}

        {type === 'percent_coupon' && (
          <>
            <RewardField
              label={__('Discount', 'yayloyalty')}
              error={configErrors.percent}
              description={__('Off the order subtotal. Shipping and tax are excluded.', 'yayloyalty')}
            >
              <NumberInputRoot
                size="small"
                className={full}
                min={0}
                max={100}
                value={numberConfig(config, 'percent') ?? 0}
                onValueChange={(percent) => patchConfig({ percent })}
              >
                <NumberInputInput />
                <NumberInputUnit unit="%" />
              </NumberInputRoot>
            </RewardField>
            <RewardField
              label={__('Cap the discount at', 'yayloyalty')}
              error={configErrors.max_discount}
              description={__('Leave empty for no cap.', 'yayloyalty')}
            >
              <OptionalMoneyInput
                className={full}
                value={numberConfig(config, 'max_discount')}
                currency={currency}
                onValueChange={(max_discount) => patchConfig({ max_discount })}
              />
            </RewardField>
          </>
        )}

        {type !== 'free_product' && (
          <RewardField label={__('Minimum order', 'yayloyalty')} error={configErrors.min_order}>
            <OptionalMoneyInput
              className={full}
              value={numberConfig(config, 'min_order')}
              currency={currency}
              min={0}
              placeholder={__('No minimum', 'yayloyalty')}
              onValueChange={(min_order) => patchConfig({ min_order })}
            />
          </RewardField>
        )}
      </div>

      {(type === 'fixed_coupon' || type === 'percent_coupon') && (
        <label className="flex items-center justify-between gap-4 rounded-lg border p-4">
          <span className="flex flex-col gap-0.5">
            <span className="text-sm font-medium">{__('Exclude sale items', 'yayloyalty')}</span>
            <span className="text-muted-foreground text-xs">
              {__('The coupon is refused on orders containing discounted products.', 'yayloyalty')}
            </span>
          </span>
          <Switch
            checked={config.exclude_sale_items === true}
            onCheckedChange={(exclude_sale_items) => patchConfig({ exclude_sale_items })}
          />
        </label>
      )}
    </>
  );
}

function RewardEditorProduct() {
  const { config, patchConfig, configErrors } = useRewardConfig();
  const productId = typeof config.product_id === 'number' ? config.product_id : null;
  const qty = numberConfig(config, 'qty') ?? 1;
  const [isChoosing, setIsChoosing] = useState(false);
  const showPicker = productId === null || isChoosing;

  function choose(ids: number[]) {
    if (ids.length === 0) {
      return;
    }

    patchConfig({ product_id: ids[ids.length - 1], variation_id: null });
    setIsChoosing(false);
  }

  return (
    <>
      <RewardField
        label={__('Product', 'yayloyalty')}
        error={configErrors.product_id}
        description={
          showPicker
            ? __(
                'Variable, grouped, external and subscription products are not listed: they can’t be given.',
                'yayloyalty',
              )
            : undefined
        }
      >
        {showPicker ? (
          <div className="flex items-center gap-2">
            <div className="min-w-0 flex-1">
              {/* Empty on purpose: the picker only ever adds the one product that replaces the current pick. */}
              <LookupMultiSelect
                entity="products"
                giveable
                value={[]}
                onChange={choose}
                placeholder={__('Search products', 'yayloyalty')}
              />
            </div>
            {productId !== null && (
              <Button type="button" variant="link" size="sm" onClick={() => setIsChoosing(false)}>
                {__('Cancel', 'yayloyalty')}
              </Button>
            )}
          </div>
        ) : (
          <RewardProductCard productId={productId} onChange={() => setIsChoosing(true)} />
        )}
      </RewardField>
      <RewardField label={__('Quantity per claim', 'yayloyalty')} error={configErrors.qty}>
        <NumberInputRoot
          size="small"
          className="w-28"
          min={1}
          value={qty}
          onValueChange={(next) => patchConfig({ qty: next })}
        >
          <NumberInputInput />
          <NumberInputUnit unit={_n('item', 'items', qty, 'yayloyalty')} />
        </NumberInputRoot>
      </RewardField>
    </>
  );
}

/** The chosen product as the merchant knows it from WooCommerce: thumbnail, name, SKU · price · categories, live stock. */
function RewardProductCard({ productId, onChange }: { productId: number; onChange: () => void }) {
  const { data: product, isPending, isError } = useProductSummaryQuery(productId);

  const changeButton = (
    <Button type="button" variant="outline" size="sm" className="shrink-0" onClick={onChange}>
      {isError ? __('Choose another product', 'yayloyalty') : __('Change product', 'yayloyalty')}
    </Button>
  );

  if (isPending) {
    return (
      <div className="flex items-center gap-4 rounded-lg border p-3">
        <Skeleton className="size-14 shrink-0 rounded-md" />
        <div className="flex flex-1 flex-col gap-2">
          <Skeleton className="h-4 w-48" />
          <Skeleton className="h-3 w-64" />
        </div>
        <Skeleton className="h-8 w-24" />
      </div>
    );
  }

  if (isError) {
    return (
      <div className="border-destructive/40 bg-destructive/5 flex flex-wrap items-center gap-4 rounded-lg border p-3">
        <ProductThumbnail url={null} />
        <p className="text-destructive min-w-0 flex-1 text-sm">
          {__(
            'This product no longer exists or could not be loaded. Customers cannot claim it until you choose another one.',
            'yayloyalty',
          )}
        </p>
        {changeButton}
      </div>
    );
  }

  const stock = productStockLabel(product.stock_status, product.stock_quantity);
  const details = [
    product.sku && sprintf(/* translators: %s: product SKU. */ __('SKU %s', 'yayloyalty'), product.sku),
    product.price,
    product.category_names,
  ]
    .filter(Boolean)
    .join(' · ');

  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border p-3">
      <ProductThumbnail url={product.image_url} />
      <div className="flex min-w-0 flex-1 flex-col gap-0.5">
        <span className="truncate text-sm font-semibold">{product.name}</span>
        {details && <span className="text-muted-foreground truncate text-xs">{details}</span>}
      </div>
      <div className="flex shrink-0 flex-col items-end gap-0.5 text-right">
        <span className={cn('text-sm font-semibold tabular-nums', !stock.isAvailable && 'text-destructive')}>
          {stock.label}
        </span>
        <span className="text-muted-foreground text-xs">
          {product.stock_quantity === null
            ? __('Stock not tracked', 'yayloyalty')
            : __('WooCommerce inventory', 'yayloyalty')}
        </span>
      </div>
      {changeButton}
    </div>
  );
}

function ProductThumbnail({ url }: { url: string | null }) {
  return url ? (
    <img src={url} alt="" className="size-14 shrink-0 rounded-md border object-cover" />
  ) : (
    <div className="bg-muted text-muted-foreground flex size-14 shrink-0 items-center justify-center rounded-md border">
      <Package className="size-5" aria-hidden />
    </div>
  );
}

/** WooCommerce's stock state in words; a tracked count wins over the bare status while there is stock. */
function productStockLabel(status: string, quantity: number | null): { label: string; isAvailable: boolean } {
  if (status === 'outofstock') {
    return { label: __('Out of stock', 'yayloyalty'), isAvailable: false };
  }

  if (status === 'onbackorder') {
    return { label: __('On backorder', 'yayloyalty'), isAvailable: true };
  }

  if (quantity !== null) {
    return {
      /* translators: %d: units in stock. */
      label: sprintf(_n('%d in stock', '%d in stock', quantity, 'yayloyalty'), quantity),
      isAvailable: quantity > 0,
    };
  }

  return { label: __('In stock', 'yayloyalty'), isAvailable: true };
}

/* ─── field atoms ────────────────────────────────────────────────────── */

function RewardField({
  id,
  label,
  description,
  error,
  children,
}: {
  id?: string;
  label: string;
  description?: string;
  error?: { message?: string };
  children: ReactNode;
}) {
  return (
    <Field>
      <FieldLabel htmlFor={id}>{label}</FieldLabel>
      <FieldContent>
        {children}
        <FieldError errors={[error]} />
        {description && <FieldDescription>{description}</FieldDescription>}
      </FieldContent>
    </Field>
  );
}
