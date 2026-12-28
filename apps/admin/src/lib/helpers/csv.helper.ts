import { dateI18n } from '@wordpress/date';

/** What a CSV file puts between fields: Excel writes semicolons in many locales. */
export type CsvSeparator = ',' | ';';

const SIGNED_NUMBER = /^[+-]\d+(\.\d+)?$/;

/**
 * Text a spreadsheet won't run as a formula: a quote goes before a formula character that starts the text, or
 * follows a separator, since Excel splits on `;` in many locales. A comma counts in a file split on `;`, where it
 * isn't quoted. A number such as -50 stays one.
 */
function escapeFormula(text: string, separator: CsvSeparator): string {
  if (SIGNED_NUMBER.test(text)) return text;

  const afterSeparator = separator === ';' ? /([,;\t\r\n]"*)(?=[=+\-@])/g : /([;\t\r\n]"*)(?=[=+\-@])/g;

  return text.replace(/^(?=[=+\-@\t\r])/, "'").replace(afterSeparator, "$1'");
}

/** One cell: formulas escaped, then quoted only when it needs it, doubling any embedded quotes — RFC 4180. */
export function csvField(value: string | number, separator: CsvSeparator = ','): string {
  const text = escapeFormula(String(value), separator);
  return text.includes(separator) || /["\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

/** A header line plus one line per row, every field through csvField(). */
export function toCsv(
  header: readonly string[],
  rows: readonly (readonly (string | number)[])[],
  separator: CsvSeparator = ',',
): string {
  const lines = [header, ...rows].map((fields) => fields.map((value) => csvField(value, separator)).join(separator));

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
