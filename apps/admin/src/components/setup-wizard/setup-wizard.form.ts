import type { UseFormReturn } from 'react-hook-form';

import { rateFromSpend, ratePair } from '@/lib/helpers/points.helper';
import { ROUNDING, roundPoints } from '@/lib/points-math/points-math';
import { DEFAULT_CAMPAIGN_CONFIG } from '@/lib/schema/campaign.schema';
import type { SetupUpdate } from '@/lib/schema/setup.schema';

export type WizardStep = 1 | 2 | 3 | 4 | 5;

export const WIZARD_STEP_COUNT = 5;

/** Mirrors DesignSchema::get_default_design()'s `launcher.brand_color`, the source of truth. */
export const DEFAULT_BRAND_COLOR = '#3858e9';

/** Mirrors Reward::default_config()'s `increment`, the source of truth. The wizard's smallest redemption can't go below it. */
export const DEFAULT_REDEMPTION_INCREMENT = 100;

/** The made-up balance the previews show; the store has no customers yet. */
export const SAMPLE_BALANCE = 850;

/**
 * The wizard's values in the shape its fields edit. Rates are stored per 1 currency unit,
 * but the merchant types them as pairs ("3 points for every 2.00", "100 points = 1.00").
 */
export type SetupForm = {
  pointsLabelSingular: string;
  pointsLabelPlural: string;
  earnPoints: number;
  earnSpend: number;
  signupEnabled: boolean;
  signupPoints: number;
  reviewEnabled: boolean;
  reviewPoints: number;
  worthPoints: number;
  worthAmount: number;
  minPoints: number;
  /** 1–100; 100 is stored as null, no limit. */
  maxPercent: number;
  brandColor: string;
};

/** What every step component receives. */
export type WizardStepProps = { form: UseFormReturn<SetupForm> };

/**
 * The first-run values. The names are the store's, in the site language; earning comes from
 * DEFAULT_CAMPAIGN_CONFIG; the rest mirrors Reward::default_config(), the source of truth.
 */
export function setupDefaults(): SetupForm {
  const { settings } = window.yayLoyaltyAdmin;
  const earn = ratePair(DEFAULT_CAMPAIGN_CONFIG.purchase.points_per_unit as number);

  return {
    pointsLabelSingular: settings.points_label_singular,
    pointsLabelPlural: settings.points_label_plural,
    earnPoints: earn.points,
    earnSpend: earn.amount,
    signupEnabled: true,
    signupPoints: DEFAULT_CAMPAIGN_CONFIG.signup.points as number,
    reviewEnabled: true,
    reviewPoints: DEFAULT_CAMPAIGN_CONFIG.review.points as number,
    worthPoints: 100,
    worthAmount: 1,
    minPoints: 100,
    maxPercent: 100,
    brandColor: DEFAULT_BRAND_COLOR,
  };
}

type NameField = 'pointsLabelSingular' | 'pointsLabelPlural';

/** A name as shoppers will see it: an emptied one is never saved, so the suggestion stands. */
export function pointsName(typed: string, field: NameField): string {
  return typed.trim() || setupDefaults()[field];
}

/**
 * The wizard's answers. A name left as suggested is not sent: once stored, it would stop following the site language.
 * One sent by `failed`, an attempt that ended in an error, is sent again: it may have been stored before the error.
 */
export function toSetupPayload(form: SetupForm, failed?: SetupUpdate): SetupUpdate {
  const suggested = setupDefaults();
  const nameToSend = (field: NameField, key: 'points_label_singular' | 'points_label_plural') => {
    const name = pointsName(form[field], field);
    return name !== suggested[field] || failed?.[key] ? name : undefined;
  };

  return {
    points_label_singular: nameToSend('pointsLabelSingular', 'points_label_singular'),
    points_label_plural: nameToSend('pointsLabelPlural', 'points_label_plural'),
    // An amount of 0 has no rate; both rates below send 0 so the server refuses it rather than store a guess.
    purchase: { points_per_unit: rateFromSpend(form.earnSpend, form.earnPoints) ?? 0 },
    signup: { enabled: form.signupEnabled, points: form.signupPoints },
    review: { enabled: form.reviewEnabled, points: form.reviewPoints },
    flexible_discount: {
      points_per_currency_unit: rateFromSpend(form.worthAmount, form.worthPoints) ?? 0,
      min_points: form.minPoints,
      max_percent_of_discountable: form.maxPercent >= 100 ? null : form.maxPercent,
    },
    brand_color: form.brandColor,
  };
}

/** Points a customer earns on an order of `amount`, as the purchase campaign floors them. */
export function pointsForSpend(form: Pick<SetupForm, 'earnPoints' | 'earnSpend'>, amount: number): number {
  return form.earnSpend > 0 ? roundPoints((amount * form.earnPoints) / form.earnSpend, ROUNDING.DOWN) : 0;
}

/** Money `points` are worth at the wizard's redemption rate. */
export function valueOfPoints(form: Pick<SetupForm, 'worthPoints' | 'worthAmount'>, points: number): number {
  return form.worthPoints > 0 ? (points * form.worthAmount) / form.worthPoints : 0;
}
