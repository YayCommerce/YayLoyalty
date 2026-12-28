import { useState } from 'react';
import { getSettings } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';

import {
  formatLastDayBefore,
  formatWPDate,
  formatWPTime,
  sitePartsToStored,
  storedToSiteParts,
} from '@/lib/helpers/format.helper';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Field, FieldContent, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

/**
 * Start and end pickers for a nullable, exclusive-end UTC window (campaigns,
 * rewards), plus a sentence spelling out the exclusive end, which two date
 * fields cannot express. Values stay raw UTC strings; the pickers show
 * site-local time and convert at the inputs only.
 */
export function ScheduleFields({
  startsAt,
  endsAt,
  onStartsAtChange,
  onEndsAtChange,
  endsAtError,
  className,
}: {
  startsAt: string | null;
  endsAt: string | null;
  onStartsAtChange: (next: string | null) => void;
  onEndsAtChange: (next: string | null) => void;
  endsAtError?: { message?: string };
  className?: string;
}) {
  const zoneLabel = siteTimezoneLabel();

  return (
    <div className={cn('flex flex-col gap-4', className)}>
      <ScheduleBoundField label={__('Starts', 'yayloyalty')} value={startsAt} onChange={onStartsAtChange} />

      <div className="flex flex-col gap-1.5">
        <ScheduleBoundField label={__('Ends', 'yayloyalty')} value={endsAt} onChange={onEndsAtChange} />
        <FieldError errors={[endsAtError]} />
      </div>

      <div className="bg-muted flex flex-col gap-1 rounded-lg p-3 text-sm">
        <p>{describeWindow(startsAt, endsAt, zoneLabel)}</p>
      </div>
    </div>
  );
}

function ScheduleBoundField({
  label,
  value,
  onChange,
}: {
  label: string;
  value: string | null;
  onChange: (next: string | null) => void;
}) {
  // Site-local for editing; change() converts back to the raw UTC string.
  const [picked, setPicked] = useState({ date: '', time: '' });
  const [isTyping, setIsTyping] = useState(false);
  const stored = storedToSiteParts(value);

  // A time a daylight saving change skips is stored as a later one, maybe on the next day. What was picked stays
  // the base for the next keystroke or date, while it is still what the value came from.
  const chosen = value && sitePartsToStored(picked.date, picked.time) === value ? picked : stored;
  const { date, time } = isTyping ? chosen : stored;

  function change(next: { date: string; time: string }) {
    setPicked(next);
    onChange(sitePartsToStored(next.date, next.time));
  }

  function handleDateChange(nextDate: Date | undefined) {
    change({ date: localDateToDateString(nextDate), time: chosen.time });
  }

  function handleTimeChange(nextTime: string) {
    if (!date) {
      return;
    }

    setIsTyping(true);
    change({ date, time: nextTime });
  }

  return (
    <Field orientation="responsive">
      <FieldLabel>{label}</FieldLabel>
      <FieldContent>
        <div className="flex flex-wrap items-center gap-2">
          {/* Keyed by `date`: DatePicker keeps an internal value while `value` is undefined, so a
              cleared field could redisplay a stale date. A fresh key remounts it. */}
          <DatePicker
            key={date}
            value={dateStringToLocalDate(date)}
            onValueChange={handleDateChange}
            placeholder={__('No date — always on', 'yayloyalty')}
          />
          {date && (
            <>
              <Input
                type="time"
                className="w-28"
                value={time}
                onChange={(event) => handleTimeChange(event.target.value)}
                onBlur={() => setIsTyping(false)}
              />
              <Button type="button" variant="ghost" size="sm" onClick={() => onChange(null)}>
                {__('Clear', 'yayloyalty')}
              </Button>
            </>
          )}
        </div>
      </FieldContent>
    </Field>
  );
}

// date <-> Date, for the picker only; never a bare `new Date(str)`

/**
 * A day-of-month container for the DatePicker, built from components:
 * new Date(str) parses as browser-local and shifts the day. Read back only
 * with the local getters in localDateToDateString.
 */
function dateStringToLocalDate(dateStr: string): Date | undefined {
  if (!dateStr) {
    return undefined;
  }

  const [year, month, day] = dateStr.split('-').map(Number);

  if (!year || !month || !day) {
    return undefined;
  }

  return new Date(year, month - 1, day);
}

/** Reverse of dateStringToLocalDate; local getters only. */
function localDateToDateString(date: Date | undefined): string {
  if (!date) {
    return '';
  }

  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

/** Formats a stored moment for the sentence. A real UTC instant, so dateI18n's own site-tz conversion is not double-shifted. */
function formatStoredMoment(stored: string): string {
  return `${formatWPDate(stored)} ${formatWPTime(stored)}`;
}

/**
 * The site timezone as a label: the IANA name when set, else the offset,
 * else plain "UTC". WP's offsetFormatted is unsigned and "0" for an unset
 * manual offset, so that case falls through rather than rendering "UTC0",
 * and a negative value already carries its sign.
 */
function siteTimezoneLabel(): string {
  const settings = getSettings() as unknown as {
    timezone?: { string?: string; offsetFormatted?: string; offset?: number };
  };
  const timezone = settings.timezone;

  if (timezone?.string) {
    return timezone.string;
  }

  if (timezone?.offsetFormatted && timezone.offsetFormatted !== '0') {
    const signed = timezone.offsetFormatted.startsWith('-') ? timezone.offsetFormatted : `+${timezone.offsetFormatted}`;

    return sprintf(
      /* translators: %s: a signed UTC offset, e.g. "+5:30" or "-5". */
      __('UTC%s', 'yayloyalty'),
      signed,
    );
  }

  if (typeof timezone?.offset === 'number' && timezone.offset !== 0) {
    const sign = timezone.offset > 0 ? '+' : '-';
    return sprintf(
      /* translators: 1: +/-, 2: hours offset from UTC. */
      __('UTC%1$s%2$s', 'yayloyalty'),
      sign,
      String(Math.abs(timezone.offset)),
    );
  }

  return __('UTC', 'yayloyalty');
}

/** Spells out the exclusive end in words. */
function describeWindow(startsAt: string | null, endsAt: string | null, zoneLabel: string): string {
  if (!startsAt && !endsAt) {
    return __('Always on — no start or end date is set.', 'yayloyalty');
  }

  if (startsAt && endsAt) {
    return sprintf(
      /* translators: 1: start date+time, 2: end date+time (exclusive), 3: the last day it actually runs, 4: site timezone. */
      __('Runs from %1$s up to but not including %2$s — ending as %3$s closes. Times are in %4$s.', 'yayloyalty'),
      formatStoredMoment(startsAt),
      formatStoredMoment(endsAt),
      formatLastDayBefore(endsAt),
      zoneLabel,
    );
  }

  if (startsAt) {
    return sprintf(
      /* translators: 1: start date+time, 2: site timezone. */
      __('Starts %1$s and has no end date. Times are in %2$s.', 'yayloyalty'),
      formatStoredMoment(startsAt),
      zoneLabel,
    );
  }

  return sprintf(
    /* translators: 1: end date+time (exclusive), 2: the last day it actually runs, 3: site timezone. */
    __('Runs until %1$s, exclusive — ending as %2$s closes. Times are in %3$s.', 'yayloyalty'),
    formatStoredMoment(endsAt as string),
    formatLastDayBefore(endsAt as string),
    zoneLabel,
  );
}
