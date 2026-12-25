import { InfoIcon } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';

import { Alert, AlertDescription } from '@/components/ui/alert';
import { MultiSelectCombobox } from '@/components/ui/custom/multi-select-combobox';
import { useTiersEnabled, useTiersQuery } from '../tiers/tiers.queries';

/** Mirrors CustomerRowFilters::TIER_NONE, the source of truth. */
const TIER_NONE = 'none';

/**
 * Live tiers, lowest rank first, then "No tier", then each chosen tier that was deleted. `deleted` stays
 * empty until the tier list has loaded.
 */
function useTierFilterOptions(value: string) {
  // GET /tiers is already in rank order; skip the request while tiers are off.
  const tiers = useTiersQuery(useTiersEnabled()).data;
  const live = [
    ...(tiers ?? []).map((tier) => ({ value: String(tier.id), label: tier.name })),
    { value: TIER_NONE, label: __('No tier', 'yayloyalty') },
  ];
  const chosen = value.split(',').filter(Boolean);
  const deleted = tiers ? chosen.filter((token) => !live.some((option) => option.value === token)) : [];

  return {
    options: [
      ...live,
      ...deleted.map((token) => ({ value: token, label: __('Tier no longer exists', 'yayloyalty') })),
    ],
    allDeleted: chosen.length > 0 && deleted.length === chosen.length,
  };
}

/** The Customers toolbar's Tier filter. Renders nothing while tiers are off. */
export function CustomersTierFilter({
  value,
  onChange,
  disabled,
}: {
  value: string;
  onChange: (value: string) => void;
  disabled: boolean;
}) {
  const enabled = useTiersEnabled();
  const { options } = useTierFilterOptions(value);

  if (!enabled) return null;

  return (
    <div className="w-full">
      <MultiSelectCombobox
        value={value}
        onChange={onChange}
        options={options}
        placeholder={__('Tier', 'yayloyalty')}
        disabled={disabled}
      />
    </div>
  );
}

/** The tier filter's choices as text, such as "Tier: Silver, No tier"; null when it filters nothing. */
export function useTierFilterLabel(value: string): string | null {
  const { options } = useTierFilterOptions(value);
  const names = value
    .split(',')
    .filter(Boolean)
    .map((token) => options.find((option) => option.value === token)?.label)
    .filter((name): name is string => name !== undefined);

  if (names.length === 0) return null;

  return sprintf(
    /* translators: %s: tier names, comma-separated. */
    __('Tier: %s', 'yayloyalty'),
    names.join(', '),
  );
}

/** Why the tier filter matches no one: tiers are off, or every chosen tier was deleted. Otherwise nothing. */
export function CustomersTierFilterNote({ value }: { value: string }) {
  const enabled = useTiersEnabled();
  const { allDeleted } = useTierFilterOptions(value);

  if (value === '' || (enabled && !allDeleted)) return null;

  return (
    <Alert variant="outline">
      <InfoIcon />
      <AlertDescription>
        {enabled
          ? __('No customers match until you pick another tier.', 'yayloyalty')
          : __('Tiers are off. Turn them on to use this segment.', 'yayloyalty')}
      </AlertDescription>
    </Alert>
  );
}
