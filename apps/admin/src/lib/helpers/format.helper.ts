import { dateI18n, getSettings, humanTimeDiff, date as siteDate } from '@wordpress/date';

/**
 * A stored UTC datetime, or a Date, in the site's date format. A string is
 * parsed as UTC here rather than handed to dateI18n, which reads a bare
 * string as browser-local and so shifts a midnight instant to the previous
 * day for any viewer east of the site zone. `format` overrides the site's date format.
 */
export function formatWPDate(date: Date | string | undefined, format?: string) {
  const { formats } = getSettings();
  return dateI18n(format ?? formats.date, typeof date === 'string' ? utcToDate(date) : date);
}

/** The date `days` days from now, in the site's date format. */
export function formatDaysFromNow(days: number) {
  return formatWPDate(new Date(Date.now() + days * 86_400_000));
}

/** "2 days ago" for a stored UTC datetime. Parsed as UTC explicitly: a bare new Date() reads it as local. */
export function formatWPRelativeDate(date: string) {
  return humanTimeDiff(utcToDate(date));
}

/** A stored UTC datetime in the site's date format; the same as formatWPDate(), typed for strings only. */
export function formatStoredDate(utc: string) {
  return formatWPDate(utc);
}

/** A stored UTC MySQL datetime as a Date; the one parsing rule. */
export function utcToDate(utc: string): Date {
  return new Date(utc.replace(' ', 'T') + 'Z');
}

/** A Date as a stored UTC MySQL datetime; the inverse of utcToDate(). Defaults to now. */
export function dateToStored(date: Date = new Date()): string {
  return date.toISOString().slice(0, 19).replace('T', ' ');
}

/**
 * Formats a site-calendar date without a timezone shift: dateI18n reads a
 * bare date as browser-local midnight, which moves it a day; pinning to
 * noon UTC keeps the day the server meant.
 */
export function formatWPDay(day: string, format?: string) {
  const { formats } = getSettings();
  return dateI18n(format ?? formats.date, `${day}T12:00:00Z`, 'UTC');
}

/** A stored UTC datetime, or a Date, in the site's time format; strings are parsed as UTC, as in formatWPDate(). */
export function formatWPTime(date: Date | string) {
  const { formats } = getSettings();
  return dateI18n(formats.time, typeof date === 'string' ? utcToDate(date) : date);
}

/** The store currency code (`get_woocommerce_currency()`), e.g. USD. */
export function storeCurrency(): string {
  return window.yayLoyaltyMeta.wcMeta.currency_data.currency;
}

/** The store currency symbol, already HTML-decoded, e.g. ₫. */
export function storeCurrencySymbol(): string {
  return window.yayLoyaltyMeta.wcMeta.currency_data.symbol;
}

/** The store currency's decimals (`wc_get_price_decimals()`), the precision every money figure rounds to. */
export function currencyDecimals(): number {
  return window.yayLoyaltyMeta.wcMeta.currency_data.num_decimals;
}

/** Decimal places for an amount in `currency`: the store's for its own currency, else 2, since the admin knows no other's. */
export function decimalsFor(currency: string): number {
  return currency === storeCurrency() ? currencyDecimals() : 2;
}

/** A number with the store's price separators, at exactly `decimals` places: points use the same separators as money. */
export function formatStoreNumber(value: number, decimals: number): string {
  const { thousand_sep, decimal_sep } = window.yayLoyaltyMeta.wcMeta.currency_data;

  // Split before grouping so the separator applies at any number of decimals
  // and grouping never reaches the fraction.
  const [whole, fraction] = Math.abs(value).toFixed(decimals).split('.');
  const sign = value < 0 && Number(`${whole}.${fraction ?? 0}`) !== 0 ? '-' : '';
  const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, thousand_sep);

  return `${sign}${grouped}${fraction === undefined ? '' : `${decimal_sep}${fraction}`}`;
}

/** A rate like 1, 1.5 or 0.004 with the store's separators: up to `maxDecimals` places, trailing zeros dropped. */
export function formatStoreDecimal(value: number, maxDecimals: number): string {
  const fixed = value.toFixed(maxDecimals);
  const places = fixed.includes('.') ? fixed.replace(/0+$/, '').split('.')[1].length : 0;

  return formatStoreNumber(value, places);
}

/** A percentage like "12.5%" with the store's separators: up to `maxDecimals` places. */
export function formatPercent(value: number, maxDecimals: number): string {
  return `${formatStoreDecimal(value, maxDecimals)}%`;
}

/**
 * A money amount in the store's currency format. Formats only: pass a value
 * already rounded by its owner, since `toFixed`
 * rounds the binary float and can land a half-cent the wrong way.
 */
export function formatWPCurrency(price: string | number) {
  if (typeof price === 'string') {
    price = parseFloat(price);
  }

  const { symbol, position, num_decimals } = window.yayLoyaltyMeta.wcMeta.currency_data;
  const formattedPrice = formatStoreNumber(price, num_decimals);

  switch (position) {
    case 'left':
      return `${symbol}${formattedPrice}`;
    case 'right':
      return `${formattedPrice}${symbol}`;
    case 'left_space':
      return `${symbol} ${formattedPrice}`;
    case 'right_space':
      return `${formattedPrice} ${symbol}`;
    default:
      return `${formattedPrice}`;
  }
}

/**
 * An instant in the site's zone, in a PHP date format. WordPress's zone data can lack a zone PHP knows, and then
 * reads it as the browser's; the abbreviation is empty there, and today's site offset stands in.
 */
function formatSiteTime(format: string, at: Date): string {
  const { string, offset } = getSettings().timezone;

  return string && !siteDate('T', at) ? dateI18n(format, at, Number(offset)) : siteDate(format, at);
}

/** Site time minus UTC at an instant, in ms. */
function siteOffsetMs(utcMs: number): number {
  return utcToDate(formatSiteTime('Y-m-d H:i:s', new Date(utcMs))).getTime() - utcMs;
}

/** A stored UTC datetime as the site-local { date, time } pair a date picker and time input take; null in, empty parts out. */
export function storedToSiteParts(stored: string | null): { date: string; time: string } {
  if (!stored) {
    return { date: '', time: '' };
  }

  const at = utcToDate(stored);

  return { date: formatSiteTime('Y-m-d', at), time: formatSiteTime('H:i', at) };
}

/**
 * Reverse of storedToSiteParts, at the offset in force on that date; no date is null, no time is midnight.
 * A time a daylight saving change skips becomes the first minute after it; one that happens twice is the first.
 */
export function sitePartsToStored(date: string, time: string): string | null {
  if (!date) {
    return null;
  }

  const wallMs = utcToDate(`${date} ${time || '00:00'}:00`).getTime();
  const offsetBefore = siteOffsetMs(wallMs - 86_400_000);
  const offsetAfter = siteOffsetMs(wallMs + 86_400_000);

  // The larger offset gives the earlier instant.
  const exactMs = [Math.max(offsetBefore, offsetAfter), Math.min(offsetBefore, offsetAfter)]
    .map((offset) => wallMs - offset)
    .find((ms) => ms + siteOffsetMs(ms) === wallMs);

  if (exactMs !== undefined) {
    return dateToStored(new Date(exactMs));
  }

  let utcMs = wallMs - offsetAfter;

  while (siteOffsetMs(utcMs) !== offsetAfter) {
    utcMs += 60_000;
  }

  return dateToStored(new Date(utcMs));
}

/** The last day a window with this exclusive end runs, in the site's date format. */
export function formatLastDayBefore(endsAt: string): string {
  return formatWPDate(new Date(utcToDate(endsAt).getTime() - 60_000));
}
