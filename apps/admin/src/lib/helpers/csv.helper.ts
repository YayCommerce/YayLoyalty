import { dateI18n } from '@wordpress/date';

/** What makes a spreadsheet read a cell as a formula. Mirrors `AccountHistoryCsv::cell()`. */
const FORMULA_START = /^[=+\-@\t\r]/;
const SIGNED_NUMBER = /^[+-]\d+(\.\d+)?$/;

/** Text a spreadsheet won't run as a formula: a leading quote marks it as text. A number such as -50 stays one. */
function escapeFormula(text: string): string {
  return FORMULA_START.test(text) && !SIGNED_NUMBER.test(text) ? `'${text}` : text;
}

/** Undoes escapeFormula(), for a file this app exported and the merchant imports again. */
export function unescapeFormula(text: string): string {
  return text.startsWith("'") && FORMULA_START.test(text.slice(1)) ? text.slice(1) : text;
}

/** One cell: formulas escaped, then quoted only when it needs it, doubling any embedded quotes — RFC 4180. */
export function csvField(value: string | number): string {
  const text = escapeFormula(String(value));
  return /[",\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

/** A header line plus one line per row, every field through csvField(). */
export function toCsv(header: readonly string[], rows: readonly (readonly (string | number)[])[]): string {
  const lines = [header, ...rows].map((fields) => fields.map(csvField).join(','));

  // CRLF: RFC 4180's line ending, and what Excel expects.
  return lines.join('\r\n');
}

/** Saves `content` as `<prefix>-<YYYY-MM-DD>.csv`, today in the site time zone. */
export function downloadCsv(prefix: string, content: string): void {
  // UTF-8 BOM so Excel (still the most common opener) detects the encoding
  // instead of mis-rendering non-ASCII names.
  const blob = new Blob(['\uFEFF', content], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);

  const link = document.createElement('a');
  link.href = url;
  link.download = `${prefix}-${dateI18n('Y-m-d', new Date())}.csv`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}
