import ky from 'ky';
import { __ } from '@wordpress/i18n';

/** Milliseconds any request may take. */
export const TIMEOUT = 20000;

/** Marks a POST that only reads, such as a preview: ky's `context` for it. */
export const READ_ONLY = { readOnly: true };

/** A failed request whose message is ready to show as it is. */
export class ReadableApiError extends Error {}

/** The merchant is logged out, so the server refused the request. */
export class SessionExpiredError extends ReadableApiError {
  readonly isSave: boolean;

  constructor(isSave: boolean) {
    super(
      isSave
        ? __('Session expired. Log in, then save again. Nothing was lost.', 'yayloyalty')
        : __('Session expired. Log in, then try again.', 'yayloyalty'),
    );
    this.isSave = isSave;
  }
}

/** Something in front of WordPress refused the request with a page of its own. */
export class BlockedRequestError extends ReadableApiError {
  constructor() {
    super(__('Your host or a security plugin blocked this request. Try again, or ask them to allow it.', 'yayloyalty'));
  }
}

/** The server reported success, but its answer is not JSON. A save may have gone through. */
export class UnreadableAnswerError extends ReadableApiError {
  constructor(isSave: boolean) {
    super(
      isSave
        ? __("The server's answer could not be read. Check whether your change was saved.", 'yayloyalty')
        : __("The server's answer could not be read. Try again.", 'yayloyalty'),
    );
  }
}

/** Null until WordPress sends a newer one than the page was loaded with. */
let newerNonce: string | null = null;
let renewal: Promise<boolean> | null = null;

export function currentNonce(): string {
  return newerNonce ?? window.yayLoyaltyMeta.wpMeta.restNonce;
}

/** Takes the newer nonce WordPress sends with a REST answer or a heartbeat. */
export function adoptNonce(fresh: unknown): void {
  if (typeof fresh === 'string' && fresh) {
    newerNonce = fresh;
  }
}

/**
 * Replaces a refused nonce. False means the merchant is logged out. Requests refused together
 * share one renewal, and one refused with an older nonce than the current one needs none.
 */
export async function renewNonce(refused: string | null): Promise<boolean> {
  if (refused !== currentNonce()) return true;

  renewal ??= fetchNonce().finally(() => {
    renewal = null;
  });

  return renewal;
}

async function fetchNonce(): Promise<boolean> {
  const url = new URL(window.yayLoyaltyMeta.wpMeta.ajaxUrl);
  url.searchParams.set('action', 'rest-nonce');

  const response = await ky.get(url, { cache: 'no-store', retry: 0, throwHttpErrors: false, timeout: TIMEOUT });
  const body = (await response.text()).trim();

  if (response.ok && body !== '0' && /^[\w-]+$/.test(body)) {
    newerNonce = body;
    return true;
  }

  // admin-ajax.php answers "0" to a visitor who is not logged in; plugins that hide the login page redirect instead.
  if (body === '0' || response.redirected) return false;

  throw new BlockedRequestError();
}
