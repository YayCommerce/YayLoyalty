import { toast } from 'sonner';

import { adoptNonce, SessionExpiredError } from '@/lib/api/session';
import { LoginLink } from '@/components/ui/custom/login-link';

const TOAST_ID = 'yayloyalty-session-expired';
const NOTICE_CLASS = 'yay-session-notice';
const POPUP_SELECTOR = '#wp-auth-check-wrap';

let shown: 'save' | 'load' | null = null;

/** One message however many requests fail. It stays until a request of its kind works or it is closed. */
export function showSessionExpired(error: SessionExpiredError): void {
  if (shown === 'save' && !error.isSave) return;

  shown = error.isSave ? 'save' : 'load';
  toast.error(error.message, {
    id: TOAST_ID,
    duration: Infinity,
    closeButton: true,
    className: NOTICE_CLASS,
    action: <LoginLink className="yay-toast-action ml-auto" />,
    onDismiss: () => {
      shown = null;
    },
  });
}

export function clearSessionExpired(isSave: boolean): void {
  if (!shown || (shown === 'save' && !isSave)) return;

  shown = null;
  toast.dismiss(TOAST_ID);
}

/** WordPress opens its login popup when a heartbeat finds the merchant logged out, so ask for one now. */
function openLoginPopup(): void {
  window.wp?.heartbeat?.connectNow();
}

/** For a save stopped by an expired session, also when the request that failed only read something first. */
export function announceExpiredSave(): void {
  showSessionExpired(new SessionExpiredError(true));
  openLoginPopup();
}

/** Call once, when the admin starts. */
export function watchSession(): void {
  window
    .jQuery?.(document)
    .on('heartbeat-tick.yayloyalty', (_event, data) => adoptNonce((data as { rest_nonce?: unknown })?.rest_nonce));

  keepUsableOverDialogs();
}

/**
 * An open Radix dialog takes back the focus, closes on a click or Escape outside it, and hides the
 * rest of the page from screen readers. The login popup and our message are outside it.
 */
function keepUsableOverDialogs(): void {
  const popup = document.querySelector(POPUP_SELECTOR);
  const isPopupOpen = () => !!popup && !popup.classList.contains('hidden');
  const isOurs = (target: EventTarget | null) =>
    target instanceof Element && !!target.closest(`${POPUP_SELECTOR}, .${NOTICE_CLASS}`);

  // Radix listens on document, one step above body.
  for (const type of ['pointerdown', 'focusin', 'focusout'] as const) {
    document.body.addEventListener(type, (event) => {
      if (isOurs(event.target) || (event instanceof FocusEvent && isOurs(event.relatedTarget))) {
        event.stopPropagation();
      }
    });
  }

  // Radix reads Escape on document while capturing, so only window comes before it.
  window.addEventListener(
    'keydown',
    (event) => {
      if (event.key === 'Escape' && (isPopupOpen() || isOurs(event.target))) {
        event.stopPropagation();
      }
    },
    true,
  );

  if (popup) {
    new MutationObserver(() => {
      if (isPopupOpen() && popup.hasAttribute('aria-hidden')) popup.removeAttribute('aria-hidden');
    }).observe(popup, { attributes: true, attributeFilter: ['class', 'aria-hidden'] });
  }
}
