// @vitest-environment jsdom
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, test, vi } from 'vitest';

import script from '../../../assets/storefront/redeem.js?raw';

type Win = Window & { wp?: unknown; jQuery?: unknown; yayloyaltyRedeemTransport?: unknown };
type Card = { html: string; version: string };

const APPLY = '/?wc-ajax=yayloyalty_redeem';
const REFRESH = '/?wc-ajax=yayloyalty_redeem_cards';

/** A card with the points field; `mark` tells one answer's card from another's. */
const card = (mark = 'page') => `<div data-yl-redeem data-mark="${mark}" data-endpoint="${APPLY}" data-nonce="apply-nonce">
  <input type="checkbox" data-yl-flexible-toggle checked>
  <input type="number" data-yl-points min="100" max="1000" step="100" value="100">
  <button type="button" data-yl-update>Update</button>
</div>`;

const placed = (title: string, version: string, html = card()) =>
  `<div data-yl-redeem-placed data-options='{"title":"${title}"}' data-version="${version}" data-refresh-endpoint="${REFRESH}" data-refresh-nonce="refresh-nonce">${html}</div>`;

const wrappers = () => Array.from(document.querySelectorAll<HTMLElement>('[data-yl-redeem-placed]'));
const mark = (root: Element) => root.querySelector('[data-yl-redeem]')?.getAttribute('data-mark');
const points = (root: Element) => root.querySelector('[data-yl-points]') as HTMLInputElement;

/** The requests sent to one endpoint, as their bodies. */
const fetched = vi.fn();
const sent = (url: string) => fetched.mock.calls.filter(([to]) => to === url).map(([, init]) => init.body as URLSearchParams);

const reply = (data: unknown, success = true) => Promise.resolve({ json: async () => ({ success, data }) });
const answers = (cards: Card[], applied: Card = { html: card('applied'), version: 'applied' }) =>
  fetched.mockImplementation((url: string) => reply(url === REFRESH ? { cards } : applied));

const trigger = vi.fn();
let cartEvents: Record<string, () => void> = {};
let notifyStores: () => void = () => {};
let cart: Record<string, unknown> | null = null;
let isLoaded = false;

const fire = (name: string) => cartEvents[name]();
const settle = () => vi.advanceTimersByTimeAsync(1000);

/** Types 300 points in the card and clicks its Update. */
function apply(root: Element): void {
  points(root).value = '300';
  (root.querySelector('[data-yl-update]') as HTMLButtonElement).click();
}

describe('redeem.js placed cards @P-19', () => {
  beforeAll(() => {
    (window as Win).jQuery = () => ({
      on: (names: string, handler: () => void) => {
        cartEvents = Object.fromEntries(names.split(' ').map((name) => [name, handler]));
      },
      trigger,
    });
    (window as Win).wp = {
      data: {
        subscribe: (listener: () => void) => {
          notifyStores = listener;
        },
        select: (name: string) =>
          cart && name === 'wc/store/cart'
            ? { getCartData: () => cart, hasFinishedResolution: () => isLoaded }
            : undefined,
      },
    };
    // eslint-disable-next-line no-new-func -- runs the plain storefront script as the page would.
    new Function(script)();
  });

  afterAll(() => {
    delete (window as Win).wp;
    delete (window as Win).jQuery;
  });

  beforeEach(() => {
    vi.useFakeTimers();
    vi.stubGlobal('fetch', fetched);
    fetched.mockReset();
    trigger.mockReset();
  });

  afterEach(async () => {
    await settle();
    vi.useRealTimers();
    vi.unstubAllGlobals();
    delete (window as Win).yayloyaltyRedeemTransport;
    document.body.innerHTML = '';
  });

  test.each(['updated_checkout', 'updated_cart_totals', 'wc_cart_emptied', 'added_to_cart', 'removed_from_cart'])(
    '%s asks once for every placed card, with its options and the nonce',
    async (name) => {
      document.body.innerHTML = placed('A', 'v1') + placed('B', 'v1');
      answers([]);

      fire(name);
      fire(name);
      await settle();

      expect(sent(REFRESH)).toHaveLength(1);
      expect(sent(REFRESH)[0].getAll('cards[]')).toEqual(['{"title":"A"}', '{"title":"B"}']);
      expect(sent(REFRESH)[0].get('security')).toBe('refresh-nonce');
    },
  );

  test.each([
    ['wc-blocks_added_to_cart', () => document.body],
    ['wc-blocks_removed_from_cart', () => document.body],
    ['wc-blocks_store_sync_required', () => window],
  ])("WooCommerce's block event %s refreshes", async (name, target) => {
    document.body.innerHTML = placed('A', 'v1');
    answers([]);

    target().dispatchEvent(new CustomEvent(name));
    await settle();

    expect(sent(REFRESH)).toHaveLength(1);
  });

  test('a page without a placed card sends nothing', async () => {
    document.body.innerHTML = card();
    answers([]);

    fire('updated_checkout');
    await settle();

    expect(fetched).not.toHaveBeenCalled();
  });

  test('the same version keeps the typed points, a new one redraws the card, and nothing more is sent', async () => {
    document.body.innerHTML = `<form class="checkout"></form>${placed('A', 'v1')}${placed('B', 'v1')}`;
    wrappers().forEach((wrapper) => (points(wrapper).value = '700'));
    answers([
      { html: card('new'), version: 'v1' },
      { html: card('new'), version: 'v2' },
    ]);

    fire('updated_cart_totals');
    await settle();

    const [same, changed] = wrappers();
    expect(mark(same)).toBe('page');
    expect(points(same).value).toBe('700');
    expect(mark(changed)).toBe('new');
    expect(changed.getAttribute('data-version')).toBe('v2');
    expect(fetched).toHaveBeenCalledTimes(1);
    expect(trigger).not.toHaveBeenCalled();
  });

  test('a card that emptied comes back', async () => {
    document.body.innerHTML = placed('A', 'v1');
    answers([{ html: '', version: 'empty' }]);
    fire('wc_cart_emptied');
    await settle();

    expect(wrappers()[0].innerHTML).toBe('');

    answers([{ html: card('back'), version: 'v1' }]);
    fire('added_to_cart');
    await settle();

    expect(mark(wrappers()[0])).toBe('back');
  });

  test('cards past the ones answered are left alone', async () => {
    document.body.innerHTML = placed('A', 'v1') + placed('B', 'v1');
    answers([{ html: card('new'), version: 'v2' }]);

    fire('updated_cart_totals');
    await settle();

    expect(wrappers().map(mark)).toEqual(['new', 'page']);
  });

  test('an older answer is dropped, whether a newer refresh or an apply overtook it', async () => {
    const pending: Array<(cards: Card[]) => void> = [];
    document.body.innerHTML = placed('A', 'v1') + placed('B', 'v1');
    fetched.mockImplementation((url: string) =>
      url === APPLY
        ? new Promise(() => {})
        : new Promise((resolve) => {
            pending.push((cards) => resolve({ json: async () => ({ success: true, data: { cards } }) }));
          }),
    );
    const answerOf = (name: string) => [
      { html: card(name), version: name },
      { html: card(name), version: name },
    ];

    fire('updated_checkout');
    await settle();
    fire('updated_checkout');
    await settle();
    pending[1](answerOf('second'));
    await settle();
    pending[0](answerOf('first'));
    await settle();

    expect(wrappers().map(mark)).toEqual(['second', 'second']);

    fire('updated_checkout');
    await settle();
    apply(wrappers()[0]);
    pending[2](answerOf('third'));
    await settle();

    expect(wrappers().map(mark)).toEqual(['second', 'second']);
  });

  test.each([
    ['a refused one', () => reply(null, false)],
    ['a bad nonce', () => Promise.resolve({ json: async () => -1 })],
    ['a lost one', () => Promise.reject(new Error('offline'))],
  ])('%s changes nothing', async (_label, answer) => {
    document.body.innerHTML = placed('A', 'v1');
    await settle();
    const before = document.body.innerHTML;
    fetched.mockImplementation(answer);

    fire('updated_checkout');
    await settle();

    expect(fetched).toHaveBeenCalledTimes(1);
    expect(document.body.innerHTML).toBe(before);
  });

  test('a busy card is skipped, then caught up once its apply fails', async () => {
    let refuse = () => {};
    document.body.innerHTML = placed('A', 'v1');
    const fresh = reply({ cards: [{ html: card('new'), version: 'v2' }] });
    fetched.mockImplementation((url: string) =>
      url === REFRESH
        ? fresh
        : new Promise((resolve) => {
            refuse = () => resolve({ json: async () => ({ success: false }) });
          }),
    );

    apply(wrappers()[0]);
    fire('updated_checkout');
    await settle();

    expect(sent(REFRESH)).toHaveLength(1);
    expect(mark(wrappers()[0])).toBe('page');

    refuse();
    await settle();

    expect(sent(REFRESH)).toHaveLength(2);
    expect(mark(wrappers()[0])).toBe('new');
  });

  test("a placed card's apply sends its options, then refreshes the others", async () => {
    document.body.innerHTML = placed('A', 'v1') + placed('B', 'v1');
    answers([
      { html: card('refreshed'), version: 'applied' },
      { html: card('refreshed'), version: 'v2' },
    ]);

    apply(wrappers()[0]);
    await settle();

    expect(sent(APPLY)).toHaveLength(1);
    expect(sent(APPLY)[0].get('options')).toBe('{"title":"A"}');
    expect(sent(APPLY)[0].get('points')).toBe('300');
    expect(sent(REFRESH)).toHaveLength(1);
    expect(wrappers().map(mark)).toEqual(['applied', 'refreshed']);
    expect(wrappers()[0].getAttribute('data-version')).toBe('applied');
  });

  test("a built-in card's apply sends no options and refreshes the placed ones", async () => {
    document.body.innerHTML = `<div id="built-in">${card()}</div>${placed('A', 'v1')}`;
    answers([{ html: card('refreshed'), version: 'v2' }]);

    apply(document.querySelector('#built-in') as Element);
    await settle();

    expect(sent(APPLY)[0].has('options')).toBe(false);
    expect(mark(document.querySelector('#built-in') as Element)).toBe('applied');
    expect(mark(wrappers()[0])).toBe('refreshed');
  });

  test("a block card's apply refreshes the placed ones", async () => {
    (window as Win).yayloyaltyRedeemTransport = vi.fn(async () => ({}));
    document.body.innerHTML = `<div data-yl-redeem-blocks>${card()}</div>${placed('A', 'v1')}`;
    answers([{ html: card('refreshed'), version: 'v2' }]);

    apply(document.querySelector('[data-yl-redeem-blocks]') as Element);
    await settle();

    expect(sent(APPLY)).toHaveLength(0);
    expect(mark(wrappers()[0])).toBe('refreshed');
  });

  test('a removed-reward notice survives a refresh until the shopper applies', async () => {
    document.body.innerHTML = placed(
      'A',
      'v1',
      '<div data-yl-redeem><div data-yl-alert>Gone</div><div data-yl-list></div></div>',
    );
    await settle();
    answers([{ html: '<div data-yl-redeem><div><div data-yl-list></div></div></div>', version: 'v2' }]);

    fire('updated_checkout');
    await settle();

    expect(wrappers()[0].getAttribute('data-version')).toBe('v2');
    expect(wrappers()[0].querySelector('[data-yl-alert]')?.textContent).toBe('Gone');

    document.body.innerHTML = placed('A', 'v1');
    apply(wrappers()[0]);
    await settle();

    expect(wrappers()[0].querySelector('[data-yl-alert]')).toBeNull();
  });

  test("the block cart's change refreshes; its first load and a typed address don't", async () => {
    const contents = { itemsCount: 1, coupons: [], totals: { total_price: '2000' }, extensions: {} };
    document.body.innerHTML = placed('A', 'v1');
    answers([]);
    const notify = async (next: Record<string, unknown> | null) => {
      cart = next;
      notifyStores();
      await settle();
    };

    await notify(null);
    await notify({ ...contents, itemsCount: 0 });
    isLoaded = true;
    await notify(contents);
    await notify({ ...contents, shippingAddress: { city: 'Hue' } });

    expect(fetched).not.toHaveBeenCalled();

    await notify({ ...contents, totals: { total_price: '1900' } });

    expect(sent(REFRESH)).toHaveLength(1);
  });
});
