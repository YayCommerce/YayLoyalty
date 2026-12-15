import { api } from '@/lib/api/api';
import { LookupEntity, lookupResponseSchema, ProductSummary, productSummarySchema } from '@/lib/schema/lookup.schema';

/** App-side params for getLookup(); `ids` wins over `search` server-side. */
export type LookupParams = {
  search?: string;
  ids?: number[];
  /** Products only: just the ones a free product reward can give. Ignored with `ids`. */
  giveable?: boolean;
};

/** GET /lookups/{entity}: picker rows by search term, or the labels for stored ids. */
export async function getLookup(entity: LookupEntity, params: LookupParams = {}, signal?: AbortSignal) {
  const searchParams: Record<string, string> = {};

  if (params.search) searchParams.search = params.search;
  if (params.ids?.length) searchParams.ids = params.ids.join(',');
  if (params.giveable) searchParams.giveable = 'true';

  const payload = await api.get(`lookups/${entity}`, { searchParams, signal }).json();

  return lookupResponseSchema.parse(payload).items;
}

/** GET /lookups/products/{id}: name, thumbnail and live stock for one product; 404 once it is deleted. */
export async function getProductSummary(id: number): Promise<ProductSummary> {
  return productSummarySchema.parse(await api.get(`lookups/products/${id}`).json());
}
