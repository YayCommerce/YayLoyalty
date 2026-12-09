/*
 * Editor side of the storefront blocks. Title and category come from their block.json
 * (includes/Engine/Storefront/blocks/), which PHP registers; the icon from blocks.icons; the preview is the server's own HTML.
 */
import React from 'react';
import { useBlockProps } from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';
import { pointsBalanceIcon, redeemCardIcon, waysToEarnIcon, waysToRedeemIcon } from './blocks.icons';

const BLOCKS: Record<string, React.ReactElement> = {
  'yayloyalty/points-balance': pointsBalanceIcon,
  'yayloyalty/ways-to-earn': waysToEarnIcon,
  'yayloyalty/ways-to-redeem': waysToRedeemIcon,
  'yayloyalty/redeem-card': redeemCardIcon,
};

/** The editor has no cart, so the card renders nothing there. */
const EMPTY: Record<string, () => string> = {
  'yayloyalty/redeem-card': () => __('Redeem card: shows on a page with a cart', 'yayloyalty'),
};

function preview(name: string) {
  return function Edit() {
    return (
      <div {...useBlockProps()}>
        <ServerSideRender
          block={name}
          EmptyResponsePlaceholder={
            EMPTY[name] ? ({ className }) => <div className={className}>{EMPTY[name]()}</div> : undefined
          }
        />
      </div>
    );
  };
}

for (const [name, icon] of Object.entries(BLOCKS)) {
  registerBlockType(name, { icon, edit: preview(name), save: () => null });
}
