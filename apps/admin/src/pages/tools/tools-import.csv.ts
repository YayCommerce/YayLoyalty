import type { ImportRowInput } from '@/lib/api/tools.api';
import type { CsvSeparator } from '@/lib/helpers/csv.helper';

/** The most rows one import file may hold. */
export const MAX_IMPORT_ROWS = 50_000;

export interface ImportCsvRow extends ImportRowInput {
  /** The email appears on an earlier row too; only the first is imported. */
  duplicate: boolean;
}

/** What reading a file as UTF-8 leaves for each letter saved in another encoding. */
const UNREADABLE = '\uFFFD';

export type ImportCsvError = 'empty' | 'missing_columns' | 'too_many_rows' | 'unreadable';

export type ImportCsvResult =
  { rows: ImportCsvRow[]; separator: CsvSeparator; error: null } | { error: ImportCsvError };

/** Splits RFC 4180 text into records: quoted fields may hold separators, doubled quotes and line breaks. */
function records(text: string, separator: CsvSeparator, max = Infinity): string[][] {
  const out: string[][] = [];
  let record: string[] = [];
  let field = '';
  let quoted = false;

  for (let i = 0; i < text.length && out.length < max; i++) {
    const char = text[i];

    if (quoted) {
      if (char === '"' && text[i + 1] === '"') {
        field += '"';
        i++;
      } else if (char === '"') {
        quoted = false;
      } else {
        field += char;
      }
    } else if (char === '"') {
      quoted = true;
    } else if (char === separator) {
      record.push(field);
      field = '';
    } else if (char === '\n' || char === '\r') {
      if (char === '\r' && text[i + 1] === '\n') i++;
      record.push(field);
      out.push(record);
      record = [];
      field = '';
    } else {
      field += char;
    }
  }

  if (out.length < max && (field !== '' || record.length > 0)) {
    record.push(field);
    out.push(record);
  }

  return out;
}

/** Column names, trimmed and in lower case. */
const columnNames = (header: string[] = []) => header.map((name) => name.trim().toLowerCase());

/** The value without the quote csvField() puts before a formula character, as in an errors file's '-1,000. */
const withoutGuard = (value = '') => value.trim().replace(/^'(?=[=+\-@])/, '');

/** Whether the first row, split on `separator`, names the email and points columns. */
function hasRequiredColumns(csv: string, separator: CsvSeparator): boolean {
  const names = columnNames(records(csv, separator, 1)[0]);
  return names.includes('email') && names.includes('points');
}

/** The file's text, and whether its bytes are UTF-8: a UTF-8 file may hold a U+FFFD of its own. */
export async function readCsvFile(file: File): Promise<{ text: string; isUtf8: boolean }> {
  const text = await file.text();
  if (!text.includes(UNREADABLE)) return { text, isUtf8: true };

  const bytes = await file.arrayBuffer();
  try {
    new TextDecoder('utf-8', { fatal: true }).decode(bytes);
    return { text, isUtf8: true };
  } catch {
    return { text, isUtf8: false };
  }
}

/**
 * The CSV's `email`, `points` and optional `note` columns, in any order and case, as rows to preview.
 * Semicolons are tried only when commas don't find the columns, so a comma file is never read as anything else.
 */
export function parseImportCsv(text: string, isUtf8 = true): ImportCsvResult {
  const csv = text.replace(/^\uFEFF/, '');
  const separator = hasRequiredColumns(csv, ',') || !hasRequiredColumns(csv, ';') ? ',' : ';';
  const all = records(csv, separator);
  const header = columnNames(all[0]);
  const emailAt = header.indexOf('email');
  const pointsAt = header.indexOf('points');
  const noteAt = header.indexOf('note');

  if (all.length === 0) return { error: 'empty' };
  if (emailAt < 0 || pointsAt < 0) return { error: 'missing_columns' };

  const seen = new Set<string>();
  const rows: ImportCsvRow[] = [];

  all.slice(1).forEach((fields, index) => {
    if (fields.every((value) => value.trim() === '')) return;

    const email = withoutGuard(fields[emailAt]);
    const key = email.toLowerCase();

    rows.push({
      row: index + 2,
      email,
      points: withoutGuard(fields[pointsAt]),
      note: noteAt < 0 ? '' : (fields[noteAt] ?? '').trim(),
      duplicate: seen.has(key),
    });
    seen.add(key);
  });

  if (rows.length === 0) return { error: 'empty' };
  if (rows.length > MAX_IMPORT_ROWS) return { error: 'too_many_rows' };
  if (!isUtf8 && rows.some((row) => row.email.includes(UNREADABLE) || row.note.includes(UNREADABLE))) {
    return { error: 'unreadable' };
  }

  return { rows, separator, error: null };
}

/**
 * The import's id: a 53-bit hash (cyrb53) of the parsed rows, never 0. Rows, not the file's text,
 * so a file re-saved by a spreadsheet (line endings, quoting, a BOM) keeps its id.
 */
export function importIdForRows(rows: ImportCsvRow[]): number {
  const text = rows.map((row) => [row.email.toLowerCase(), row.points, row.note].join('\u0000')).join('\n');
  let h1 = 0xdeadbeef;
  let h2 = 0x41c6ce57;

  for (let i = 0; i < text.length; i++) {
    const code = text.charCodeAt(i);
    h1 = Math.imul(h1 ^ code, 2654435761);
    h2 = Math.imul(h2 ^ code, 1597334677);
  }

  h1 = Math.imul(h1 ^ (h1 >>> 16), 2246822507) ^ Math.imul(h2 ^ (h2 >>> 13), 3266489909);
  h2 = Math.imul(h2 ^ (h2 >>> 16), 2246822507) ^ Math.imul(h1 ^ (h1 >>> 13), 3266489909);

  return 4294967296 * (2097151 & h2) + (h1 >>> 0) || 1;
}
