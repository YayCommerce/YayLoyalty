import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { Controller, useFormContext } from 'react-hook-form';

import type { Design } from '@/lib/schema/design.schema';
import { cn } from '@/lib/utils';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

type Visibility = Design['visibility'];
type VisibilityToggle = { [K in keyof Visibility]: Visibility[K] extends boolean ? K : never }[keyof Visibility];

const toggleId = (name: VisibilityToggle) => `design-visibility-${name.replaceAll('_', '-')}`;

/** One storefront spot: its icon, name and line, the control on the right, and what it reveals below. */
export function VisibilityRow({
  icon: Icon,
  title,
  description,
  htmlFor,
  control,
  children,
}: {
  icon: LucideIcon;
  title: string;
  description: string;
  htmlFor?: string;
  control: ReactNode;
  children?: ReactNode;
}) {
  return (
    <div className="flex flex-col gap-3 px-6 py-4">
      <div className="flex flex-wrap items-center gap-x-3.5 gap-y-3 sm:flex-nowrap sm:items-start">
        <span className="bg-muted text-muted-foreground flex size-9 shrink-0 items-center justify-center rounded-lg">
          <Icon className="size-4.5" aria-hidden />
        </span>
        <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-3.5 gap-y-3 max-sm:contents">
          <Label htmlFor={htmlFor} className="min-w-40 flex-1 flex-col items-start gap-0.5 font-normal">
            <span className="text-sm font-medium">{title}</span>
            <span className="text-muted-foreground text-[13px] leading-snug">{description}</span>
          </Label>
          <div className="flex shrink-0 flex-wrap gap-2">{control}</div>
        </div>
      </div>
      {children && <div className="flex flex-col gap-3 sm:ps-12.5">{children}</div>}
    </div>
  );
}

/** A row's on/off switch, labelled by the row it sits in. */
export function VisibilitySwitch({ name }: { name: VisibilityToggle }) {
  const { control } = useFormContext<Design>();

  return (
    <Controller
      control={control}
      name={`visibility.${name}`}
      render={({ field }) => (
        <Switch id={toggleId(name)} size="sm" checked={field.value} onCheckedChange={field.onChange} />
      )}
    />
  );
}

/** An on/off setting inside a row: a checkbox, boxed as a chip or plain with a line under its label. */
export function VisibilityCheckbox({
  name,
  label,
  description,
  chip = false,
}: {
  name: VisibilityToggle;
  label: string;
  description?: string;
  chip?: boolean;
}) {
  const { control } = useFormContext<Design>();
  const id = toggleId(name);

  return (
    <Controller
      control={control}
      name={`visibility.${name}`}
      render={({ field }) => (
        <Label
          htmlFor={id}
          className={cn(
            'cursor-pointer items-start gap-2.5 text-[13px] font-normal',
            chip &&
              'bg-background has-data-[state=checked]:border-primary/40 has-data-[state=checked]:bg-primary/5 items-center rounded-lg border px-3 py-1.5',
          )}
        >
          <Checkbox id={id} checked={field.value} onCheckedChange={(checked) => field.onChange(checked === true)} />
          <span className="flex flex-col gap-0.5">
            <span className={cn(!chip && 'font-medium')}>{label}</span>
            {description && <span className="text-muted-foreground leading-snug">{description}</span>}
          </span>
        </Label>
      )}
    />
  );
}
