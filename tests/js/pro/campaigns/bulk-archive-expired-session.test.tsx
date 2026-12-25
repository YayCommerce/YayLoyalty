// @vitest-environment jsdom
import React, { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, it, vi } from 'vitest';

const { toast, write } = vi.hoisted(() => ({ toast: { error: vi.fn(), success: vi.fn() }, write: vi.fn() }));

vi.mock('sonner', () => ({ toast }));
vi.mock('@/lib/api/api', () => ({ toastApiError: vi.fn() }));
vi.mock('@/lib/queries/campaign.queries', () => ({
  useBulkCampaignWritesMutation: () => ({ mutateAsync: write }),
  useDeleteCampaignMutation: vi.fn(),
  useUpdateCampaignStatusMutation: vi.fn(),
}));

import { SessionExpiredError } from '@/lib/api/session';
import type { Campaign } from '@/lib/schema/campaign.schema';
import { CampaignBulkArchiveDialog } from '@/pro/campaigns/archive/CampaignArchiveDialog';

const campaign = (id: number) => ({ id, status: 'paused', starts_at: null, ends_at: null, is_deletable: false }) as Campaign;

it('adds no second message to an expired session, and still reports a partly saved batch @P-41', async () => {
  (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
  const onClose = vi.fn();
  const root = createRoot(document.createElement('div'));
  await act(async () => root.render(<CampaignBulkArchiveDialog campaigns={[campaign(1), campaign(2)]} onClose={onClose} />));
  const archive = () =>
    act(async () =>
      [...document.querySelectorAll('button')].find((button) => button.textContent?.startsWith('Archive'))!.click(),
    );
  const expired = new SessionExpiredError(true);

  write.mockResolvedValue({ succeeded: 0, errors: [expired, expired] });
  await archive();
  expect(toast.error).not.toHaveBeenCalled();

  write.mockResolvedValue({ succeeded: 1, errors: [expired] });
  await archive();
  expect(toast.error).toHaveBeenCalledTimes(1);

  expect(write).toHaveBeenCalledTimes(2);
  expect(onClose).not.toHaveBeenCalled();
  await act(async () => root.unmount());
});
