import { CircleCheck, Coins, TicketPercent, UserRound } from 'lucide-react';
import { useFormContext, useWatch } from 'react-hook-form';

import { IS_PRO_BUILD } from '@/lib/is-pro-build';
import type { Design } from '@/lib/schema/design.schema';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { DesignTierSectionSwitch } from '@/pro';
import {
  VISIBILITY_MY_POINTS_DESCRIPTION,
  VISIBILITY_MY_POINTS_LABEL,
  VISIBILITY_MY_POINTS_SECTIONS_LABEL,
  VISIBILITY_MY_POINTS_WARNING,
  VISIBILITY_PRODUCT_MESSAGE_DESCRIPTION,
  VISIBILITY_PRODUCT_MESSAGE_LABEL,
  VISIBILITY_REDEEM_CART_LABEL,
  VISIBILITY_REDEEM_CHECKOUT_LABEL,
  VISIBILITY_REDEEM_DESCRIPTION,
  VISIBILITY_REDEEM_LABEL,
  VISIBILITY_REDEEM_WARNING,
  VISIBILITY_SECTION_CLAIM_LABEL,
  VISIBILITY_SECTION_EARN_LABEL,
  VISIBILITY_SECTION_HISTORY_LABEL,
  VISIBILITY_SECTION_REDEEM_LABEL,
  VISIBILITY_THANKYOU_MESSAGE_DESCRIPTION,
  VISIBILITY_THANKYOU_MESSAGE_LABEL,
} from './design-settings.copy';
import { VisibilityCheckbox, VisibilityRow, VisibilitySwitch } from './DesignVisibilitySwitchField';

type Visibility = Design['visibility'];

/** Which warnings the switches call for: no redeem card left on either page, or no My Points tab. */
export function storefrontSwitchWarnings(
  visibility: Pick<Visibility, 'show_redeem_cart' | 'show_redeem_checkout' | 'show_my_points'>,
) {
  return {
    redeem: !visibility.show_redeem_cart && !visibility.show_redeem_checkout,
    myPoints: !visibility.show_my_points,
  };
}

function SwitchWarning({ text }: { text: string }) {
  return (
    <Alert variant="warning">
      <AlertDescription>{text}</AlertDescription>
    </Alert>
  );
}

/** Design › Visibility after the launcher: product pages, the redeem card, the thank-you page and My Account. */
export function DesignStorefrontSwitches() {
  const { control } = useFormContext<Design>();
  const [showRedeemCart, showRedeemCheckout, showMyPoints] = useWatch({
    control,
    name: ['visibility.show_redeem_cart', 'visibility.show_redeem_checkout', 'visibility.show_my_points'],
  });
  const warnings = storefrontSwitchWarnings({
    show_redeem_cart: showRedeemCart,
    show_redeem_checkout: showRedeemCheckout,
    show_my_points: showMyPoints,
  });

  return (
    <>
      <VisibilityRow
        icon={Coins}
        title={VISIBILITY_PRODUCT_MESSAGE_LABEL()}
        description={VISIBILITY_PRODUCT_MESSAGE_DESCRIPTION()}
        htmlFor="design-visibility-show-product-message"
        control={<VisibilitySwitch name="show_product_message" />}
      />

      <VisibilityRow
        icon={TicketPercent}
        title={VISIBILITY_REDEEM_LABEL()}
        description={VISIBILITY_REDEEM_DESCRIPTION()}
        control={
          <div role="group" aria-label={VISIBILITY_REDEEM_LABEL()} className="flex flex-wrap gap-2">
            <VisibilityCheckbox name="show_redeem_cart" label={VISIBILITY_REDEEM_CART_LABEL()} chip />
            <VisibilityCheckbox name="show_redeem_checkout" label={VISIBILITY_REDEEM_CHECKOUT_LABEL()} chip />
          </div>
        }
      >
        {warnings.redeem && <SwitchWarning text={VISIBILITY_REDEEM_WARNING()} />}
      </VisibilityRow>

      <VisibilityRow
        icon={CircleCheck}
        title={VISIBILITY_THANKYOU_MESSAGE_LABEL()}
        description={VISIBILITY_THANKYOU_MESSAGE_DESCRIPTION()}
        htmlFor="design-visibility-show-thankyou-message"
        control={<VisibilitySwitch name="show_thankyou_message" />}
      />

      <VisibilityRow
        icon={UserRound}
        title={VISIBILITY_MY_POINTS_LABEL()}
        description={VISIBILITY_MY_POINTS_DESCRIPTION()}
        htmlFor="design-visibility-show-my-points"
        control={<VisibilitySwitch name="show_my_points" />}
      >
        {warnings.myPoints ? (
          <SwitchWarning text={VISIBILITY_MY_POINTS_WARNING()} />
        ) : (
          <div role="group" aria-labelledby="design-visibility-sections" className="flex flex-col gap-2">
            <span id="design-visibility-sections" className="text-muted-foreground text-xs font-medium">
              {VISIBILITY_MY_POINTS_SECTIONS_LABEL()}
            </span>
            <div className="flex flex-wrap gap-2">
              {IS_PRO_BUILD ? <DesignTierSectionSwitch /> : null}
              <VisibilityCheckbox name="show_section_earn" label={VISIBILITY_SECTION_EARN_LABEL()} chip />
              <VisibilityCheckbox name="show_section_redeem" label={VISIBILITY_SECTION_REDEEM_LABEL()} chip />
              <VisibilityCheckbox name="show_section_claim" label={VISIBILITY_SECTION_CLAIM_LABEL()} chip />
              <VisibilityCheckbox name="show_section_history" label={VISIBILITY_SECTION_HISTORY_LABEL()} chip />
            </div>
          </div>
        )}
      </VisibilityRow>
    </>
  );
}
