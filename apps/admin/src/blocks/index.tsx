/*
 * Editor side of the storefront blocks. Title and category come from their block.json
 * (includes/Engine/Storefront/blocks/), which PHP registers; the icon from blocks.icons; the preview is the server's own HTML.
 */
import React from 'react';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { registerBlockType, type BlockEditProps } from '@wordpress/blocks';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import {
  pointsBalanceIcon,
  redeemCardIcon,
  referralLinkIcon,
  tierProgressIcon,
  waysToEarnIcon,
  waysToRedeemIcon,
} from './blocks.icons';

const BLOCKS: Record<string, React.ReactElement> = {
  'yayloyalty/points-balance': pointsBalanceIcon,
  'yayloyalty/ways-to-earn': waysToEarnIcon,
  'yayloyalty/ways-to-redeem': waysToRedeemIcon,
  'yayloyalty/redeem-card': redeemCardIcon,
  'yayloyalty/referral-link': referralLinkIcon,
  'yayloyalty/tier-progress': tierProgressIcon,
};

/** What the preview says when the block renders nothing for the merchant: the editor has no cart, and they may have no link or tier. */
const EMPTY: Record<string, () => string> = {
  'yayloyalty/redeem-card': () => __('Redeem card: shows on a page with a cart', 'yayloyalty'),
  'yayloyalty/referral-link': () =>
    __('Referral link: shows to signed-in customers while the referral program is on', 'yayloyalty'),
  'yayloyalty/tier-progress': () => __('Tier progress: shows to signed-in customers who have a tier', 'yayloyalty'),
};

function edit(name: string) {
  return function Edit({ attributes, setAttributes }: BlockEditProps) {
    const options = Object.entries(window.yayloyaltyBlockOptions?.[name] ?? {});

    return (
      <>
        <InspectorControls>
          <PanelBody title={__('Settings', 'yayloyalty')}>
            {options.map(([option, label]) =>
              option === 'title' ? (
                <TextControl
                  key={option}
                  label={label}
                  value={String(attributes.title ?? '')}
                  help={__('Leave empty for the default title.', 'yayloyalty')}
                  disabled={attributes.show_title === false}
                  onChange={(value: string) => setAttributes({ title: value })}
                  __nextHasNoMarginBottom
                  __next40pxDefaultSize
                />
              ) : (
                <ToggleControl
                  key={option}
                  label={label}
                  checked={attributes[option] !== false}
                  onChange={(value: boolean) => setAttributes({ [option]: value })}
                  __nextHasNoMarginBottom
                />
              ),
            )}
          </PanelBody>
        </InspectorControls>
        <div {...useBlockProps()}>
          <ServerSideRender
            block={name}
            attributes={attributes}
            EmptyResponsePlaceholder={
              EMPTY[name] ? ({ className }) => <div className={className}>{EMPTY[name]()}</div> : undefined
            }
          />
        </div>
      </>
    );
  };
}

// PHP sends options only for the blocks this edition offers.
for (const [name, icon] of Object.entries(BLOCKS)) {
  if (window.yayloyaltyBlockOptions?.[name]) {
    registerBlockType(name, { icon, edit: edit(name), save: () => null });
  }
}
