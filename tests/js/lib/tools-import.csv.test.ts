import { describe, expect, test } from 'vitest';

import { importIdForRows, MAX_IMPORT_ROWS, parseImportCsv, readCsvFile } from '@/pages/tools/tools-import.csv';

describe('parseImportCsv @P-8', () => {
  test('reads email, points and note in any order and case, with a BOM and CRLF', () => {
    const result = parseImportCsv(
      '\uFEFFPoints,Note,EMAIL\r\n100,"Moved, from old store",ann@example.com\r\n-5,,bob@example.com\r\n',
    );

    expect(result.error).toBeNull();
    expect(result.rows).toEqual([
      {
        row: 2,
        email: 'ann@example.com',
        points: '100',
        note: 'Moved, from old store',
        duplicate: false,
      },
      {
        row: 3,
        email: 'bob@example.com',
        points: '-5',
        note: '',
        duplicate: false,
      },
    ]);
  });

  test('keeps doubled quotes and line breaks inside a quoted field', () => {
    const { rows } = parseImportCsv('email,points,note\nann@example.com,10,"Said ""hi""\nthen left"');

    expect(rows[0].note).toBe('Said "hi"\nthen left');
  });

  test('marks a repeated email, in any case, as a duplicate of the first', () => {
    const { rows } = parseImportCsv('email,points\nann@example.com,10\nANN@example.com,20');

    expect(rows.map((row) => row.duplicate)).toEqual([false, true]);
  });

  test('skips blank lines but keeps the file line numbers', () => {
    const { rows } = parseImportCsv('email,points\n\nann@example.com,10\n,\n');

    expect(rows).toHaveLength(1);
    expect(rows[0].row).toBe(3);
  });

  test('refuses a file without email and points columns, an empty file, and one too large', () => {
    expect(parseImportCsv('mail,amount\nann@example.com,10').error).toBe('missing_columns');
    expect(parseImportCsv('').error).toBe('empty');
    expect(parseImportCsv('email,points\n').error).toBe('empty');
    expect(parseImportCsv('email,points\n' + 'a@b.co,1\n'.repeat(MAX_IMPORT_ROWS + 1)).error).toBe('too_many_rows');
  });
});

describe('importIdForRows @P-8', () => {
  const idOf = (text: string) => importIdForRows(parseImportCsv(text).rows);

  test('is a positive safe integer that survives a spreadsheet re-save', () => {
    const id = idOf('email,points\nann@example.com,10');

    expect(id).toBeGreaterThan(0);
    expect(Number.isSafeInteger(id)).toBe(true);
    expect(idOf('\uFEFF"email","points"\r\n"Ann@example.com","10"\r\n')).toBe(id);
  });

  test('changes when a row changes', () => {
    expect(idOf('email,points\nann@example.com,11')).not.toBe(idOf('email,points\nann@example.com,10'));
  });
});

describe('parseImportCsv with semicolons @P-51', () => {
  test('reads the same data as with commas, with a BOM, CRLF and empty columns at the end', () => {
    const comma = parseImportCsv('email,points,note\nann@example.com,100,Old shop\nbob@example.com,-5,');
    const semicolon = parseImportCsv(
      '\uFEFFemail;points;note;;\r\nann@example.com;100;Old shop;;\r\nbob@example.com;-5;;;\r\n;;;;\r\n',
    );

    expect(comma).toMatchObject({ separator: ',', error: null });
    expect(semicolon).toMatchObject({ separator: ';', error: null });
    expect(semicolon.rows).toEqual(comma.rows);
    expect(importIdForRows(semicolon.rows)).toBe(importIdForRows(comma.rows));
  });

  test.each([',', ';'])('keeps a quoted note whole when fields are split on %s', (separator) => {
    const text = [
      ['email', 'points', 'note'],
      ['ann@example.com', '10', '"Tết; tặng, thêm"'],
    ];
    const { rows } = parseImportCsv(text.map((fields) => fields.join(separator)).join('\n'));

    expect(rows).toMatchObject([{ email: 'ann@example.com', points: '10', note: 'Tết; tặng, thêm' }]);
  });

  test('still reads a comma file with commas when a column name or a note holds a semicolon', () => {
    const result = parseImportCsv('id;ref,points,email,note\n7;x,10,ann@example.com,a;b');

    expect(result).toMatchObject({
      separator: ',',
      rows: [{ email: 'ann@example.com', points: '10', note: 'a;b' }],
    });
  });

  test.each(['email\tpoints\nann@example.com\t10', 'mail;amount\nann@example.com;10'])('refuses %j', (text) => {
    expect(parseImportCsv(text).error).toBe('missing_columns');
  });

  test("drops the errors file's formula guard from points and email, not from a note", () => {
    const { rows } = parseImportCsv("email;points;note\n'+ann@example.com;'-1000;'+ bonus\n'bob@example.com;5;");

    expect(rows).toMatchObject([
      { email: '+ann@example.com', points: '-1000', note: "'+ bonus" },
      { email: "'bob@example.com", points: '5' },
    ]);
  });
});

describe('a file not saved as UTF-8 @P-51', () => {
  const parse = async (text: string, encoding: BufferEncoding = 'latin1') => {
    const { text: read, isUtf8 } = await readCsvFile(new File([Buffer.from(text, encoding)], 'points.csv'));
    return parseImportCsv(read, isUtf8);
  };

  test.each([',', ';'])('is refused for damaged letters in a note or an email, split on %s', async (separator) => {
    const file = (...fields: string[]) => `email${separator}points${separator}note\n${fields.join(separator)}`;

    expect((await parse(file('ann@example.com', '5', 'Grüße'))).error).toBe('unreadable');
    expect((await parse(file('jörg@example.com', '5', ''))).error).toBe('unreadable');
    expect((await parse(file('ann@example.com', '5', 'Hello'))).error).toBeNull();
  });

  test('imports when only a column the import does not use is damaged', async () => {
    const result = await parse('name;email;points;größe\nJörg;ann@example.com;5;ü');

    expect(result).toMatchObject({ error: null, rows: [{ email: 'ann@example.com', points: '5', note: '' }] });
  });

  test('a UTF-8 file whose own data holds a replacement character still imports', async () => {
    const result = await parse('email,points,note\nann@example.com,5,Gr\uFFFD\uFFFDe', 'utf8');

    expect(result).toMatchObject({ error: null, rows: [{ note: 'Gr\uFFFD\uFFFDe' }] });
  });
});
