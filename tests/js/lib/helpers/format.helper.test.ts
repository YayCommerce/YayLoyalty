import { getSettings, setSettings } from '@wordpress/date';
import { afterEach, describe, expect, test, vi } from 'vitest';

import {
  dateToStored,
  formatLastDayBefore,
  formatStoreDecimal,
  formatStoreNumber,
  formatWPCurrency,
  sitePartsToStored,
  storedToSiteParts,
  utcToDate,
} from '@/lib/helpers/format.helper';

const USD = { currency: 'USD', symbol: '$', position: 'left', num_decimals: 2, thousand_sep: ',', decimal_sep: '.' };
const VND = { currency: 'VND', symbol: '₫', position: 'right', num_decimals: 0, thousand_sep: '.', decimal_sep: ',' };

function givenStoreCurrency(currency_data: Record<string, unknown>) {
  vi.stubGlobal('window', { yayLoyaltyMeta: { wcMeta: { currency_data } } });
}

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('format.helper @baseline', () => {
  test('reads and writes stored datetimes as UTC, whatever the viewer zone', () => {
    expect(utcToDate('2026-03-01 00:00:00').toISOString()).toBe('2026-03-01T00:00:00.000Z');
    expect(dateToStored(new Date('2026-03-01T00:00:00Z'))).toBe('2026-03-01 00:00:00');
  });

  test('formats money in the store currency position and separators', () => {
    givenStoreCurrency(USD);
    expect(formatWPCurrency('1234.5')).toBe('$1,234.50');

    givenStoreCurrency({ ...USD, position: 'right_space' });
    expect(formatWPCurrency(1234.5)).toBe('1,234.50 $');

    givenStoreCurrency(VND);
    expect(formatWPCurrency(12400)).toBe('12.400₫');
  });

  test('never shows a minus on an amount that rounds to zero', () => {
    givenStoreCurrency(USD);
    expect(formatStoreNumber(-0.001, 2)).toBe('0.00');
    expect(formatStoreNumber(-1234.5, 2)).toBe('-1,234.50');
    expect(formatStoreNumber(1234567, 0)).toBe('1,234,567');
  });

  test('drops trailing zeros from a rate', () => {
    givenStoreCurrency(VND);
    expect(formatStoreDecimal(1.5, 4)).toBe('1,5');
    expect(formatStoreDecimal(1, 3)).toBe('1');
    expect(formatStoreDecimal(0.004, 3)).toBe('0,004');
  });
});

describe('schedule times in the site zone @P-47', () => {
  const settings = getSettings();

  /** `offset` is today's, in hours, as WordPress sends it; `string` is empty on a manual offset. */
  function givenSiteZone(string: string, offset: number) {
    setSettings({
      ...settings,
      formats: { ...settings.formats, date: 'Y-m-d' },
      timezone: { string, offset, offsetFormatted: String(offset), abbr: '' },
    });
  }

  afterEach(() => {
    setSettings(settings);
  });

  test.each([
    ['America/New_York', -5, '2027-07-01', '00:00', '2027-07-01 04:00:00'],
    ['America/New_York', -4, '2027-07-01', '00:00', '2027-07-01 04:00:00'],
    ['America/New_York', -5, '2027-01-15', '00:00', '2027-01-15 05:00:00'],
    ['America/New_York', -4, '2027-01-15', '00:00', '2027-01-15 05:00:00'],
    ['Europe/London', 0, '2027-06-01', '09:00', '2027-06-01 08:00:00'],
    ['Europe/Kyiv', 2, '2027-07-01', '00:00', '2027-06-30 21:00:00'],
    ['Australia/Lord_Howe', 11, '2027-07-01', '00:00', '2027-06-30 13:30:00'],
    ['America/New_York', -5, '2027-03-14', '01:59', '2027-03-14 06:59:00'],
    ['America/New_York', -5, '2027-03-14', '03:00', '2027-03-14 07:00:00'],
    ['America/New_York', -5, '2027-11-07', '02:00', '2027-11-07 07:00:00'],
  ])('%s (now UTC%d): %s %s is stored as %s and reads back as picked', (zone, offset, date, time, stored) => {
    givenSiteZone(zone, offset);
    expect(sitePartsToStored(date, time)).toBe(stored);
    expect(storedToSiteParts(stored)).toEqual({ date, time });
  });

  test.each([
    ['America/New_York', -5, '2027-03-14', '02:00', '2027-03-14 07:00:00', '03:00'],
    ['America/New_York', -5, '2027-03-14', '02:30', '2027-03-14 07:00:00', '03:00'],
    ['Australia/Lord_Howe', 11, '2027-10-03', '02:15', '2027-10-02 15:30:00', '02:30'],
    ['America/Santiago', -3, '2027-09-05', '00:00', '2027-09-05 04:00:00', '01:00'],
  ])('%s: the skipped %s %s %s becomes the first minute after it', (zone, offset, date, time, stored, shown) => {
    givenSiteZone(zone, offset);
    expect(sitePartsToStored(date, time)).toBe(stored);
    expect(storedToSiteParts(stored)).toEqual({ date, time: shown });
  });

  test.each([-5, -4])('a time that happens twice is the first one (now UTC%d)', (offset) => {
    givenSiteZone('America/New_York', offset);
    expect(sitePartsToStored('2027-11-07', '01:30')).toBe('2027-11-07 05:30:00');
  });

  test.each([
    ['UTC', 0, '2027-07-01 00:00:00'],
    ['', 0, '2027-07-01 00:00:00'],
    ['', 7, '2027-06-30 17:00:00'],
    ['', 5.75, '2027-06-30 18:15:00'],
    ['', -3.5, '2027-07-01 03:30:00'],
    ['Asia/Ho_Chi_Minh', 7, '2027-06-30 17:00:00'],
  ])('a zone with no daylight saving keeps its offset (%s UTC%d)', (zone, offset, stored) => {
    givenSiteZone(zone, offset);
    expect(sitePartsToStored('2027-07-01', '00:00')).toBe(stored);
    expect(storedToSiteParts(stored)).toEqual({ date: '2027-07-01', time: '00:00' });
  });

  test('a zone missing from the date library keeps the site offset, whatever the viewer zone', () => {
    givenSiteZone('Mars/Olympus', -3);
    vi.spyOn(console, 'error').mockImplementation(() => {});
    expect(sitePartsToStored('2027-07-01', '00:00')).toBe('2027-07-01 03:00:00');
    expect(storedToSiteParts('2027-07-01 03:00:00')).toEqual({ date: '2027-07-01', time: '00:00' });
  });

  test('no date is null, and no time is midnight', () => {
    givenSiteZone('UTC', 0);
    expect(storedToSiteParts(null)).toEqual({ date: '', time: '' });
    expect(sitePartsToStored('', '10:00')).toBeNull();
    expect(sitePartsToStored('2027-03-01', '')).toBe('2027-03-01 00:00:00');
  });

  test.each([
    ['America/New_York', '2027-03-15', '00:00', '2027-03-14'],
    ['America/New_York', '2027-11-08', '00:00', '2027-11-07'],
    ['America/New_York', '2027-03-15', '10:00', '2027-03-15'],
    ['America/Santiago', '2027-09-05', '00:00', '2027-09-04'],
  ])('%s: a window ending %s %s last runs on %s', (zone, date, time, lastDay) => {
    givenSiteZone(zone, 0);
    expect(formatLastDayBefore(sitePartsToStored(date, time) as string)).toBe(lastDay);
  });
});
