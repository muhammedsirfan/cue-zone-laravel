import type { DateRange } from "react-day-picker";
import { XDatePicker } from "@/components/x/components/x-date-picker";
import { toDate as parseDate, toDateString } from "@/lib/datetime";
import { useXField } from "../use-x-field";

type DateStringRange = { from: string | null; to: string | null };

type XFormDatePickerProps = {
  name: string;
  label?: string;
  description?: string;
  placeholder?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
  mode?: "single" | "range";
  /** Drops the past presets from the defaults, for expiry fields. */
  futureOnly?: boolean;
};

/**
 * A stored `yyyy-MM-dd` is a calendar date, so it is parsed as local — passing
 * it to `new Date()` would read it as UTC midnight and highlight the wrong day
 * on the calendar anywhere west of UTC.
 */
function toDate(value: unknown): Date | undefined {
  return parseDate(value as Date | string | null) ?? undefined;
}

function toDateRange(value: unknown): DateRange | undefined {
  if (!value || typeof value !== "object") {
    return;
  }
  const range = value as { from?: unknown; to?: unknown };
  const from = toDate(range.from);
  if (!from) {
    return;
  }
  return { from, to: toDate(range.to) };
}

/**
 * Form-bound date picker: reads/writes `data[name]`, shows `errors[name]`, and
 * validates on select. Supports single dates and `mode="range"` (stored as a
 * `{ from, to }` object). Delegates all UI to `XDatePicker`.
 */
export function XFormDatePicker({
  name,
  label,
  description,
  placeholder,
  wrapperClassName,
  className,
  disabled,
  required,
  mode = "single",
  futureOnly,
}: XFormDatePickerProps) {
  // A range is stored as calendar-date strings for the same reason a single
  // date is: `{ from: Date }` would serialise to an instant and shift the day.
  const field = useXField<
    Date | string | DateRange | DateStringRange | null | undefined
  >(name);

  /**
   * Submitted as `yyyy-MM-dd`, never as a `Date`.
   *
   * Inertia serialises a `Date` with `toISOString()`, turning the calendar day
   * the user clicked into an instant. Local midnight on the 7th is 18:30 UTC on
   * the 6th, so anywhere east of UTC the server stored the previous day.
   */
  const emit = (value: Date | undefined) => {
    field.setValue(toDateString(value));
    field.validate();
  };

  const shared = {
    className,
    description,
    disabled: disabled || field.processing,
    error: field.error,
    futureOnly,
    id: name,
    label,
    placeholder,
    required,
    wrapperClassName,
  };

  if (mode === "range") {
    return (
      <XDatePicker
        {...shared}
        mode="range"
        onChange={(value) => {
          field.setValue(
            value?.from
              ? { from: toDateString(value.from), to: toDateString(value.to) }
              : null
          );
          field.validate();
        }}
        value={toDateRange(field.value)}
      />
    );
  }

  return (
    <XDatePicker {...shared} onChange={emit} value={toDate(field.value)} />
  );
}
