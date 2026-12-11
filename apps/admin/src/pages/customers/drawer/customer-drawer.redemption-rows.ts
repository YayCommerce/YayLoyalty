import { formatStoredDate, formatWPCurrency } from '@/lib/helpers/format.helper';
import type { RedemptionEntry } from '@/lib/schema/redemption.schema';
import {
  REDEMPTION_STATUS_APPLIED,
  REDEMPTION_STATUS_CANCELLED,
  REDEMPTION_STATUS_REFUNDED,
  REDEMPTION_STATUS_REMOVED,
} from './customer-drawer.copy';

export type RedemptionRow = {
  date: string;
  reward: string;
  value: string;
  points: number;
  order: string;
  status: string;
};

/** Maps a redemption entry to its table row. `points` arrives negative (points spent). */
export function toRedemptionRow(entry: RedemptionEntry): RedemptionRow {
  return {
    date: formatStoredDate(entry.created_at),
    reward: entry.reward_name,
    value: formatWPCurrency(entry.value),
    points: entry.points,
    order: entry.order_id !== null ? `#${entry.order_id}` : '—',
    status: statusLabel(entry.status),
  };
}

function statusLabel(status: RedemptionEntry['status']): string {
  switch (status) {
    case 'applied':
      return REDEMPTION_STATUS_APPLIED();
    case 'refunded':
      return REDEMPTION_STATUS_REFUNDED();
    case 'cancelled':
      return REDEMPTION_STATUS_CANCELLED();
    case 'removed':
      return REDEMPTION_STATUS_REMOVED();
  }
}
