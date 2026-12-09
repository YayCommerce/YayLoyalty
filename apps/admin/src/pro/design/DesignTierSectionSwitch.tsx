import { VISIBILITY_SECTION_TIER_LABEL } from '@/pages/settings/design-settings.copy';
import { VisibilitySwitchField } from '@/pages/settings/DesignVisibilitySwitchField';
import { useTiersEnabled } from '@/pro/tiers/tiers.queries';

/** My Points' "Your tier" switch: only while tiers are on, since the section is empty without them. */
export function DesignTierSectionSwitch({ disabled }: { disabled: boolean }) {
  if (!useTiersEnabled()) {
    return null;
  }

  return <VisibilitySwitchField name="show_section_tier" label={VISIBILITY_SECTION_TIER_LABEL()} disabled={disabled} />;
}
