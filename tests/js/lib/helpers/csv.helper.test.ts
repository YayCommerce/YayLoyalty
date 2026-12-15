import { describe, expect, it } from 'vitest';

import { csvField, toCsv } from '@/lib/helpers/csv.helper';
import { parseImportCsv } from '@/pages/tools/tools-import.csv';

describe('csvField @BL-60', () => {
  it.each([
    ['=HYPERLINK("https://evil.example","Click")', `"'=HYPERLINK(""https://evil.example"",""Click"")"`],
    ['+cmd', "'+cmd"],
    ['-1+1', "'-1+1"],
    ['@SUM(A1)', "'@SUM(A1)"],
    ['\t=1+1', "'\t=1+1"],
    ['\r=1+1', `"'\r=1+1"`],
  ])('writes %j as text', (value, cell) => {
    expect(csvField(value)).toBe(cell);
  });

  it.each([
    [-50, '-50'],
    ['-50', '-50'],
    ['+50', '+50'],
    ['-1.5', '-1.5'],
    ["O'Brien", "O'Brien"],
    ['Nguyễn = An', 'Nguyễn = An'],
    ['', ''],
  ])('leaves %j as it is', (value, cell) => {
    expect(csvField(value)).toBe(cell);
  });

  it('is undone when the file is imported again', () => {
    const csv = toCsv(['email', 'points', 'note'], [['+tag@example.com', '-50', '-50 for a late return']]);

    expect(parseImportCsv(csv)).toMatchObject({
      rows: [{ email: '+tag@example.com', points: '-50', note: '-50 for a late return' }],
    });
  });
});
