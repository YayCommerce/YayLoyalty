import { __, _n, sprintf } from '@wordpress/i18n';

import { formatSignedPoints } from '@/lib/helpers/ledger.helper';
import { formatPoints, pointsPhrase } from '@/lib/helpers/points.helper';

/** The bulk Adjust-points strings. Functions, not constants: `__()` must run after the locale loads. */

export function bulkHeaderTitle(count: number): string {
  return sprintf(
    /* translators: %d: number of customers. */
    _n('Adjust points for %d customer', 'Adjust points for %d customers', count, 'yayloyalty'),
    count,
  );
}
export const BULK_HEADER_SUBTITLE = () => __('Bulk action · one adjustment written per customer', 'yayloyalty');

export function bulkFilterLine(summary: string): string {
  return sprintf(
    /* translators: %s: the active filters, joined with " · ". */
    __('Filter: %s', 'yayloyalty'),
    summary,
  );
}
export function bulkNotShownOnPage(count: number): string {
  return sprintf(
    /* translators: %d: number of matching customers not on the current page. */
    _n(
      'Matches every customer in the filter, including %d not shown on this page.',
      'Matches every customer in the filter, including the %d not shown on this page.',
      count,
      'yayloyalty',
    ),
    count,
  );
}

/** "Add points to 3 customers" / "Remove points from 3 customers" */
export function bulkSummaryTitle(direction: 'add' | 'remove', count: number): string {
  return direction === 'remove'
    ? sprintf(
        /* translators: %d: number of customers. */
        _n('Remove points from %d customer', 'Remove points from %d customers', count, 'yayloyalty'),
        count,
      )
    : sprintf(
        /* translators: %d: number of customers. */
        _n('Add points to %d customer', 'Add points to %d customers', count, 'yayloyalty'),
        count,
      );
}

/** "2 points per customer" */
export function perCustomerLine(amount: number): string {
  return sprintf(
    /* translators: %s: points per customer, formatted. */
    _n('%s point per customer', '%s points per customer', amount, 'yayloyalty'),
    formatPoints(amount),
  );
}

/** "+6 points total" / "-6 points total" */
export function pointsTotalBadge(signedTotal: number): string {
  return sprintf(
    /* translators: %s: the signed total in points, e.g. "+6". */
    _n('%s point total', '%s points total', Math.abs(signedTotal), 'yayloyalty'),
    formatSignedPoints(signedTotal),
  );
}

export const OUTSTANDING_POINTS_LABEL = () => __('Outstanding points of these customers', 'yayloyalty');

/** "To reverse this, remove 2 points from each customer." */
export function reverseHint(direction: 'add' | 'remove', amount: number): string {
  return direction === 'remove'
    ? sprintf(
        /* translators: %s: points per customer, formatted. */
        _n(
          'To reverse this, add %s point to each customer.',
          'To reverse this, add %s points to each customer.',
          amount,
          'yayloyalty',
        ),
        formatPoints(amount),
      )
    : sprintf(
        /* translators: %s: points per customer, formatted. */
        _n(
          'To reverse this, remove %s point from each customer.',
          'To reverse this, remove %s points from each customer.',
          amount,
          'yayloyalty',
        ),
        formatPoints(amount),
      );
}

/** Add is an upper bound while a selected balance is below zero: points count only once it passes 0. */
export function bulkLiabilityAddsUpTo(points: number): string {
  return sprintf(
    /* translators: %s: number of points, formatted. */
    _n(
      'Adds up to %s point to your outstanding liability.',
      'Adds up to %s points to your outstanding liability.',
      points,
      'yayloyalty',
    ),
    formatPoints(points),
  );
}

/** Remove is always an upper bound: a balance that crosses zero stops counting as liability. */
export function bulkLiabilityReducesUpTo(points: number): string {
  return sprintf(
    /* translators: %s: number of points, formatted. */
    _n(
      'Reduces your outstanding liability by up to %s point.',
      'Reduces your outstanding liability by up to %s points.',
      points,
      'yayloyalty',
    ),
    formatPoints(points),
  );
}

export function bulkNotifyByEmailCount(count: number): string {
  return sprintf(
    /* translators: %d: number of emails. */
    _n('%d email', '%d emails', count, 'yayloyalty'),
    count,
  );
}

export function acknowledgeLiability(direction: 'add' | 'remove', points: number, count: number): string {
  return direction === 'remove'
    ? sprintf(
        /* translators: 1: the total, as "500 points"; 2: number of customers. */
        _n(
          'I understand this removes %1$s of liability across %2$d customer',
          'I understand this removes %1$s of liability across %2$d customers',
          count,
          'yayloyalty',
        ),
        pointsPhrase(points),
        count,
      )
    : sprintf(
        /* translators: 1: the total, as "500 points"; 2: number of customers. */
        _n(
          'I understand this adds %1$s of liability across %2$d customer',
          'I understand this adds %1$s of liability across %2$d customers',
          count,
          'yayloyalty',
        ),
        pointsPhrase(points),
        count,
      );
}

export function bulkSubmitLabel(direction: 'add' | 'remove', amount: number, count: number): string {
  return direction === 'remove'
    ? sprintf(
        /* translators: 1: points per customer, as "500 points"; 2: number of customers. */
        _n('Remove %1$s from %2$d customer', 'Remove %1$s from %2$d customers', count, 'yayloyalty'),
        pointsPhrase(amount),
        count,
      )
    : sprintf(
        /* translators: 1: points per customer, as "500 points"; 2: number of customers. */
        _n('Add %1$s to %2$d customer', 'Add %1$s to %2$d customers', count, 'yayloyalty'),
        pointsPhrase(amount),
        count,
      );
}

/** Shown when the matching set changed since the acknowledgement. */
export function bulkSelectionChanged(latestCount: number, acknowledgedCount: number): string {
  return sprintf(
    /* translators: 1: number of customers matching now; 2: the number the admin acknowledged. */
    _n(
      '%1$d customer matches now (%2$d before). Continue?',
      '%1$d customers match now (%2$d before). Continue?',
      latestCount,
      'yayloyalty',
    ),
    latestCount,
    acknowledgedCount,
  );
}

/** Shown when a retry with another amount reached customers whose first adjustment had been saved. */
export function bulkKeptEarlierAdjustment(count: number): string {
  return sprintf(
    /* translators: %d: number of customers. */
    _n(
      '%d customer already got the earlier adjustment, so this one was not applied. Check the balance before adjusting again.',
      '%d customers already got the earlier adjustment, so this one was not applied. Check their balances before adjusting again.',
      count,
      'yayloyalty',
    ),
    count,
  );
}
