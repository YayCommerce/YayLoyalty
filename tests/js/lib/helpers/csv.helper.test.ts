import { describe, expect, it } from 'vitest';

import { csvField } from '@/lib/helpers/csv.helper';

describe('csvField @BL-60', () => {
  it.each([
    ['=HYPERLINK("https://evil.example","Click")', `"'=HYPERLINK(""https://evil.example"",""Click"")"`],
    ['+cmd', "'+cmd"],
    ['-1+1', "'-1+1"],
    ['@SUM(A1)', "'@SUM(A1)"],
    ['\t=1+1', "'\t'=1+1"],
    ['\r=1+1', `"'\r'=1+1"`],
    ['An;=1+1', "An;'=1+1"],
    ['An;"=1+1"', `"An;""'=1+1"""`],
    ['An\n@SUM(A1)', `"An\n'@SUM(A1)"`],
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
    ['Moved; was -5', 'Moved; was -5'],
    ['', ''],
  ])('leaves %j as it is', (value, cell) => {
    expect(csvField(value)).toBe(cell);
  });
});
