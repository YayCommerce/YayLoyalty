// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';

import script from '../../../assets/admin/order-missing-points.js?raw';

const LIMIT = 'Points must be at most 999,999,999.';
const INVALID = 'Enter a whole number of points above 0.';

const apiFetch = vi.fn(() => new Promise(() => {}));
const error = () => document.querySelector<HTMLElement>('.yayloyalty-missing-points__error')!;

function grant(points: string) {
  document.querySelector<HTMLInputElement>('#yayloyalty-grant-points')!.value = points;
  document.querySelector<HTMLButtonElement>('.yayloyalty-missing-points__grant')!.click();
}

beforeEach(() => {
  apiFetch.mockClear();
  document.body.innerHTML = `<div class="yayloyalty-missing-points" data-order-id="7">
    <input type="number" id="yayloyalty-grant-points">
    <input type="text" id="yayloyalty-grant-note">
    <input type="checkbox" id="yayloyalty-grant-notify">
    <p class="yayloyalty-missing-points__error" hidden></p>
    <button type="button" class="yayloyalty-missing-points__grant"></button>
  </div>`;
  Object.assign(window, {
    wp: { apiFetch },
    yayloyaltyMissingPoints: { maxPoints: 999999999, i18n: { invalid: INVALID, limit: LIMIT } },
  });
  new Function(script)();
});

describe('the points granted from an order @P-46', () => {
  it.each([
    ['1000000000', LIMIT],
    ['15000000000000000000', LIMIT],
    ['0', INVALID],
  ])('%s is stopped in the box: %s', (points, message) => {
    grant(points);

    expect(error().hidden).toBe(false);
    expect(error().textContent).toBe(message);
    expect(apiFetch).not.toHaveBeenCalled();
  });

  it('nine digits are sent', () => {
    grant('999999999');

    expect(error().hidden).toBe(true);
    expect(apiFetch).toHaveBeenCalledWith(expect.objectContaining({ data: expect.objectContaining({ points: 999999999 }) }));
  });
});
