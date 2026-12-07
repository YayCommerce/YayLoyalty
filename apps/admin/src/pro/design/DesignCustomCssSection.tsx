import { useFormContext } from 'react-hook-form';

import { type Design } from '@/lib/schema/design.schema';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldContent, FieldDescription, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import {
  CUSTOM_CSS_FIELD_DESCRIPTION,
  CUSTOM_CSS_FIELD_LABEL,
  CUSTOM_CSS_REMOVED_TITLE,
  CUSTOM_CSS_SECTION_DESCRIPTION,
  CUSTOM_CSS_SECTION_TITLE,
} from '@/pages/settings/design-settings.copy';

/**
 * Pro. The merchant's custom CSS for the storefront. Printed only via `wp_add_inline_style`, never
 * interpolated into markup, or merchant CSS becomes an injection path.
 */
export function DesignCustomCssSection({ removedLines }: { removedLines: string[] }) {
  const { register } = useFormContext<Design>();

  return (
    <Card>
      <CardHeader>
        <CardTitle>{CUSTOM_CSS_SECTION_TITLE()}</CardTitle>
        <CardDescription>{CUSTOM_CSS_SECTION_DESCRIPTION()}</CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <Field>
          <FieldLabel htmlFor="design-custom-css">{CUSTOM_CSS_FIELD_LABEL()}</FieldLabel>
          <FieldContent>
            <Textarea id="design-custom-css" rows={6} {...register('custom_css.custom_css')} />
            <FieldDescription>{CUSTOM_CSS_FIELD_DESCRIPTION()}</FieldDescription>
            {removedLines.length > 0 && (
              <Alert variant="warning">
                <AlertTitle>{CUSTOM_CSS_REMOVED_TITLE()}</AlertTitle>
                <AlertDescription>
                  <pre className="font-mono text-xs break-all whitespace-pre-wrap">{removedLines.join('\n')}</pre>
                </AlertDescription>
              </Alert>
            )}
          </FieldContent>
        </Field>
      </CardContent>
    </Card>
  );
}
