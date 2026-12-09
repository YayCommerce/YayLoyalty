// @vitest-environment jsdom
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { FormProvider, useForm } from 'react-hook-form';
import { afterEach, beforeAll, describe, expect, test, vi } from 'vitest';

import { DesignDefaults } from './design-storefront-switches.fixture';

vi.mock('@/pro', () => ({ DesignTierSectionSwitch: () => null }));
vi.mock('@/pro/tiers/tiers.queries', () => ({ useTiersEnabled: vi.fn() }));

import type { Design } from '@/lib/schema/design.schema';
import { useTiersEnabled } from '@/pro/tiers/tiers.queries';
import { DesignTierSectionSwitch } from '@/pro/design/DesignTierSectionSwitch';
import { VISIBILITY_MY_POINTS_WARNING, VISIBILITY_REDEEM_WARNING } from '@/pages/settings/design-settings.copy';
import { DesignStorefrontSwitches, storefrontSwitchWarnings } from '@/pages/settings/DesignStorefrontSwitches';

let root: Root | null = null;

function Form({ visibility, children }: { visibility: Partial<Design['visibility']>; children: React.ReactNode }) {
  const form = useForm<Design>({
    defaultValues: { ...DesignDefaults, visibility: { ...DesignDefaults.visibility, ...visibility } },
  });

  return <FormProvider {...form}>{children}</FormProvider>;
}

function render(node: React.ReactElement): HTMLElement {
  const container = document.createElement('div');
  document.body.append(container);
  root = createRoot(container);
  act(() => root?.render(node));

  return container;
}

function switchFor(container: HTMLElement, name: string): HTMLButtonElement {
  return container.querySelector(`#design-visibility-${name.replaceAll('_', '-')}`) as HTMLButtonElement;
}

describe('Design › Visibility storefront switches @P-18', () => {
  beforeAll(() => {
    (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  });

  afterEach(() => {
    act(() => root?.unmount());
    root = null;
    document.body.innerHTML = '';
  });

  test('the redeem warning needs both cards off, the My Points warning the tab off', () => {
    expect(storefrontSwitchWarnings({ show_redeem_cart: false, show_redeem_checkout: false, show_my_points: true })).toEqual({
      redeem: true,
      myPoints: false,
    });
    expect(storefrontSwitchWarnings({ show_redeem_cart: true, show_redeem_checkout: false, show_my_points: false })).toEqual({
      redeem: false,
      myPoints: true,
    });
  });

  test('all on: no warning and the section checkboxes show', () => {
    const container = render(
      <Form visibility={{}}>
        <DesignStorefrontSwitches />
      </Form>,
    );

    expect(container.textContent).not.toContain(VISIBILITY_REDEEM_WARNING());
    expect(container.textContent).not.toContain(VISIBILITY_MY_POINTS_WARNING());
    expect(switchFor(container, 'show_section_earn').getAttribute('aria-checked')).toBe('true');
  });

  test('both cards off and the tab off show both warnings and hide the sections, keeping their values', () => {
    const container = render(
      <Form visibility={{ show_redeem_cart: false, show_redeem_checkout: false, show_my_points: false, show_section_claim: false }}>
        <DesignStorefrontSwitches />
      </Form>,
    );

    expect(container.textContent).toContain(VISIBILITY_REDEEM_WARNING());
    expect(container.textContent).toContain(VISIBILITY_MY_POINTS_WARNING());
    expect(switchFor(container, 'show_section_earn')).toBeNull();

    act(() => switchFor(container, 'show_my_points').click());

    expect(container.textContent).not.toContain(VISIBILITY_MY_POINTS_WARNING());
    expect(switchFor(container, 'show_section_earn').getAttribute('aria-checked')).toBe('true');
    expect(switchFor(container, 'show_section_claim').getAttribute('aria-checked')).toBe('false');
  });

  test('turning a card back on takes its warning away', () => {
    const container = render(
      <Form visibility={{ show_redeem_cart: false, show_redeem_checkout: false }}>
        <DesignStorefrontSwitches />
      </Form>,
    );

    act(() => switchFor(container, 'show_redeem_cart').click());

    expect(container.textContent).not.toContain(VISIBILITY_REDEEM_WARNING());
  });

  test.each([
    [true, true],
    [false, false],
  ])('the Your tier checkbox shows only with tiers on (tiers on: %s)', (tiersOn, shown) => {
    vi.mocked(useTiersEnabled).mockReturnValue(tiersOn);
    const container = render(
      <Form visibility={{}}>
        <DesignTierSectionSwitch />
      </Form>,
    );

    expect(Boolean(switchFor(container, 'show_section_tier'))).toBe(shown);
  });
});
