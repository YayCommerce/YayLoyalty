import { Crown } from 'lucide-react';
import { __ } from '@wordpress/i18n';

import { toTriggerLine } from '@/components/integrated/YayMatik/workflow-line';
import { WorkflowsDialog } from '@/components/integrated/YayMatik/WorkflowsDialog';

/** "Improve with YayMatik" in the Tiers page header: the tier workflow. Hidden without YayMatik. */
export function TierWorkflowsDialog() {
  const data = window.yayLoyaltyAdmin?.yaymatik_tier;

  if (!data) return null;

  return (
    <WorkflowsDialog
      title={__('Improve tiers with YayMatik', 'yayloyalty')}
      description={__(
        'Workflows that celebrate customers when they move up, with your own timing and coupons.',
        'yayloyalty',
      )}
      items={[
        {
          title: __('Tier reward coupon', 'yayloyalty'),
          icon: Crown,
          description: __('When a customer reaches a tier, send them a coupon only they can use.', 'yayloyalty'),
          line: toTriggerLine(data.reached_active, data.workflows_url, data.template_url),
        },
      ]}
    />
  );
}
