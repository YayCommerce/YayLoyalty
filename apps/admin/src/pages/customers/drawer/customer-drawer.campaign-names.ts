import { useMemo } from 'react';
import { useQuery, type QueryClient } from '@tanstack/react-query';

import { can, CAP } from '@/lib/access';
import { CAMPAIGN_QUERIES } from '@/lib/queries/campaign.queries';

type CampaignList = { data: { id: number; name: string }[] };

function toNameMap(list: CampaignList | undefined): Map<number, string> {
  return new Map(list?.data.map((campaign) => [campaign.id, campaign.name]));
}

/**
 * `campaign_id → name` for the ledger tab's "Campaign: …" sub-line.
 * `GET /campaigns` needs MANAGE_CAMPAIGNS but the drawer only VIEW, so the query is gated and degrades to an empty Map.
 * A deleted campaign has no name.
 */
export function useLedgerCampaignNames(): Map<number, string> {
  const query = useQuery({ ...CAMPAIGN_QUERIES.list(), enabled: can(CAP.MANAGE_CAMPAIGNS) });

  return useMemo(() => toNameMap(query.data), [query.data]);
}

/** The same map, read once on demand (the ledger export). A failed fetch degrades to an empty Map, never a failed export. */
export async function fetchLedgerCampaignNames(queryClient: QueryClient): Promise<Map<number, string>> {
  if (!can(CAP.MANAGE_CAMPAIGNS)) return new Map();

  return toNameMap(await queryClient.ensureQueryData(CAMPAIGN_QUERIES.list()).catch(() => undefined));
}
