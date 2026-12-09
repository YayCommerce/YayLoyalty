import { VISIBILITY_SECTION_TIER_LABEL } from '@/pages/settings/design-settings.copy';
import { VisibilityCheckbox } from '@/pages/settings/DesignVisibilitySwitchField';
import { useTiersEnabled } from '@/pro/tiers/tiers.queries';

/** My Points' "Your tier" checkbox: only while tiers are on, since the section is empty without them. */
export function DesignTierSectionSwitch() {
  if (!useTiersEnabled()) {
    return null;
  }

  return <VisibilityCheckbox name="show_section_tier" label={VISIBILITY_SECTION_TIER_LABEL()} chip />;
}
