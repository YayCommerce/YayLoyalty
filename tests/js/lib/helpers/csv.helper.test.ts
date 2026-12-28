import { describe, expect, it } from 'vitest';

import { csvField, toCsv } from '@/lib/helpers/csv.helper';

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

describe('toCsv @P-51', () => {
  const rows = [['a;b', 'a,b', 5]];

  it('writes commas unless told otherwise', () => {
    expect(toCsv(['x', 'y', 'z'], rows)).toBe('x,y,z\r\na;b,"a,b",5');
  });

  it('writes semicolons, and quotes a field that holds one', () => {
    expect(toCsv(['x', 'y', 'z'], rows, ';')).toBe('x;y;z\r\n"a;b";a,b;5');
  });

  it('writes a formula after a comma as text when the comma is not quoted', () => {
    expect(csvField('a,=1+1', ';')).toBe("a,'=1+1");
    expect(csvField('a,=1+1')).toBe('"a,=1+1"');
  });
});
