import { z } from 'zod';

import { Settings, settingsSchema, SettingsUpdate } from '@/lib/schema/settings.schema';

/** Mirrors SettingsHelper::POINTS_LABEL_MAX_LENGTH, the source of truth. */
export const POINTS_LABEL_MAX_LENGTH = 30;

const pointsLabel = z.string().trim().min(1).max(POINTS_LABEL_MAX_LENGTH);

/**
 * The General tab's one form: the program switch, the free points naming, the guest order limit, Pro's fraud limit (never dirty in
 * Lite), and the YayCurrency fee switch (never dirty while YayCurrency is inactive).
 */
export const generalSettingsFormSchema = settingsSchema
  .pick({ enabled: true, max_points_per_day: true, guest_order_days: true, currency_include_fee: true })
  .extend({
    points_label_singular: pointsLabel,
    points_label_plural: pointsLabel,
  });

export type GeneralSettingsFormValues = z.infer<typeof generalSettingsFormSchema>;

/** react-hook-form's dirtyFields for this form: true per edited field. */
export type GeneralSettingsDirtyFields = Partial<Record<keyof GeneralSettingsFormValues, boolean>>;

export function generalSettingsDefaults(settings: Settings): GeneralSettingsFormValues {
  return {
    enabled: settings.enabled,
    points_label_singular: settings.points_label_singular,
    points_label_plural: settings.points_label_plural,
    max_points_per_day: settings.max_points_per_day,
    guest_order_days: settings.guest_order_days,
    currency_include_fee: settings.currency_include_fee,
  };
}

/**
 * The save payload: only the edited fields. Sending an untouched label would store the translated
 * default, which would then stop following the site language.
 */
export function buildGeneralSettingsUpdate(
  values: GeneralSettingsFormValues,
  dirty: GeneralSettingsDirtyFields,
): SettingsUpdate {
  return Object.fromEntries(
    Object.entries(values).filter(([field]) => dirty[field as keyof GeneralSettingsFormValues]),
  ) as SettingsUpdate;
}
