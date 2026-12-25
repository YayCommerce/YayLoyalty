// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { toast } = vi.hoisted(() => ({ toast: { error: vi.fn(), dismiss: vi.fn() } }));
vi.mock('sonner', () => ({ toast }));

type Sent = { method: string; nonce: string | null; body: string };

const JSON_TYPE = { headers: { 'Content-Type': 'application/json' } };
const HTML = '<!DOCTYPE html><h1>Forbidden</h1>';
const SAVE_MESSAGE = 'Session expired. Log in, then save again. Nothing was lost.';

/** The nonce the server accepts, or null when the merchant is logged out. */
let valid: string | null;
let sent: Sent[];
let renewals: number;
/** What an accepted request gets back. */
let answer: () => Response;
const connectNow = vi.fn();
const isRenewal = (request: Request) => request.url.includes('admin-ajax.php');

let api: typeof import('@/lib/api/api');
let session: typeof import('@/lib/api/session');

beforeEach(async () => {
  valid = 'fresh';
  sent = [];
  renewals = 0;
  answer = () => new Response('{"saved":true}', JSON_TYPE);
  toast.error.mockReset();
  toast.dismiss.mockReset();
  connectNow.mockReset();

  vi.stubGlobal('yayLoyaltyMeta', {
    wpMeta: {
      restRoot: 'https://shop.test/wp-json/',
      restBase: 'yayloyalty/v1',
      restNonce: 'old',
      ajaxUrl: 'https://shop.test/wp-admin/admin-ajax.php',
      loginUrl: 'https://shop.test/wp-login.php',
    },
  });
  vi.stubGlobal('wp', { heartbeat: { connectNow } });
  vi.stubGlobal('fetch', async (input: Request) => {
    if (isRenewal(input)) {
      renewals++;
      return new Response(valid ?? '0', { status: valid ? 200 : 400 });
    }

    const nonce = input.headers.get('X-WP-Nonce');
    sent.push({ method: input.method, nonce, body: await input.text() });

    return nonce === valid
      ? answer()
      : new Response('{"code":"rest_cookie_invalid_nonce","message":"Cookie check failed"}', {
          status: 403,
          ...JSON_TYPE,
        });
  });

  vi.resetModules();
  api = await import('@/lib/api/api');
  session = await import('@/lib/api/session');
});

const save = () => api.api.post('settings', { json: { name: 'Star' } }).json();
const failure = (request: Promise<unknown>) => request.then(() => null, (error: unknown) => error);

describe('an expired nonce while logged in @P-41', () => {
  it('is renewed and the same body is sent again once', async () => {
    expect(await save()).toEqual({ saved: true });

    expect(sent).toEqual([
      { method: 'POST', nonce: 'old', body: '{"name":"Star"}' },
      { method: 'POST', nonce: 'fresh', body: '{"name":"Star"}' },
    ]);
    expect(toast.error).not.toHaveBeenCalled();
  });

  it('is renewed once for requests that fail together', async () => {
    await Promise.all([save(), save(), api.api.get('customers').json()]);

    expect(renewals).toBe(1);
    expect(sent).toHaveLength(6);
  });

  it('is replaced by the nonce an answer carries', async () => {
    answer = () => new Response('{}', { headers: { 'X-WP-Nonce': 'newer' } });
    await save();
    valid = 'newer';
    await save();

    expect(renewals).toBe(1);
    expect(sent.at(-1)?.nonce).toBe('newer');
  });

  it('is not sent a third time when the new nonce is refused too', async () => {
    const renewed = vi.mocked(fetch);
    vi.stubGlobal('fetch', async (input: Request) => {
      if (isRenewal(input)) valid = 'fresh';
      const response = await renewed(input);
      valid = 'never';
      return response;
    });

    expect(await failure(save())).toBeInstanceOf(session.SessionExpiredError);
    expect(sent).toHaveLength(2);
  });
});

describe('the background renewal @P-41', () => {
  it('takes the nonce a heartbeat brings, so a page left open saves at once', async () => {
    let onTick: (event: unknown, data: unknown) => void = () => {};
    vi.stubGlobal('jQuery', () => ({ on: (_events: string, handler: typeof onTick) => (onTick = handler) }));
    const { watchSession } = await import('@/lib/api/session-notice');
    watchSession();

    onTick({}, { rest_nonce: 'fresh' });
    onTick({}, { 'wp-auth-check': true });
    await save();

    expect(sent.map(({ nonce }) => nonce)).toEqual(['fresh']);
    expect(renewals).toBe(0);
  });

  it('accepts a good nonce that came through a redirect', async () => {
    const answered = vi.mocked(fetch);
    vi.stubGlobal('fetch', async (input: Request) => {
      const response = await answered(input);
      return isRenewal(input) ? Object.defineProperty(response, 'redirected', { value: true }) : response;
    });

    expect(await save()).toEqual({ saved: true });
  });

  it('says the request was blocked when a firewall answers instead', async () => {
    const answered = vi.mocked(fetch);
    vi.stubGlobal('fetch', async (input: Request) =>
      isRenewal(input) ? new Response(HTML, { status: 403 }) : answered(input),
    );

    expect(await failure(save())).toBeInstanceOf(session.BlockedRequestError);
    expect(connectNow).not.toHaveBeenCalled();
  });

  it('gives up on a second send that gets no answer', async () => {
    vi.useFakeTimers();
    try {
      const answered = vi.mocked(fetch);
      vi.stubGlobal('fetch', async (input: Request) =>
        input.headers.get('X-WP-Nonce') === 'fresh' ? new Promise<Response>(() => {}) : answered(input),
      );
      const error = failure(save());
      await vi.advanceTimersByTimeAsync(session.TIMEOUT + 1);

      expect(await Promise.race([error, 'still waiting'])).toMatchObject({ name: 'TimeoutError' });
    } finally {
      vi.useRealTimers();
    }
  });
});

describe('a refusal that is not about the session @P-41', () => {
  beforeEach(() => {
    valid = 'old';
  });

  it('shows a missing capability once', async () => {
    answer = () =>
      new Response('{"code":"yayloyalty_forbidden","message":"Not allowed."}', { status: 403, ...JSON_TYPE });

    await api.toastApiError(await failure(save()), 'Could not save.');

    expect(toast.error.mock.calls).toEqual([['Not allowed.']]);
  });

  it('keeps the message of a 401 while the merchant is logged in, and is not sent again', async () => {
    answer = () => new Response('{"code":"unauthorized","message":"Not yours."}', { status: 401, ...JSON_TYPE });

    await api.toastApiError(await failure(save()), 'Could not save.');

    expect(toast.error.mock.calls).toEqual([['Not yours.']]);
    expect(sent).toHaveLength(1);
  });
});

describe('a server that is busy @P-41', () => {
  it('still gets its usual retry after the nonce was renewed', async () => {
    let busy = true;
    answer = () => {
      const response = busy ? new Response('{}', { status: 503, ...JSON_TYPE }) : new Response('{"saved":true}', JSON_TYPE);
      busy = false;
      return response;
    };

    expect(await api.api.put('rewards/1', { json: { name: 'Star' } }).json()).toEqual({ saved: true });
    expect(sent.at(-1)).toEqual({ method: 'PUT', nonce: 'fresh', body: '{"name":"Star"}' });
  });

  it('gets another try after an HTML "too many requests" page, which is not a block', async () => {
    valid = 'old';
    let busy = true;
    answer = () => {
      const response = busy ? new Response(HTML, { status: 429 }) : new Response('{}', JSON_TYPE);
      busy = false;
      return response;
    };

    expect(await api.api.get('customers').json()).toEqual({});
  });
});

describe('a logged-out session @P-41', () => {
  beforeEach(() => {
    valid = null;
  });

  it('is recognised when a plugin redirects admin-ajax.php to a page', async () => {
    const answered = vi.mocked(fetch);
    vi.stubGlobal('fetch', async (input: Request) =>
      isRenewal(input)
        ? Object.defineProperty(new Response(HTML), 'redirected', { value: true })
        : answered(input),
    );

    expect(await failure(save())).toBeInstanceOf(session.SessionExpiredError);
  });

  it('opens the login popup and shows one lasting message for many saves', async () => {
    const errors = await Promise.all([failure(save()), failure(save())]);
    for (const error of errors) await api.toastApiError(error, 'Could not save.');

    expect(new Set(toast.error.mock.calls.map(([message, options]) => `${options.id}:${message}`)).size).toBe(1);
    expect(toast.error.mock.calls[0]).toMatchObject([SAVE_MESSAGE, { duration: Infinity }]);
    expect(connectNow).toHaveBeenCalled();
  });

  it('says nothing by itself for a read, whose screen shows the message', async () => {
    const list = await failure(api.api.get('customers').json());
    const preview = await failure(api.api.post('design/preview', { json: {}, context: session.READ_ONLY }).json());

    for (const error of [list, preview]) {
      expect(error).toMatchObject({ message: 'Session expired. Log in, then try again.' });
    }
    expect(sent).toHaveLength(2);
    expect(toast.error).not.toHaveBeenCalled();
    expect(connectNow).not.toHaveBeenCalled();
  });

  it('is recognised when a plugin closes the REST API to visitors with a 401', async () => {
    const answered = vi.mocked(fetch);
    vi.stubGlobal('fetch', async (input: Request) =>
      isRenewal(input)
        ? answered(input)
        : new Response('{"code":"rest_not_logged_in","message":"You are not logged in."}', { status: 401, ...JSON_TYPE }),
    );

    expect(await failure(save())).toBeInstanceOf(session.SessionExpiredError);
    expect(connectNow).toHaveBeenCalled();
    expect(await failure(api.api.get('customers').json())).toMatchObject({ isSave: false });
  });

  it("keeps the save's message over a list's, until it is closed", async () => {
    const list = await failure(api.api.get('customers').json());
    await failure(save());

    await api.toastApiError(list, 'Could not load.');
    expect(toast.error.mock.calls.map(([message]) => message)).toEqual([SAVE_MESSAGE]);

    toast.error.mock.calls[0][1].onDismiss();
    await api.toastApiError(list, 'Could not load.');
    expect(toast.error.mock.lastCall?.[0]).toBe('Session expired. Log in, then try again.');
  });

  it('keeps the message through reads and clears it once a save works', async () => {
    await failure(save());
    valid = 'fresh';

    await api.api.get('customers').json();
    expect(toast.dismiss).not.toHaveBeenCalled();

    await save();
    expect(toast.dismiss).toHaveBeenCalledTimes(1);
  });
});

describe('an answer that is not JSON @P-41', () => {
  beforeEach(() => {
    valid = 'old';
  });

  const messageOf = async (request: Promise<unknown>) => api.getApiErrorMessage(await failure(request), 'Could not save.');

  it('says a refused request was blocked', async () => {
    answer = () => new Response(HTML, { status: 403 });

    expect(await messageOf(save())).toBe(
      'Your host or a security plugin blocked this request. Try again, or ask them to allow it.',
    );
  });

  it('never says a success was blocked, since it may have been saved', async () => {
    answer = () => new Response(`<b>Notice</b>{"saved":true}`, JSON_TYPE);

    expect(await messageOf(save())).toBe(
      "The server's answer could not be read. Check whether your change was saved.",
    );
    expect(await messageOf(api.api.get('customers').json())).toBe("The server's answer could not be read. Try again.");
    expect(sent).toHaveLength(2);
  });

  it('keeps the usual message for a crash and the status of a missing page', async () => {
    answer = () => new Response(HTML, { status: 500 });
    expect(await messageOf(save())).toBe('Could not save.');

    answer = () => new Response(HTML, { status: 404 });
    expect(api.isNotFoundError(await failure(save()))).toBe(true);
  });

  it('accepts an empty success', async () => {
    answer = () => new Response(null, { status: 204 });

    expect(await failure(save())).toBeNull();
  });
});
