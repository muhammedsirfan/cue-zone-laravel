import { format, isValid, parse } from "date-fns";
import { useId } from "react";
import { XDatePicker } from "./x-date-picker";
import { fieldDescribedBy, XField } from "./x-field";
import { XTimePicker } from "./x-time-picker";

export type XDateTimePickerProps = {
  label?: string;
  description?: string;
  required?: boolean;
  /** Screen-reader text for a required field; a button cannot carry `aria-required`. */
  requiredLabel?: string;
  error?: string;
  disabled?: boolean;
  datePlaceholder?: string;
  timePlaceholder?: string;
  /** Minute increments shown in the time picker. */
  minuteStep?: number;
  /** A `Date`, or `undefined` when unset. */
  value: Date | undefined;
  onChange: (value: Date | undefined) => void;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

/** The time half of a `Date`, as the `HH:MM` string `XTimePicker` speaks. */
function toTimeString(value: Date | undefined): string | undefined {
  return value && isValid(value) ? format(value, "HH:mm") : undefined;
}

/** Applies an `HH:MM` string to a date, defaulting to today when unset. */
function withTime(date: Date | undefined, time: string): Date | undefined {
  const base = date && isValid(date) ? date : new Date();
  const merged = parse(time, "HH:mm", base);

  return isValid(merged) ? merged : undefined;
}

/**
 * Standalone controlled date + time picker over a single `Date`. Composes
 * `XDatePicker` and `XTimePicker` so both halves keep their own popovers, but
 * the field reads and writes one value. Use directly or via
 * `XFormDateTimePicker`.
 */
export function XDateTimePicker({
  label,
  description,
  required,
  requiredLabel = "required",
  error,
  disabled,
  datePlaceholder,
  timePlaceholder,
  minuteStep,
  value,
  onChange,
  id,
  className,
  wrapperClassName,
}: XDateTimePickerProps) {
  const generatedId = useId();
  const controlId = id ?? generatedId;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={`${controlId}-date`}
      label={label}
      required={required}
      requiredHint={requiredLabel}
    >
      <div className={className ?? "grid grid-cols-2 gap-2"}>
        <XDatePicker
          className="w-full"
          describedBy={fieldDescribedBy({
            description,
            error,
            id: `${controlId}-date`,
          })}
          disabled={disabled}
          id={`${controlId}-date`}
          invalid={Boolean(error)}
          onChange={(nextDate) => {
            if (!nextDate) {
              onChange(undefined);
              return;
            }

            onChange(withTime(nextDate, toTimeString(value) ?? "00:00"));
          }}
          placeholder={datePlaceholder}
          value={value}
        />
        <XTimePicker
          className="w-full"
          describedBy={fieldDescribedBy({
            description,
            error,
            id: `${controlId}-date`,
          })}
          disabled={disabled}
          id={`${controlId}-time`}
          invalid={Boolean(error)}
          minuteStep={minuteStep}
          onChange={(nextTime) =>
            onChange(nextTime ? withTime(value, nextTime) : value)
          }
          placeholder={timePlaceholder}
          value={toTimeString(value)}
        />
      </div>
    </XField>
  );
}
