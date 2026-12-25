import { queryOptions, useQuery, useQueryClient } from '@tanstack/react-query';

import { readSegmentsFromLocalize, type SavedSegment } from './customer-segments.api';

/**
 * The saved segments, one list for the whole visit. There is no GET route: the page load seeds it and
 * each save or remove answers with the new list, so it never fetches and is never dropped.
 */
const SEGMENTS_QUERY = queryOptions({
  queryKey: ['customer-segments'],
  queryFn: readSegmentsFromLocalize,
  initialData: readSegmentsFromLocalize,
  enabled: false,
  gcTime: Infinity,
});

export function useSavedSegments(): SavedSegment[] {
  return useQuery(SEGMENTS_QUERY).data;
}

/** Stores the list a save or remove answered with. */
export function useSetSavedSegments(): (list: SavedSegment[]) => void {
  const queryClient = useQueryClient();

  return (list) => queryClient.setQueryData(SEGMENTS_QUERY.queryKey, list);
}
