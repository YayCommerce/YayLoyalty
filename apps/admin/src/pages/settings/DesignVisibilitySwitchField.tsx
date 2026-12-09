import type { ReactNode } from 'react';
import { Controller, useFormContext } from 'react-hook-form';

import type { Design } from '@/lib/schema/design.schema';
import { Field, FieldContent, FieldDescription, FieldLabel, FieldLegend, FieldSet } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';

type Visibility = Design['visibility'];
export type VisibilityToggle = { [K in keyof Visibility]: Visibility[K] extends boolean ? K : never }[keyof Visibility];

/** One on/off visibility setting with its label. */
export function VisibilitySwitchField({
  name,
  label,
  description,
  disabled = false,
}: {
  name: VisibilityToggle;
  label: string;
  description?: string;
  disabled?: boolean;
}) {
  const { control } = useFormContext<Design>();
  const id = `design-visibility-${name.replaceAll('_', '-')}`;

  return (
    <Field data-disabled={disabled || undefined}>
      <FieldLabel htmlFor={id}>{label}</FieldLabel>
      <FieldContent>
        <Controller
          control={control}
          name={`visibility.${name}`}
          render={({ field }) => (
            <Switch
              id={id}
              className="w-11!"
              checked={field.value}
              disabled={disabled}
              onCheckedChange={field.onChange}
            />
          )}
        />
        {description && <FieldDescription>{description}</FieldDescription>}
      </FieldContent>
    </Field>
  );
}

/** The Visibility switches of one storefront spot, under its name. */
export function VisibilityGroup({ title, children }: { title: string; children: ReactNode }) {
  return (
    <FieldSet className="gap-4">
      <FieldLegend variant="label">{title}</FieldLegend>
      {children}
    </FieldSet>
  );
}
