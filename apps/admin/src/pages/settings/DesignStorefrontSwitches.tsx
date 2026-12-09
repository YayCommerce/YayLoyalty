import { useFormContext, useWatch } from 'react-hook-form';

import { IS_PRO_BUILD } from '@/lib/is-pro-build';
import type { Design } from '@/lib/schema/design.schema';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { DesignTierSectionSwitch } from '@/pro';
import {
  VISIBILITY_GROUP_ACCOUNT,
  VISIBILITY_GROUP_CART,
  VISIBILITY_GROUP_PANEL,
  VISIBILITY_GROUP_PRODUCT,
  VISIBILITY_GROUP_THANKYOU,
  VISIBILITY_MY_POINTS_LABEL,
  VISIBILITY_MY_POINTS_WARNING,
  VISIBILITY_NEW_POINTS_NOTICE_DESCRIPTION,
  VISIBILITY_NEW_POINTS_NOTICE_LABEL,
  VISIBILITY_PRODUCT_MESSAGE_LABEL,
  VISIBILITY_REDEEM_CART_LABEL,
  VISIBILITY_REDEEM_CHECKOUT_LABEL,
  VISIBILITY_REDEEM_WARNING,
  VISIBILITY_SECTION_CLAIM_LABEL,
  VISIBILITY_SECTION_EARN_LABEL,
  VISIBILITY_SECTION_HISTORY_LABEL,
  VISIBILITY_SECTION_REDEEM_LABEL,
  VISIBILITY_THANKYOU_MESSAGE_LABEL,
} from './design-settings.copy';
import { VisibilityGroup, VisibilitySwitchField } from './DesignVisibilitySwitchField';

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

/** Design › Visibility after the launcher: its panel, product pages, cart and checkout, thank-you page and My Account. */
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
      <VisibilityGroup title={VISIBILITY_GROUP_PANEL()}>
        <VisibilitySwitchField
          name="show_new_points_notice"
          label={VISIBILITY_NEW_POINTS_NOTICE_LABEL()}
          description={VISIBILITY_NEW_POINTS_NOTICE_DESCRIPTION()}
        />
      </VisibilityGroup>

      <VisibilityGroup title={VISIBILITY_GROUP_PRODUCT()}>
        <VisibilitySwitchField name="show_product_message" label={VISIBILITY_PRODUCT_MESSAGE_LABEL()} />
      </VisibilityGroup>

      <VisibilityGroup title={VISIBILITY_GROUP_CART()}>
        <VisibilitySwitchField name="show_redeem_cart" label={VISIBILITY_REDEEM_CART_LABEL()} />
        <VisibilitySwitchField name="show_redeem_checkout" label={VISIBILITY_REDEEM_CHECKOUT_LABEL()} />
        {warnings.redeem && <SwitchWarning text={VISIBILITY_REDEEM_WARNING()} />}
      </VisibilityGroup>

      <VisibilityGroup title={VISIBILITY_GROUP_THANKYOU()}>
        <VisibilitySwitchField name="show_thankyou_message" label={VISIBILITY_THANKYOU_MESSAGE_LABEL()} />
      </VisibilityGroup>

      <VisibilityGroup title={VISIBILITY_GROUP_ACCOUNT()}>
        <VisibilitySwitchField name="show_my_points" label={VISIBILITY_MY_POINTS_LABEL()} />
        {warnings.myPoints && <SwitchWarning text={VISIBILITY_MY_POINTS_WARNING()} />}
        <div className="flex flex-col gap-4 ps-6">
          {IS_PRO_BUILD ? <DesignTierSectionSwitch disabled={!showMyPoints} /> : null}
          <VisibilitySwitchField
            name="show_section_earn"
            label={VISIBILITY_SECTION_EARN_LABEL()}
            disabled={!showMyPoints}
          />
          <VisibilitySwitchField
            name="show_section_redeem"
            label={VISIBILITY_SECTION_REDEEM_LABEL()}
            disabled={!showMyPoints}
          />
          <VisibilitySwitchField
            name="show_section_claim"
            label={VISIBILITY_SECTION_CLAIM_LABEL()}
            disabled={!showMyPoints}
          />
          <VisibilitySwitchField
            name="show_section_history"
            label={VISIBILITY_SECTION_HISTORY_LABEL()}
            disabled={!showMyPoints}
          />
        </div>
      </VisibilityGroup>
    </>
  );
}
