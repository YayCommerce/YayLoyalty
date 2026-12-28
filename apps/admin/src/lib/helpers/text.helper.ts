import { __, sprintf } from '@wordpress/i18n';

import { formatCount } from '@/lib/helpers/points.helper';

/**
 * Counts what the server stores: trimmed, each run of spaces and line breaks as one, and an emoji as one character,
 * where `length`, zod's max() and `maxlength` count most emoji as two.
 */
export function isOverCharacterLimit(text: string, max: number): boolean {
  return [...text.trim().replace(/[\r\n\t ]+/g, ' ')].length > max;
}

/** "Use 191 characters or fewer." */
export function characterLimitError(max: number): string {
  /* translators: %s: the longest text a field takes, in characters. */
  return sprintf(__('Use %s characters or fewer.', 'yayloyalty'), formatCount(max));
}
