import { ReactNode } from 'react';

/**
 * One label + control row for a built-in's in-place config form. A plain
 * grid, not components/ui/field.tsx: its conditional `has-[...]:items-start`
 * fought the fixed label column and produced uneven row gaps.
 */
export function ConfigField({
  label,
  description,
  error,
  children,
}: {
  label: string;
  description?: string;
  /** Shown in place of the description while the value can't be saved. */
  error?: string;
  children: ReactNode;
}) {
  return (
    <div className="grid grid-cols-1 items-start gap-x-5 gap-y-1.5 sm:grid-cols-[14rem_1fr]">
      <span className="text-sm font-medium sm:pt-2">{label}</span>
      <div className="flex flex-col gap-1.5">
        {children}
        {error ? (
          <p className="text-destructive text-xs">{error}</p>
        ) : (
          description && <p className="text-muted-foreground text-xs">{description}</p>
        )}
      </div>
    </div>
  );
}
