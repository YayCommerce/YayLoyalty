import { addFilter, removeFilter } from '@wordpress/hooks';
import { _n, resetLocaleData } from '@wordpress/i18n';
import { beforeAll, describe, expect, test } from 'vitest';
import { keepEnglishRuleForUntranslatedPlurals } from '@/lib/untranslated-plurals';

const RUSSIAN = 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2);';

const load = (pluralForms: string, messages: Record<string, string[]> = {}) =>
  resetLocaleData({ '': { plural_forms: pluralForms }, ...messages }, 'yayloyalty');
const errors = (count: number) => _n('%d error', '%d errors', count, 'yayloyalty');

describe('counted messages in another language @P-53', () => {
  beforeAll(keepEnglishRuleForUntranslatedPlurals);

  test('an untranslated one follows the English rule', () => {
    load('nplurals=1; plural=0;');
    expect([0, 1, 2].map(errors)).toEqual(['%d errors', '%d error', '%d errors']);

    load(RUSSIAN);
    expect([1, 21].map(errors)).toEqual(['%d error', '%d errors']);
  });

  test("a translated one follows the language's rule", () => {
    load(RUSSIAN, { '%d error': ['%d ошибка', '%d ошибки', '%d ошибок'] });
    expect([1, 3, 5, 21].map(errors)).toEqual(['%d ошибка', '%d ошибки', '%d ошибок', '%d ошибка']);
  });

  test('a form left empty follows the English rule', () => {
    load(RUSSIAN, { '%d error': ['', '%d ошибки', '%d ошибок'] });
    expect([1, 3, 21].map(errors)).toEqual(['%d error', '%d ошибки', '%d errors']);
  });

  test("another plugin's wording is kept", () => {
    load('nplurals=1; plural=0;');
    addFilter('i18n.ngettext', 'test/wording', () => '%d problems');
    expect(errors(2)).toBe('%d problems');
    removeFilter('i18n.ngettext', 'test/wording');
  });

  test('a translation that reads like the English singular is kept', () => {
    load('nplurals=1; plural=0;', { '%d email': ['%d email'] });
    expect(_n('%d email', '%d emails', 2, 'yayloyalty')).toBe('%d email');
  });
});
