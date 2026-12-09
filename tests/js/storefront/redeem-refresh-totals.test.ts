// @vitest-environment jsdom
import { afterEach, beforeAll, describe, expect, test, vi } from 'vitest';

import script from '../../../assets/storefront/redeem.js?raw';

type Win = Window & { wp?: unknown; jQuery?: unknown };

/** A card whose ticked points row differs from what the server drew, so Update sends it. */
function card(extra = ''): HTMLButtonElement {
  document.body.innerHTML = `${extra}<div data-yl-redeem data-endpoint="/?wc-ajax=yayloyalty_redeem" data-nonce="n">
    <input type="checkbox" data-yl-flexible-toggle data-max="100">
    <button type="button" data-yl-update>Update</button>
  </div>`;
  (document.querySelector('[data-yl-flexible-toggle]') as HTMLInputElement).checked = true;

  return document.querySelector('[data-yl-update]') as HTMLButtonElement;
}

/** Clicks Update and waits for the answered card; the old button stays disabled unless the reply path threw. */
async function apply(button: HTMLButtonElement): Promise<void> {
  button.click();
  await vi.waitFor(() => expect(document.querySelector('[data-yl-answered]')).not.toBeNull());
  await new Promise((resolve) => setTimeout(resolve, 0));
}

const NEW_CART = { totals: { total_price: '900' } };

function cartStore(registered: boolean) {
  const receive = vi.fn();
  const data = {
    select: vi.fn((name: string) => (registered && name === 'wc/store/cart' ? {} : undefined)),
    dispatch: vi.fn(() => ({ receiveCartContents: receive })),
  };
  const apiFetch = vi.fn(async () => NEW_CART);
  (window as Win).wp = { data, apiFetch };

  return { data, receive, apiFetch };
}

describe('redeem.js refreshTotals @P-18', () => {
  beforeAll(() => {
    // eslint-disable-next-line no-new-func -- runs the plain storefront script as the page would.
    new Function(script)();
  });

  afterEach(() => {
    delete (window as Win).wp;
    delete (window as Win).jQuery;
    vi.unstubAllGlobals();
  });

  test.each([
    ['no wp.data', false],
    ['wp.data without the cart store', true],
  ])('a classic page with %s replaces the card and throws nothing', async (_label, hasData) => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => ({ json: async () => ({ success: true, data: { html: '<div data-yl-answered></div>' } }) })),
    );
    const store = hasData ? cartStore(false) : null;
    const button = card();

    await apply(button);

    expect(button.disabled).toBe(true);
    if (store) {
      expect(store.data.dispatch).not.toHaveBeenCalled();
    }
  });

  test('a placed card on the Cart or Checkout block hands the fetched cart to the store without its addresses', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => ({ json: async () => ({ success: true, data: { html: '<div data-yl-answered></div>' } }) })),
    );
    const { receive, apiFetch } = cartStore(true);
    const button = card();

    await apply(button);

    expect(button.disabled).toBe(true);
    expect(apiFetch).toHaveBeenCalledWith(expect.objectContaining({ path: '/wc/store/v1/cart', method: 'GET' }));
    expect(receive).toHaveBeenCalledWith(NEW_CART);
  });

  test('the classic checkout keeps its own refresh even where the cart store exists', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => ({ json: async () => ({ success: true, data: { html: '<div data-yl-answered></div>' } }) })),
    );
    const trigger = vi.fn();
    (window as Win).jQuery = () => ({ trigger });
    const { receive } = cartStore(true);

    await apply(card('<form class="checkout"></form>'));

    expect(trigger).toHaveBeenCalledWith('update_checkout');
    expect(receive).not.toHaveBeenCalled();
  });
});
