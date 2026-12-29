/**
 * The only import surface for src/pro/, which is tree-shaken out of the
 * Lite bundle. Never deep-import `@/pro/...` from shared code. Code from here
 * that Lite still uses fails its build (vite.lite-without-pro.ts).
 * `@/components/pro/` is different and is kept in Lite.
 */

/**
 * Marker validate-build.php greps for: absent from Lite proves registerPro()
 * was dropped, present in Pro proves the check is not vacuous.
 */
export const PRO_BUNDLE_SENTINEL = 'yayloyalty-pro-bundle-a7f3c1';

/**
 * Consumers must guard the JSX with IS_PRO_BUILD. <ProGate> alone is not
 * enough: JSX evaluates children eagerly and drags the subtree into Lite.
 */
export { ConditionsPreview } from './campaigns/ConditionsPreview';
export { CampaignTemplatePicker } from './campaigns/add/CampaignTemplatePicker';
export { CampaignTable } from './campaigns/CampaignTable';
export { CampaignCreator, CampaignEditor } from './campaigns/editor/CampaignEditor';
export { CampaignPerformance } from './campaigns/performance/CampaignPerformance';
export { CustomersSavedSegmentRow } from './customers/CustomersSavedSegmentRow';
export { CustomerTierCard } from './customers/CustomerTierCard';
export { CustomersTierCell } from './customers/CustomersTierCell';
export { CustomersTierFilter, CustomersTierFilterNote, useTierFilterLabel } from './customers/CustomersTierFilter';
export { DashboardProPanels } from './dashboard/DashboardProPanels';
export { DesignPanelSection } from './design/DesignPanelSection';
export { DesignCustomCssSection } from './design/DesignCustomCssSection';
export { DesignTierSectionSwitch } from './design/DesignTierSectionSwitch';
export { removedCssLines } from './design/removed-css-lines';
export { BatchExpirySection, ExpiryModeSection } from './settings/ExpirySections';
export { FraudLimitsSection } from './settings/FraudLimitsSection';
export { StoreLedger } from './ledger/StoreLedger';
export { ReferralLayout } from './referral/ReferralLayout';
export { ReferralsTab } from './referral/referrals/ReferralsTab';
export { ApprovalsTab } from './referral/approvals/ApprovalsTab';
export { ReferralApprovalsBadge } from './referral/approvals/ReferralApprovalsBadge';
export { CustomerReferralsTab } from './referral/drawer/CustomerReferralsTab';
export { CustomerReferralsTrigger } from './referral/drawer/CustomerReferralsTrigger';
export { ReferralSettingsPage } from './referral/settings/ReferralSettingsPage';
export { RewardCreator, RewardEditor } from './rewards/editor/RewardEditor';
export { RewardTable } from './rewards/RewardTable';
export { TierCatalog } from './tiers/TierCatalog';
export { TierWorkflowsDialog } from './integrated/YayMatik/TierWorkflowsDialog';
export { TierModeCard } from './tiers/TierModeCard';
export { TierSwitchCard } from './tiers/TierSwitchCard';
export { useTiersEnabled } from './tiers/tiers.queries';

/** Keeps the sentinel reachable code rather than a literal a minifier may discard. */
export function proBundleMarker(): string {
  return PRO_BUNDLE_SENTINEL;
}

/**
 * Pro's entry point, called from main.tsx behind the build flag. Registers
 * only the sentinel, which keeps it reachable in a Pro build.
 */
export function registerPro(): void {
  // A window assignment stops a minifier from treating the call as removable.
  (window as unknown as Record<string, string>).__yayLoyaltyPro = proBundleMarker();
}
