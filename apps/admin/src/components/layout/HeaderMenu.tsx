import { ComponentProps } from 'react';
import { Coins, Crown, Gift, Megaphone, UserPlus, Wrench } from 'lucide-react';
import { NavLink } from 'react-router';
import { __ } from '@wordpress/i18n';

import { Can, CAP, Capability } from '@/lib/access';
import { IS_PRO_BUILD } from '@/lib/is-pro-build';
import { cn } from '@/lib/utils';
import { HeaderNavMenuItem, HeaderNavMenuList } from '@/components/ui/navmenu-header';
import DashboardIcon from '@/components/icons/DashboardIcon';
import SettingsIcon from '@/components/icons/SettingsIcon';
import { ReferralApprovalsBadge } from '@/pro';

export function HeaderMenu() {
  return (
    <HeaderNavMenuList className="*:data-[slot=header-navigation-menu-indicator]:bg-primary min-w-0 scrollbar-none overflow-x-auto">
      <CustomMenuItem asChild key="dashboard" cap={CAP.VIEW}>
        <NavLink to="/dashboard">
          <DashboardIcon className="stroke-2" />
          <span>{__('Dashboard', 'yayloyalty')}</span>
        </NavLink>
      </CustomMenuItem>
      <CustomMenuItem asChild key="customers" cap={CAP.VIEW}>
        <NavLink to="/customers">
          <Coins className="stroke-2" />
          <span>{__('Customers', 'yayloyalty')}</span>
        </NavLink>
      </CustomMenuItem>
      <CustomMenuItem asChild key="campaigns" cap={CAP.MANAGE_CAMPAIGNS}>
        <NavLink to="/campaigns">
          <Megaphone className="stroke-2" />
          <span>{__('Campaigns', 'yayloyalty')}</span>
        </NavLink>
      </CustomMenuItem>
      <CustomMenuItem asChild key="rewards" cap={CAP.MANAGE_REWARDS}>
        <NavLink to="/rewards">
          <Gift className="stroke-2" />
          <span>{__('Rewards', 'yayloyalty')}</span>
        </NavLink>
      </CustomMenuItem>
      {IS_PRO_BUILD ? (
        <CustomMenuItem asChild key="tiers" cap={CAP.MANAGE_TIERS}>
          <NavLink to="/tiers">
            <Crown className="stroke-2" />
            <span>{__('Tiers', 'yayloyalty')}</span>
          </NavLink>
        </CustomMenuItem>
      ) : null}
      {IS_PRO_BUILD ? (
        <CustomMenuItem asChild key="referral" cap={CAP.VIEW}>
          <NavLink to="/referral">
            <UserPlus className="stroke-2" />
            <span>{__('Referral', 'yayloyalty')}</span>
            <ReferralApprovalsBadge />
          </NavLink>
        </CustomMenuItem>
      ) : null}
      <CustomMenuItem asChild key="tools" cap={CAP.RUN_TOOLS}>
        <NavLink to="/tools">
          <Wrench className="stroke-2" />
          <span>{__('Tools', 'yayloyalty')}</span>
        </NavLink>
      </CustomMenuItem>
      <CustomMenuItem asChild key="settings" cap={CAP.VIEW}>
        <NavLink to="/settings">
          <SettingsIcon className="stroke-2" />
          <span>{__('Settings', 'yayloyalty')}</span>
        </NavLink>
      </CustomMenuItem>
    </HeaderNavMenuList>
  );
}

/**
 * Hidden from users without `cap`. router.tsx applies the same cap to the route,
 * so a pasted hash lands on the 404 page.
 */
function CustomMenuItem({ cap, className, ...props }: ComponentProps<typeof HeaderNavMenuItem> & { cap: Capability }) {
  return (
    <Can cap={cap}>
      <HeaderNavMenuItem
        className={cn(
          'shrink-0 flex-col px-2.5 text-xs @max-2xl/header:*:[span]:hidden *:[svg]:size-4',
          '@2xl/header:px-3 @2xl/header:pt-2 @2xl/header:*:[svg]:size-3.5',
          '@5xl/header:flex-row @5xl/header:px-5 @5xl/header:pt-0 @5xl/header:text-sm @5xl/header:*:[svg]:size-4',
          'aria-[current=page]:text-primary',
          className,
        )}
        {...props}
      />
    </Can>
  );
}
