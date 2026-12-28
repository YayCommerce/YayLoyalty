import { addFilter } from '@wordpress/hooks';
import { getLocaleData } from '@wordpress/i18n';

/**
 * Reads an untranslated counted message by the English rule. `_n` picks between its two English
 * texts by the site language's rule, which gives "2 error" in Vietnamese.
 */
export function keepEnglishRuleForUntranslatedPlurals() {
  addFilter(
    'i18n.ngettext_yayloyalty',
    'yayloyalty/untranslated-plurals',
    (translation: string, single: string, plural: string, number: number) => {
      const isEnglish = translation === single || translation === plural;
      const forms = getLocaleData('yayloyalty')?.[single];
      if (!isEnglish || (Array.isArray(forms) && forms.includes(translation))) return translation;

      return number === 1 ? single : plural;
    },
  );
}
