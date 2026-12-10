// The editor's globals (wp.blocks, wp.blockEditor, wp.components, wp.serverSideRender), typed only as far as
// src/blocks/ uses them. vite.blocks.config.ts maps the imports to the globals.
declare module '@wordpress/blocks' {
  import type { ComponentType, ReactElement } from 'react';

  export type BlockAttributes = Record<string, string | boolean>;

  export interface BlockEditProps {
    attributes: BlockAttributes;
    setAttributes: (attributes: BlockAttributes) => void;
  }

  export function registerBlockType(
    name: string,
    settings: { icon: ReactElement; edit: ComponentType<BlockEditProps>; save: () => null },
  ): unknown;
}

declare module '@wordpress/block-editor' {
  import type { ComponentType, ReactNode } from 'react';

  export const InspectorControls: ComponentType<{ children: ReactNode }>;
  export function useBlockProps(): Record<string, unknown>;
}

declare module '@wordpress/components' {
  import type { ComponentType, ReactNode } from 'react';

  export const PanelBody: ComponentType<{ title: string; children: ReactNode }>;
  export const TextControl: ComponentType<{
    label: string;
    value: string;
    help?: string;
    disabled?: boolean;
    onChange: (value: string) => void;
    __nextHasNoMarginBottom?: boolean;
    __next40pxDefaultSize?: boolean;
  }>;
  export const ToggleControl: ComponentType<{
    label: string;
    checked: boolean;
    onChange: (value: boolean) => void;
    __nextHasNoMarginBottom?: boolean;
  }>;
}

declare module '@wordpress/server-side-render' {
  import type { ComponentType } from 'react';

  const ServerSideRender: ComponentType<{
    block: string;
    attributes: Record<string, string | boolean>;
    EmptyResponsePlaceholder?: ComponentType<{ className?: string }>;
  }>;
  export default ServerSideRender;
}

interface Window {
  /** Block name => option name => label, from Placements::register_blocks(). */
  yayloyaltyBlockOptions?: Record<string, Record<string, string>>;
}
