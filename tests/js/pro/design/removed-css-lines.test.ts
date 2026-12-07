import { describe, expect, test } from 'vitest';

import { removedCssLines } from '@/pro/design/removed-css-lines';

describe('removedCssLines @P-15', () => {
  test('lists each line the cleaning removed or changed, once', () => {
    const sent = [
      '@import url(https://fonts.example/x.css);',
      '.a {',
      '  color: red;',
      '  background: url(https://cdn.example/bg.png);',
      '}',
      '@import url(https://fonts.example/x.css);',
    ].join('\n');
    const saved = ['.a {', '  color: red;', '  ', '}'].join('\n');

    expect(removedCssLines(sent, saved)).toEqual([
      '@import url(https://fonts.example/x.css);',
      'background: url(https://cdn.example/bg.png);',
    ]);
  });

  test('returns nothing when the CSS came back unchanged', () => {
    const css = '.yayloyalty-launcher {\n  bottom: 96px;\n}\n\n';

    expect(removedCssLines(css, css.trim())).toEqual([]);
  });
});
