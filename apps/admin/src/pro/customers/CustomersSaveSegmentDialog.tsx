import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { __ } from '@wordpress/i18n';

import { toastApiError } from '@/lib/api/api';
import { Button, LoadingButton } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/custom/dialog';
import { Field, FieldContent, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { limitSegmentName, saveSegment, type SavedSegment } from './customer-segments.api';

/** The "Save current filters as segment" dialog: the name input and the save mutation only. */
export function CustomersSaveSegmentDialog({
  open,
  onOpenChange,
  filters,
  onSaved,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** The filters to save, built key-by-key by the caller so `search` cannot leak in. */
  filters: SavedSegment['filters'];
  /** Called with the full, server-confirmed list once a save succeeds. */
  onSaved: (list: SavedSegment[]) => void;
}) {
  const [name, setName] = useState('');

  const save = useMutation({
    mutationFn: () => saveSegment(name.trim(), filters),
    onSuccess: (list) => {
      onSaved(list);
      setName('');
      onOpenChange(false);
    },
    onError: async (err) => {
      // The dialog stays open with the typed name so the user can edit and retry.
      await toastApiError(err, __('Could not save the segment.', 'yayloyalty'));
    },
  });

  function handleOpenChange(next: boolean) {
    if (!next) {
      setName('');
    }
    onOpenChange(next);
  }

  function setLimitedName(input: HTMLInputElement) {
    const limited = limitSegmentName(input.value);

    if (limited !== input.value) {
      // Written here, not by React, which would send the caret to the end.
      const caret = input.selectionStart;
      input.value = limited;
      input.setSelectionRange(caret, caret);
    }
    setName(limited);
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{__('Save current filters as segment', 'yayloyalty')}</DialogTitle>
          <DialogDescription>
            {__('Balance range, Tier and Expiring soon are saved. Search is not.', 'yayloyalty')}
          </DialogDescription>
        </DialogHeader>

        <Field>
          <FieldLabel htmlFor="save-segment-name">{__('Segment name', 'yayloyalty')}</FieldLabel>
          <FieldContent>
            <Input
              id="save-segment-name"
              value={name}
              // Cutting while an input method composes a letter would break that letter.
              onChange={({ target, nativeEvent }) =>
                (nativeEvent as InputEvent).isComposing ? setName(target.value) : setLimitedName(target)
              }
              onCompositionEnd={({ currentTarget }) => setLimitedName(currentTarget)}
              placeholder={__('e.g. High balance', 'yayloyalty')}
            />
          </FieldContent>
        </Field>

        <DialogFooter>
          <Button variant="outline" onClick={() => handleOpenChange(false)} disabled={save.isPending}>
            {__('Cancel', 'yayloyalty')}
          </Button>
          <LoadingButton
            loading={save.isPending}
            onClick={() => save.mutate()}
            disabled={name.trim() === '' || save.isPending}
          >
            {__('Save', 'yayloyalty')}
          </LoadingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
