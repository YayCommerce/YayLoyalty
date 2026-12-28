import { __, _n, sprintf } from '@wordpress/i18n';

import { formatPoints } from '@/lib/helpers/points.helper';

/** The Activity log tab's strings. Functions, not constants: `__()` must run after the locale loads. */

/** One static title per `event_type`. */
export const ACTIVITY_TITLE_MEMBERSHIP_STARTED = () => __('Membership started', 'yayloyalty');
export const ACTIVITY_TITLE_POINTS_ADJUSTED = () => __('Points adjusted', 'yayloyalty');
export const ACTIVITY_TITLE_TIER_CHANGED = () => __('Tier changed', 'yayloyalty');
export const ACTIVITY_TITLE_EXPIRY_RESET = () => __('Expiry reset', 'yayloyalty');
export const ACTIVITY_TITLE_REWARD_REDEEMED = () => __('Reward redeemed', 'yayloyalty');
export const ACTIVITY_TITLE_BALANCE_EMAIL_SENT = () => __('Points balance email sent', 'yayloyalty');
export const ACTIVITY_TITLE_EXPIRING_SOON_EMAIL_SENT = () => __('Expiring soon email sent', 'yayloyalty');
export const ACTIVITY_TITLE_EARNING_LIMITED = () => __('Earning limited', 'yayloyalty');
export const ACTIVITY_TITLE_ACCOUNT_DELETED = () => __('Account deleted', 'yayloyalty');

export function activityPointsAdjustedSubLine(points: string, note: string): string {
  if ('' === note) return points;
  return sprintf(
    /* translators: 1: the signed points change, such as +500; 2: the admin's note. */
    __('%1$s · "%2$s"', 'yayloyalty'),
    points,
    note,
  );
}
export function activityExpiryResetSubLine(from: string, to: string, note: string): string {
  return sprintf(
    /* translators: 1: previous expiry date, formatted; 2: new expiry date, formatted; 3: the admin's note. */
    __('%1$s → %2$s · "%3$s"', 'yayloyalty'),
    from,
    to,
    note,
  );
}
export function activityRewardRedeemedSubLine(reward: string, orderId: string): string {
  return sprintf(
    /* translators: 1: the reward's name; 2: the order number. */
    __('%1$s · order #%2$s', 'yayloyalty'),
    reward,
    orderId,
  );
}
/** "150 of 200 points held back · order #4098", or "· signup" for an award with no order. */
export function activityEarningLimitedSubLine(
  heldBack: string,
  evaluated: number,
  orderId: string,
  trigger: string,
): string {
  return orderId
    ? sprintf(
        _n(
          '%1$s of %2$s point held back · order #%3$s',
          '%1$s of %2$s points held back · order #%3$s',
          evaluated,
          'yayloyalty',
        ),
        heldBack,
        formatPoints(evaluated),
        orderId,
      )
    : sprintf(
        _n('%1$s of %2$s point held back · %3$s', '%1$s of %2$s points held back · %3$s', evaluated, 'yayloyalty'),
        heldBack,
        formatPoints(evaluated),
        trigger,
      );
}
export function activityBalanceEmailSubLine(subject: string): string {
  return sprintf(
    /* translators: %s: the email's subject line. */
    __('"%s"', 'yayloyalty'),
    subject,
  );
}
export function activityExpiringSoonEmailSubLine(reminderDays: string, deadline: string): string {
  return sprintf(
    /* translators: 1: the reminder window in days; 2: the deadline date, formatted. */
    __('%1$s-day reminder · deadline was %2$s', 'yayloyalty'),
    reminderDays,
    deadline,
  );
}
/** "member@example.com · 1,200 points frozen" */
export function activityAccountDeletedSubLine(email: string, balanceAtDeletion: number): string {
  return sprintf(
    /* translators: 1: the customer's email address; 2: their balance at deletion, formatted. */
    _n('%1$s · %2$s point frozen', '%1$s · %2$s points frozen', Math.abs(balanceAtDeletion), 'yayloyalty'),
    email,
    formatPoints(balanceAtDeletion),
  );
}

/** "Bronze → Silver · Earned points"; a removed tier side reads "No tier", and an unknown reason drops the second part. */
export function activityTierChangedSubLine(fromName: string, toName: string, reason: string): string {
  const move = sprintf(
    /* translators: 1: the tier the customer left; 2: the tier they moved to. */
    __('%1$s → %2$s', 'yayloyalty'),
    fromName || __('No tier', 'yayloyalty'),
    toName || __('No tier', 'yayloyalty'),
  );

  return reason
    ? sprintf(
        /* translators: 1: the tier move, such as "Bronze → Silver"; 2: why it happened. */
        __('%1$s · %2$s', 'yayloyalty'),
        move,
        reason,
      )
    : move;
}

/** Labels for TierChangeReason; '' for a reason this build doesn't know. */
export function tierChangeReasonLabel(reason: string, actorName: string): string {
  switch (reason) {
    case 'earn':
      return __('Earned points', 'yayloyalty');
    case 'refund':
      return __('Refund', 'yayloyalty');
    case 'adjustment':
      return __('Points adjustment', 'yayloyalty');
    case 'manual':
      return sprintf(
        /* translators: %s: the staff member who assigned the tier. */
        __('Manual by %s', 'yayloyalty'),
        actorName,
      );
    case 'manual_end':
      return __('Manual tier ended', 'yayloyalty');
    case 'threshold_change':
      return __('Tier thresholds changed', 'yayloyalty');
    case 'tier_deleted':
      return __('Tier deleted', 'yayloyalty');
    case 'placement':
      return __('Tiers turned on', 'yayloyalty');
    case 'hold_end':
      return __('Tier hold ended', 'yayloyalty');
    case 'mode_change':
      return __('Tier mode changed', 'yayloyalty');
    default:
      return '';
  }
}

export const COLUMN_EVENT = () => __('Event', 'yayloyalty');

/** Accessible name for the group control — it shows no "Show:" prefix of its own. */
export const ACTIVITY_GROUP_LABEL = () => __('Show', 'yayloyalty');
export const ACTIVITY_GROUP_ALL = () => __('All', 'yayloyalty');
export const ACTIVITY_GROUP_ADMIN = () => __('Admin actions', 'yayloyalty');
export const ACTIVITY_GROUP_EXPIRY = () => __('Expiry', 'yayloyalty');
export const ACTIVITY_GROUP_EMAILS = () => __('Emails', 'yayloyalty');
export const ACTIVITY_GROUP_TIERS = () => __('Tier changes', 'yayloyalty');

export const STAFF_ONLY_LABEL = () => __('STAFF ONLY', 'yayloyalty');
export const AUTOMATIC_ACTOR_LABEL = () => __('Automatic', 'yayloyalty');
export const CUSTOMER_ACTOR_LABEL = () => __('Customer', 'yayloyalty');

/** Unlike the ledger's placeholder, no order number: this search matches the event text and who did it. */
export const ACTIVITY_SEARCH_PLACEHOLDER = () => __('Search event or who did it', 'yayloyalty');

/** Stops an admin hunting for an adjustment here. */
export const ACTIVITY_FOOTER_NOTE = () =>
  __(
    'Points movements are not repeated here — they live in the points ledger with their running balance.',
    'yayloyalty',
  );
