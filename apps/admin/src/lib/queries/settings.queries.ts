import { queryOptions, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { getSettings, postSettings } from '@/lib/api/settings.api';
import type { SettingsUpdate } from '@/lib/schema/settings.schema';

export const SETTINGS_QUERIES = {
  main: queryOptions({
    queryKey: ['settings', 'main'],
    queryFn: async () => {
      const settings = await getSettings();
      window.yayLoyaltyAdmin.settings = settings;
      return settings;
    },
    initialData: () => window.yayLoyaltyAdmin.settings,
    staleTime: Infinity,
    // Dropped, the data would start again from the page-load copy, which a save doesn't update.
    gcTime: Infinity,
  }),
};

export function useSettingsQuery() {
  return useQuery(SETTINGS_QUERIES.main);
}

export function useSaveSettingsMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationKey: ['settings', 'save'],
    mutationFn: (data: SettingsUpdate) => postSettings(data),
    onSuccess: (settings) => {
      queryClient.setQueryData(SETTINGS_QUERIES.main.queryKey, settings);
      // Which emails are registered follows the expiry setting. A literal key: emails.queries imports this file.
      void queryClient.invalidateQueries({ queryKey: ['emails'] });
      // The dashboard's program_off notice follows the program switch.
      void queryClient.invalidateQueries({ queryKey: ['dashboard'] });
    },
  });
}
