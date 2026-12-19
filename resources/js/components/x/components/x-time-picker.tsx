import { cn } from "cn";
import { Clock } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/shadcn/ui/select";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

type Period = "AM" | "PM";

/** A quick-pick shortcut. `value` is a 24-hour `HH:MM` string. */
export type TimePreset = { label: string; value: string };

type XTimePickerProps = {
  label?: string;
  required?: boolean;
  /** Screen-reader text for a required field; a button cannot carry `aria-required`. */
  requiredLabel?: string;
  error?: string;
  disabled?: boolean;
  placeholder?: string;
  description?: string;
  /**
   * Overrides the invalid state derived from `error`. Set by a composing field
   * (e.g. `XDateTimePicker`) whose outer `XField` owns the error message, so
   * this control still renders as invalid without repeating the text.
   */
  invalid?: boolean;
  /** Overrides the derived `aria-describedby`, for the same reason. */
  describedBy?: string;

  id?: string;
  className?: string;
  wrapperClassName?: string;
  /** Minute increments shown in the picker (default 5). */
  minuteStep?: number;
  /** Quick-pick shortcuts. Pass `[]` to hide; omit for the defaults. */
  presets?: TimePreset[];
  /** 24-hour `HH:MM` string, or `undefined` when unset. */
  value: string | undefined;
  onChange: (value: string | undefined) => void;
};

// 12-hour clock order (12, 1, 2, … 11) for the hour select.
const HOURS_12 = [12, ...Array.from({ length: 11 }, (_, index) => index + 1)];
const PERIODS: Period[] = ["AM", "PM"];

const DEFAULT_PRESETS: TimePreset[] = [
  { label: "Morning", value: "09:00" },
  { label: "Noon", value: "12:00" },
  { label: "Afternoon", value: "15:00" },
  { label: "Evening", value: "18:00" },
  { label: "Midnight", value: "00:00" },
];

const MINUTES_PER_DAY = 24 * 60;

const pad = (value: number): string => value.toString().padStart(2, "0");

/**
 * The current local time as `HH:MM`, snapped to the nearest `minuteStep`.
 *
 * Snapped because the minute select only offers multiples of the step: an exact
 * 17:33 would leave the minute box showing nothing selected. Rounding can carry
 * past midnight (23:58 at a 5-minute step), so the total wraps rather than
 * producing an hour of 24.
 */
const nowValue = (minuteStep: number): string => {
  const now = new Date();
  const step = Math.max(1, minuteStep);
  const minutes = now.getHours() * 60 + now.getMinutes();
  const snapped = (Math.round(minutes / step) * step) % MINUTES_PER_DAY;

  return `${pad(Math.floor(snapped / 60))}:${pad(snapped % 60)}`;
};

/** Convert a 12-hour value + period to a 24-hour hour. */
const to24 = (hour12: number, period: Period): number => {
  if (period === "AM") {
    return hour12 === 12 ? 0 : hour12;
  }
  return hour12 === 12 ? 12 : hour12 + 12;
};

/** Parse a stored 24-hour `HH:MM` string into its 12-hour parts. */
const parse = (
  value: string | undefined
): { hour12?: number; minute?: string; period?: Period } => {
  if (!value) {
    return {};
  }

  const [rawHour, minute] = value.split(":");
  const hour24 = Number(rawHour);

  return {
    hour12: hour24 % 12 === 0 ? 12 : hour24 % 12,
    minute,
    period: hour24 >= 12 ? "PM" : "AM",
  };
};

/**
 * Standalone controlled time picker (Popover) with quick-pick presets and
 * side-by-side hour / minute / AM·PM selects, mirroring {@link XDatePicker}.
 * The UI is 12-hour, but the value read/written is always a 24-hour `HH:MM`
 * string. Use directly (`value`/`onChange`) or via `XFormTimePicker`.
 */
export function XTimePicker({
  label,
  description,
  invalid,
  describedBy,
  required,
  requiredLabel = "required",
  error,
  disabled,
  placeholder = "Pick a time",
  id,
  className,
  wrapperClassName = "col-span-1",
  minuteStep = 5,
  presets = DEFAULT_PRESETS,
  value,
  onChange,
}: XTimePickerProps) {
  const [open, setOpen] = useState(false);
  const { hour12, minute, period } = parse(value);

  const minutes = Array.from(
    { length: Math.ceil(60 / minuteStep) },
    (_, index) => index * minuteStep
  );

  // Recombine a changed part with the current selection (sensible defaults for
  // parts not yet chosen) into a 24-hour `HH:MM` string.
  const commit = (next: {
    hour12?: number;
    minute?: string;
    period?: Period;
  }) => {
    const nextHour12 = next.hour12 ?? hour12 ?? 12;
    const nextPeriod = next.period ?? period ?? "AM";
    const nextMinute = next.minute ?? minute ?? "00";

    onChange(`${pad(to24(nextHour12, nextPeriod))}:${nextMinute}`);
  };

  const display =
    hour12 === undefined
      ? placeholder
      : `${pad(hour12)}:${minute ?? "00"} ${period}`;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={id}
      label={label}
      required={required}
      requiredHint={requiredLabel}
    >
      <Popover onOpenChange={setOpen} open={open}>
        <PopoverTrigger
          render={
            <Button
              aria-describedby={
                describedBy ?? fieldDescribedBy({ description, error, id })
              }
              aria-invalid={invalid ?? Boolean(error)}
              className={cn(
                fieldSurface,
                "w-full min-w-40 justify-start text-start font-normal",
                !value && "text-muted-foreground",
                className
              )}
              disabled={disabled}
              id={id}
              variant="outline"
            />
          }
        >
          <Clock className="me-2 h-4 w-4" />
          {display}
        </PopoverTrigger>
        <PopoverContent align="start" className="w-auto gap-0 p-0">
          <div className="flex items-center gap-2 p-3">
            <Select
              onValueChange={(next) => {
                if (next) {
                  commit({ hour12: Number(next) });
                }
              }}
              value={hour12 === undefined ? undefined : String(hour12)}
            >
              <SelectTrigger className="w-16" size="sm">
                <SelectValue placeholder="HH" />
              </SelectTrigger>
              <SelectContent className="max-h-56">
                {HOURS_12.map((option) => (
                  <SelectItem key={option} value={String(option)}>
                    {pad(option)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>

            <span className="text-muted-foreground">:</span>

            <Select
              onValueChange={(next) => {
                if (next) {
                  commit({ minute: next });
                }
              }}
              value={minute}
            >
              <SelectTrigger className="w-16" size="sm">
                <SelectValue placeholder="MM" />
              </SelectTrigger>
              <SelectContent className="max-h-56">
                {minutes.map((option) => (
                  <SelectItem key={option} value={pad(option)}>
                    {pad(option)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>

            <Select
              onValueChange={(next) => {
                if (next) {
                  commit({ period: next as Period });
                }
              }}
              value={period}
            >
              <SelectTrigger className="w-18" size="sm">
                <SelectValue placeholder="--" />
              </SelectTrigger>
              <SelectContent>
                {PERIODS.map((option) => (
                  <SelectItem key={option} value={option}>
                    {option}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div className="flex max-w-60 flex-wrap gap-1.5 border-t p-3">
            <Button
              className="h-7 rounded-full px-3"
              onClick={() => onChange(nowValue(minuteStep))}
              size="sm"
              type="button"
              variant="secondary"
            >
              Now
            </Button>

            {presets.map((preset) => (
              <Button
                className="h-7 rounded-full px-3"
                key={preset.value}
                onClick={() => onChange(preset.value)}
                size="sm"
                type="button"
                variant={value === preset.value ? "default" : "outline"}
              >
                {preset.label}
              </Button>
            ))}
          </div>
        </PopoverContent>
      </Popover>
    </XField>
  );
}
