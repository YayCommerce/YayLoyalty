import ky, { HTTPError, Options, ResponsePromise } from 'ky';
import { toast } from 'sonner';

import { FORBIDDEN_ERROR_CODES } from '@/lib/access';
import {
  adoptNonce,
  BlockedRequestError,
  currentNonce,
  ReadableApiError,
  renewNonce,
  SessionExpiredError,
  TIMEOUT,
  UnreadableAnswerError,
} from '@/lib/api/session';
import { announceExpiredSave, clearSessionExpired, showSessionExpired } from '@/lib/api/session-notice';

/** HTML error pages that keep their status: isNotFoundError() reads the 404, and ky retries the rest. */
const NOT_BLOCKED = [404, 408, 413, 429];

const _ky = ky.create({
  prefixUrl: window.yayLoyaltyMeta.wpMeta.restRoot,
  hooks: {
    beforeRequest: [(request) => request.headers.set('X-WP-Nonce', currentNonce())],
    afterResponse: [
      async (request, options, response) => {
        const isSave = request.method !== 'GET' && !options.context.readOnly;
        if (response.status === 401 && (await isLoggedOut())) failExpired(isSave);

        const answer = (await isNonceRefused(response)) ? await sendAgain(request, isSave) : response;

        await checkAnswer(answer.clone(), isSave);

        return answer;
      },
    ],
  },
  retry: {
    // These need the merchant, not another try.
    shouldRetry: ({ error }) => (error instanceof ReadableApiError ? false : undefined),
  },
  timeout: TIMEOUT,
});

/** WordPress refuses an expired nonce before it runs the route, so nothing was saved. */
async function isNonceRefused(response: Response): Promise<boolean> {
  return response.status === 403 && (await readJson(response.clone()))?.code === 'rest_cookie_invalid_nonce';
}

/** Plugins that close the REST API to visitors answer 401 before WordPress checks the nonce. */
async function isLoggedOut(): Promise<boolean> {
  // When that can't be told, the 401 keeps its own message.
  return !(await renewNonce(currentNonce()).catch(() => true));
}

function failExpired(isSave: boolean): never {
  if (isSave) announceExpiredSave();
  throw new SessionExpiredError(isSave);
}

async function sendAgain(request: Request, isSave: boolean): Promise<Response> {
  if (await renewNonce(request.headers.get('X-WP-Nonce'))) {
    // A copy: ky keeps this request for its own retries.
    const answer = await ky(request.clone(), {
      headers: { 'X-WP-Nonce': currentNonce() },
      retry: 0,
      throwHttpErrors: false,
      timeout: TIMEOUT,
    });

    if (!(await isNonceRefused(answer))) return answer;
  }

  return failExpired(isSave);
}

async function checkAnswer(response: Response, isSave: boolean): Promise<void> {
  const body = await readJson(response);

  if (response.ok) {
    if (body === undefined) throw new UnreadableAnswerError(isSave);

    adoptNonce(response.headers.get('X-WP-Nonce'));
    clearSessionExpired(isSave);
    return;
  }

  if (body === undefined && response.status < 500 && !NOT_BLOCKED.includes(response.status))
    throw new BlockedRequestError();

  // One readable notice for a capability refusal; the error still propagates.
  if (response.status === 403 && FORBIDDEN_ERROR_CODES.includes(body?.code) && typeof body?.message === 'string') {
    toast.error(body.message);
  }
}

/** The parsed body, null when it is empty, undefined when it is not JSON. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- a body of unknown shape, read defensively by each caller
async function readJson(response: Response): Promise<any> {
  const text = await response.text();
  if (!text) return null;

  try {
    return JSON.parse(text);
  } catch {
    return undefined;
  }
}

interface AbstractApi {
  get(input?: string, options?: Options): ResponsePromise;

  post(input?: string, options?: Options): ResponsePromise;

  put(input?: string, options?: Options): ResponsePromise;

  patch(input?: string, options?: Options): ResponsePromise;

  delete(input?: string, options?: Options): ResponsePromise;
}

class PrettyApi implements AbstractApi {
  readonly base: string;

  constructor(base = window.yayLoyaltyMeta.wpMeta.restBase) {
    this.base = base;
  }

  get(input = '', options?: Options) {
    return _ky.get(`${this.base}/${input}`, options);
  }

  post(input = '', options?: Options) {
    return _ky.post(`${this.base}/${input}`, options);
  }

  put(input = '', options?: Options) {
    return _ky.put(`${this.base}/${input}`, options);
  }

  patch(input = '', options?: Options) {
    return _ky.patch(`${this.base}/${input}`, options);
  }

  delete(input = '', options?: Options) {
    return _ky.delete(`${this.base}/${input}`, options);
  }
}

class UglyApi implements AbstractApi {
  readonly restRoute: string;

  constructor(restRoute: string) {
    this.restRoute = restRoute;
  }

  get(input = '', options?: Options) {
    return _ky.get('', {
      ...options,
      searchParams: this._getSearchParams(input, options),
    });
  }

  post(input = '', options?: Options) {
    return _ky.post('', {
      ...options,
      searchParams: this._getSearchParams(input, options),
    });
  }

  put(input = '', options?: Options) {
    return _ky.put('', {
      ...options,
      searchParams: this._getSearchParams(input, options),
    });
  }

  patch(input = '', options?: Options) {
    return _ky.patch('', {
      ...options,
      searchParams: this._getSearchParams(input, options),
    });
  }

  delete(input = '', options?: Options) {
    return _ky.delete('', {
      ...options,
      searchParams: this._getSearchParams(input, options),
    });
  }

  _getSearchParams(input?: string, options?: Options) {
    let searchParams = new URLSearchParams();
    if (options?.searchParams) {
      searchParams = new URLSearchParams(options?.searchParams as Record<string, string>);
    }
    searchParams.set('rest_route', `${this.restRoute}/${input}`);
    return searchParams;
  }
}

export function createApi(base: string): AbstractApi {
  const baseUrl = new URL(`${window.yayLoyaltyMeta.wpMeta.restRoot}${base}`);
  const restRoute = baseUrl.searchParams.get('rest_route');

  if (!restRoute) {
    return new PrettyApi(base);
  } else {
    return new UglyApi(restRoute);
  }
}

export const yayLoyaltyApi = createApi(window.yayLoyaltyMeta.wpMeta.restBase);
export const wordpressApi = createApi('wp/v2');

export const api = yayLoyaltyApi;

/**
 * One toast-ready string from a WP_Error response or a client-side Error.
 * A network failure or a non-JSON body returns `fallback`, never "[object Object]".
 * afterResponse has already toasted a forbidden 403.
 */
export async function getApiErrorMessage(error: unknown, fallback: string): Promise<string> {
  if (error instanceof HTTPError) {
    try {
      const body: { message?: unknown } = await error.response.json();
      if (typeof body?.message === 'string' && body.message.length > 0) {
        return body.message;
      }
    } catch {
      // Not JSON: the fallback answers.
    }
  } else if (error instanceof Error && error.message.length > 0) {
    return error.message;
  }

  return fallback;
}

/**
 * Toasts a failed request, unless afterResponse already toasted it as a
 * capability refusal or a save with an expired session. Other 403s, such as a
 * built-in campaign refusing to be archived, carry their own message and still need one.
 */
export async function toastApiError(error: unknown, fallback: string): Promise<void> {
  if (error instanceof SessionExpiredError) {
    if (!error.isSave) showSessionExpired(error);
    return;
  }

  if (error instanceof HTTPError && error.response.status === 403) {
    // A clone: getApiErrorMessage() reads the same body afterwards.
    const body: { code?: unknown } | null = await error.response
      .clone()
      .json()
      .catch(() => null);

    if (typeof body?.code === 'string' && (FORBIDDEN_ERROR_CODES as readonly string[]).includes(body.code)) {
      return;
    }
  }

  toast.error(await getApiErrorMessage(error, fallback));
}

/** Whether a request failed because the server has no such resource. */
export function isNotFoundError(error: unknown): boolean {
  return error instanceof HTTPError && error.response.status === 404;
}

/** The error fetch() throws when its AbortSignal fires. Check before getApiErrorMessage(): a cancellation is not a failure. */
export function isAbortError(error: unknown): boolean {
  return error instanceof DOMException && 'AbortError' === error.name;
}
