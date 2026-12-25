// @vitest-environment jsdom
import React, { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { decide, shown } = vi.hoisted(() => ({
  decide: vi.fn(),
  // eslint-disable-next-line @typescript-eslint/no-explicit-any -- the props of the two stubbed children
  shown: { table: null as any, dialog: null as any },
}));
const items = [{ id: 1 }, { id: 2 }, { id: 3 }];

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/api/api', () => ({ toastApiError: vi.fn() }));
vi.mock('@/lib/helpers/points.helper', () => ({ formatCount: String, formatPoints: String }));
vi.mock('@/lib/access', () => ({ CAP: {}, can: () => true }));
vi.mock('@/pro/referral/referral.queries', () => ({
  useReferralDecisionMutation: () => ({ mutateAsync: decide }),
  useReferralListQuery: () => ({ data: { data: items, counts: { on_hold: 3 }, totalPages: 1 } }),
}));
vi.mock('@/pro/referral/approvals/ApprovalsTable', () => ({
  ApprovalsTable: (props: unknown) => ((shown.table = props), null),
}));
vi.mock('@/pro/referral/approvals/RejectReferralDialog', () => ({
  RejectReferralDialog: (props: unknown) => ((shown.dialog = props), 'reject dialog'),
}));

import { SessionExpiredError } from '@/lib/api/session';
import { ApprovalsTab } from '@/pro/referral/approvals/ApprovalsTab';

describe('approvals with an expired session @P-41', () => {
  let root: Root;
  let page: HTMLElement;
  const selected = () => [...shown.table.selected];
  const click = (label: string) =>
    act(async () => [...page.querySelectorAll('button')].find((button) => button.textContent === label)!.click());

  beforeEach(async () => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    decide.mockReset();
    page = document.createElement('div');
    root = createRoot(page);
    await act(async () => root.render(<ApprovalsTab />));
    await act(async () => {
      shown.table.onToggle(1);
      shown.table.onToggle(2);
    });
  });
  afterEach(() => act(async () => root.unmount()));

  it('keeps the Reject dialog open on the referrals that were not sent', async () => {
    decide.mockImplementation(async ({ id }) => {
      if (id === 2) throw new SessionExpiredError(true);
    });
    await click('Reject selected');
    await act(() => shown.dialog.onConfirm('not_genuine'));

    expect(page.textContent).toContain('reject dialog');
    expect(shown.dialog.targets).toEqual([{ id: 2 }]);
    expect(selected()).toEqual([2]);
  });

  it('keeps the other ticked rows when a single approval was refused', async () => {
    decide.mockRejectedValue(new SessionExpiredError(true));
    await act(() => shown.table.onApprove(items[2]));

    expect(selected()).toEqual([1, 2]);
    expect(page.textContent).not.toContain('reject dialog');
  });

  it('still clears the selection and closes the dialog after any other failure', async () => {
    decide.mockRejectedValue(new Error('500'));
    await click('Reject selected');
    await act(() => shown.dialog.onConfirm('not_genuine'));

    expect(selected()).toEqual([]);
    expect(page.textContent).not.toContain('reject dialog');
  });
});
