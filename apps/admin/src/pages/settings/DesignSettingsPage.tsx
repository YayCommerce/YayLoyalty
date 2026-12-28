import { useState } from 'react';
import { zodResolver } from '@hookform/resolvers/zod';
import { FormProvider, useForm } from 'react-hook-form';
import { toast } from 'sonner';

import { toastApiError } from '@/lib/api/api';
import { IS_PRO_BUILD } from '@/lib/is-pro-build';
import { useDesignQuery, useResetDesignMutation, useSaveDesignMutation } from '@/lib/queries/design.queries';
import { designSchema } from '@/lib/schema/design.schema';
import { useEditorSave } from '@/hooks/useEditorSave';
import { Button, LoadingButton } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ConfirmDialog } from '@/components/ui/custom/confirm-dialog';
import { UnsavedChangeDialog } from '@/components/ui/custom/unsaved-changed-dialog';
import { ProGate } from '@/components/pro/ProGate';
import { DesignCustomCssSection, DesignPanelSection, removedCssLines } from '@/pro';
import {
  CANCEL_LABEL,
  CUSTOM_CSS_SECTION_TITLE,
  CUSTOM_CSS_SECTION_UPSELL,
  PANEL_SECTION_TITLE,
  PANEL_SECTION_UPSELL,
  RESET_CONFIRM_LABEL,
  RESET_ERROR_FALLBACK,
  RESET_WHOLE_TAB_BUTTON_LABEL,
  RESET_WHOLE_TAB_CONFIRM_DESCRIPTION,
  RESET_WHOLE_TAB_CONFIRM_TITLE,
  RESET_WHOLE_TAB_SUCCESS_TOAST,
  SAVE_BUTTON_LABEL,
  SAVE_ERROR_FALLBACK,
  SAVE_SUCCESS_TOAST,
} from './design-settings.copy';
import { DesignFormValues, designToFormValues } from './design-settings.form';
import { DesignLauncherPreview } from './DesignLauncherPreview';
import { DesignLauncherSection } from './DesignLauncherSection';
import { DesignVisibilitySection } from './DesignVisibilitySection';

const cssLinesRemoved: typeof removedCssLines = IS_PRO_BUILD ? removedCssLines : () => [];

/** Lite's place for a Pro design section: the same card as an upsell, with no input. */
function DesignUpsellCard({ title, description }: { title: string; description: string }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>{title}</CardTitle>
        <CardDescription>{description}</CardDescription>
      </CardHeader>
      <CardContent>
        <ProGate />
      </CardContent>
    </Card>
  );
}

/**
 * The Design tab: form wiring, layout and save/reset/leave-guard state only.
 * Every field lives in its own section, which reads and writes through
 * `useFormContext` and takes no props, except the lines Custom CSS lost on its last save.
 */
export default function DesignSettingsPage() {
  const designQuery = useDesignQuery();
  const saveMutation = useSaveDesignMutation();
  const resetMutation = useResetDesignMutation();
  const [resetOpen, setResetOpen] = useState(false);
  const [cssRemoved, setCssRemoved] = useState<string[]>([]);

  // `values` (not defaultValues) + keepDirtyValues: a refetch re-seeds the form without
  // clobbering a field mid-edit, same reasoning as CampaignEditor.
  const form = useForm<DesignFormValues>({
    resolver: zodResolver(designSchema),
    values: designToFormValues(designQuery.data),
    resetOptions: { keepDirtyValues: true },
  });

  // form.reset() merges resetOptions, so without this override keepDirtyValues would also keep
  // every edited field over what the server just returned (its sanitised save, or the defaults).
  const replaceAllValues = { keepDirtyValues: false };

  // Reset before resolving so the leave guard does not re-trip. listPath null: the page stays on its route.
  const { handleSave, leaveDialogProps } = useEditorSave(
    form,
    async (values) => {
      try {
        const saved = await saveMutation.mutateAsync(values);
        setCssRemoved(cssLinesRemoved(values.custom_css.custom_css, saved.custom_css.custom_css));
        form.reset(designToFormValues(saved), replaceAllValues);
        toast.success(SAVE_SUCCESS_TOAST());
        return true;
      } catch (error) {
        await toastApiError(error, SAVE_ERROR_FALLBACK());
        return false;
      }
    },
    { listPath: null },
  );

  // Every group comes back, including Pro ones a Lite build cannot see, so the whole form is replaced.
  async function handleResetWholeTab() {
    try {
      const returned = await resetMutation.mutateAsync();
      form.reset(designToFormValues(returned), replaceAllValues);
      setCssRemoved([]);
      toast.success(RESET_WHOLE_TAB_SUCCESS_TOAST());
      setResetOpen(false);
    } catch (error) {
      await toastApiError(error, RESET_ERROR_FALLBACK());
    }
  }

  return (
    <>
      <FormProvider {...form}>
        <form
          onSubmit={handleSave}
          className="flex flex-col gap-4 xl:grid xl:grid-cols-[minmax(0,1fr)_24rem] xl:items-start"
        >
          <DesignLauncherSection />
          <div className="w-full xl:sticky xl:top-25.5 xl:col-start-2 xl:row-span-5 xl:row-start-1">
            <DesignLauncherPreview />
          </div>
          <DesignVisibilitySection />

          {IS_PRO_BUILD ? (
            <DesignPanelSection />
          ) : (
            <DesignUpsellCard title={PANEL_SECTION_TITLE()} description={PANEL_SECTION_UPSELL()} />
          )}
          {IS_PRO_BUILD ? (
            <DesignCustomCssSection removedLines={cssRemoved} />
          ) : (
            <DesignUpsellCard title={CUSTOM_CSS_SECTION_TITLE()} description={CUSTOM_CSS_SECTION_UPSELL()} />
          )}

          <div className="flex items-center justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => setResetOpen(true)}>
              {RESET_WHOLE_TAB_BUTTON_LABEL()}
            </Button>
            <LoadingButton
              type="submit"
              loading={saveMutation.isPending}
              disabled={!form.formState.isDirty || saveMutation.isPending}
            >
              {SAVE_BUTTON_LABEL()}
            </LoadingButton>
          </div>
        </form>
      </FormProvider>

      <UnsavedChangeDialog {...leaveDialogProps} />

      <ConfirmDialog
        open={resetOpen}
        onOpenChange={setResetOpen}
        title={RESET_WHOLE_TAB_CONFIRM_TITLE()}
        description={RESET_WHOLE_TAB_CONFIRM_DESCRIPTION()}
        confirmLabel={RESET_CONFIRM_LABEL()}
        cancelLabel={CANCEL_LABEL()}
        variant="destructive"
        isLoading={resetMutation.isPending}
        onConfirm={handleResetWholeTab}
      />
    </>
  );
}
