import { __, sprintf } from '@wordpress/i18n';

import { formatCount } from '@/lib/helpers/points.helper';

/** Counts trimmed characters as the database does: `length`, zod's max() and `maxlength` count most emoji as two. */
export function isOverCharacterLimit(text: string, max: number): boolean {
  return [...text.trim()].length > max;
}

/** "Use 191 characters or fewer." */
export function characterLimitError(max: number): string {
  /* translators: %s: the longest text a field takes, in characters. */
  return sprintf(__('Use %s characters or fewer.', 'yayloyalty'), formatCount(max));
}
