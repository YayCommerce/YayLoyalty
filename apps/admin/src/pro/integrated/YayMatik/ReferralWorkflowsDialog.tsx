import { Gift, UserPlus } from 'lucide-react';
import { __ } from '@wordpress/i18n';

import { WorkflowsDialog } from '@/components/integrated/YayMatik/WorkflowsDialog';
import { toReferralWorkflowLines } from './referral-workflows';

/** "Improve with YayMatik" beside the Referral tabs: the referral workflows and who sends their emails. Hidden without YayMatik. */
export function ReferralWorkflowsDialog() {
  const data = window.yayLoyaltyAdmin?.yaymatik_referral;

  if (!data) return null;

  const lines = toReferralWorkflowLines(data);

  return (
    <WorkflowsDialog
      title={__('Improve referrals with YayMatik', 'yayloyalty')}
      description={__('Workflows that email advocates with your own timing and coupons.', 'yayloyalty')}
      items={[
        {
          title: __('Referral reward', 'yayloyalty'),
          icon: Gift,
          description: __(
            'When an advocate gets referral points, thank them with a coupon. It can send the referral reward email instead of YayLoyalty.',
            'yayloyalty',
          ),
          line: lines.reward,
        },
        {
          title: __('Your friend joined', 'yayloyalty'),
          icon: UserPlus,
          description: __(
            'When a referred friend signs up, tell the advocate they can get points once the friend’s first qualifying order is confirmed.',
            'yayloyalty',
          ),
          line: lines.friendJoined,
        },
      ]}
    />
  );
}
