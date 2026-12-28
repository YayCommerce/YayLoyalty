// @vitest-environment jsdom
import { getSettings, setSettings } from '@wordpress/date';
import React, { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type Picker = HTMLOutputElement & { pick: (date: Date) => void };

// The calendar's own behaviour is react-day-picker's: keep only the date it shows and the one it hands back.
vi.mock('@/components/ui/date-picker', () => ({
  DatePicker: ({ value, onValueChange }: { value?: Date; onValueChange: (date: Date) => void }) => (
    <output ref={(node) => void (node && ((node as Picker).pick = onValueChange))}>{value?.toDateString()}</output>
  ),
}));

import { ScheduleFields } from '@/components/ui/custom/schedule-fields';

describe('schedule fields on a daylight saving night @P-47', () => {
  const settings = getSettings();
  let root: Root;
  let stored: string | null;

  function Form({ startsAt }: { startsAt: string }) {
    const [value, setValue] = useState<string | null>(startsAt);
    stored = value;
    return <ScheduleFields startsAt={value} endsAt={null} onStartsAtChange={setValue} onEndsAtChange={() => {}} />;
  }

  const timeInput = () => document.querySelector('input') as HTMLInputElement;
  const shown = () => [document.querySelector('output')?.textContent, timeInput().value];

  // The first picker is Starts.
  const pickDate = (date: Date) => (document.querySelector('output') as Picker).pick(date);

  const given = (zone: string, startsAt: string) => {
    setSettings({ ...settings, timezone: { string: zone, offset: 0, offsetFormatted: '0', abbr: '' } });
    act(() => root.render(<Form startsAt={startsAt} />));
  };
  const type = (...times: string[]) => {
    for (const time of times) {
      act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(timeInput(), time);
        timeInput().dispatchEvent(new Event('input', { bubbles: true }));
      });
    }
  };
  const leave = () => act(() => void timeInput().dispatchEvent(new Event('focusout', { bubbles: true })));

  beforeEach(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    document.body.innerHTML = '<div></div>';
    root = createRoot(document.body.firstElementChild as Element);
  });

  afterEach(() => {
    act(() => root.unmount());
    setSettings(settings);
    vi.unstubAllGlobals();
  });

  it('keeps what is typed until the field is left, then shows the stored time', () => {
    given('America/New_York', '2027-03-14 05:00:00');
    type('02:00', '02:30');
    expect(shown()).toEqual(['Sun Mar 14 2027', '02:30']);
    leave();
    expect(shown()).toEqual(['Sun Mar 14 2027', '03:00']);
    expect(stored).toBe('2027-03-14 07:00:00');
  });

  it('does not run on to a later day while typing where the skipped hour ends the day', () => {
    given('America/Nuuk', '2027-03-27 02:00:00');
    type('23:00', '23:30');
    leave();
    expect(shown()).toEqual(['Sun Mar 28 2027', '00:00']);
    expect(stored).toBe('2027-03-28 01:00:00');

    // The date now showing is the base for the next edit.
    type('10:00');
    leave();
    expect(shown()).toEqual(['Sun Mar 28 2027', '10:00']);
  });

  it('gives the picked time back when the date moves off the day that skipped it', () => {
    given('America/Santiago', '2027-09-04 04:00:00');
    act(() => pickDate(new Date(2027, 8, 5)));
    expect(shown()).toEqual(['Sun Sep 05 2027', '01:00']);
    act(() => pickDate(new Date(2027, 8, 6)));
    expect(shown()).toEqual(['Mon Sep 06 2027', '00:00']);
  });

  it('starts again from a value set elsewhere', () => {
    given('America/New_York', '2027-03-14 05:00:00');
    type('02:30');
    leave();
    act(() => [...document.querySelectorAll('button')].find((button) => button.textContent === 'Clear')?.click());
    expect(stored).toBeNull();
    expect(document.querySelector('input')).toBeNull();
    act(() => pickDate(new Date(2027, 6, 1)));
    expect(shown()).toEqual(['Thu Jul 01 2027', '00:00']);
  });
});
