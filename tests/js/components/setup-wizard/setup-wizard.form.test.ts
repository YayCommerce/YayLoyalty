import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

import { pointsName, setupDefaults, toSetupPayload, type SetupForm } from '@/components/setup-wizard/setup-wizard.form';

/** What a Vietnamese site with nothing stored sends the page, whatever the admin's own language. */
const SITE_NAMES = { points_label_singular: 'điểm', points_label_plural: 'điểm thưởng' };

const names = (changes: Partial<SetupForm>) => {
  const payload = toSetupPayload({ ...setupDefaults(), ...changes });

  return Object.fromEntries(Object.entries(payload).filter(([key]) => key.startsWith('points_label')));
};

describe('setup wizard point names @P-54', () => {
  beforeEach(() => void vi.stubGlobal('window', { yayLoyaltyAdmin: { settings: SITE_NAMES } }));
  afterEach(() => void vi.unstubAllGlobals());

  test('suggests the names in the site language', () => {
    expect(setupDefaults()).toMatchObject({ pointsLabelSingular: 'điểm', pointsLabelPlural: 'điểm thưởng' });
  });

  test('leaves untouched names out and sends every other answer', () => {
    expect(toSetupPayload(setupDefaults())).toEqual({
      purchase: { points_per_unit: 1 },
      signup: { enabled: true, points: 100 },
      review: { enabled: true, points: 50 },
      flexible_discount: { points_per_currency_unit: 100, min_points: 100, max_percent_of_discountable: null },
      brand_color: '#3858e9',
    });
  });

  test.each([
    ['one name', { pointsLabelSingular: 'Star' }, { points_label_singular: 'Star' }],
    [
      'both names',
      { pointsLabelSingular: 'Star', pointsLabelPlural: ' Stars ' },
      { points_label_singular: 'Star', points_label_plural: 'Stars' },
    ],
    ['the English name on purpose', { pointsLabelPlural: 'points' }, { points_label_plural: 'points' }],
    ['only spaces around it', { pointsLabelPlural: ' điểm thưởng ' }, {}],
    ['a name to nothing', { pointsLabelSingular: '', pointsLabelPlural: '  ' }, {}],
  ])('changing %s sends only what changed', (_, changes, sent) => {
    expect(names(changes)).toEqual(sent);
  });

  test('a name sent by a failed attempt is sent again when taken back', () => {
    const failed = toSetupPayload({ ...setupDefaults(), pointsLabelPlural: 'Stars' });
    const retry = toSetupPayload({ ...setupDefaults(), pointsLabelPlural: '' }, failed);

    expect(retry).toHaveProperty('points_label_plural', 'điểm thưởng');
    expect(retry).not.toHaveProperty('points_label_singular');
    // A third attempt still carries it.
    expect(toSetupPayload(setupDefaults(), retry)).toHaveProperty('points_label_plural', 'điểm thưởng');
  });

  test('the review shows the suggestion for an emptied name', () => {
    const form = { ...setupDefaults(), pointsLabelSingular: '', pointsLabelPlural: 'Stars' };

    expect(pointsName(form, 'pointsLabelSingular')).toBe('điểm');
    expect(pointsName(form, 'pointsLabelPlural')).toBe('Stars');
  });
});
