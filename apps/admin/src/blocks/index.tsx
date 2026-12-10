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

for (const [name, icon] of Object.entries(BLOCKS)) {
  registerBlockType(name, { icon, edit: edit(name), save: () => null });
}
