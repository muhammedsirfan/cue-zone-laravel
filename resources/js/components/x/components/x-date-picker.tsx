import { cn } from "cn";
import {
  addDays,
  endOfMonth,
  format,
  isSameDay,
  startOfDay,
  startOfMonth,
  subDays,
} from "date-fns";
import { CalendarIcon } from "lucide-react";
import { type ReactNode, useState } from "react";
import type { DateRange } from "react-day-picker";
import { Button } from "@/components/shadcn/ui/button";
import { Calendar } from "@/components/shadcn/ui/calendar";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

export type DatePreset = { label: string; value: Date };
export type DateRangePreset = { label: string; value: DateRange };

type XDatePickerBaseProps = {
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
};

type XDatePickerSingleProps = XDatePickerBaseProps & {
  mode?: "single";
  value: Date | undefined;
  onChange: (value: Date | undefined) => void;
  /** Quick-pick shortcuts. Pass `[]` to hide; omit for the defaults. */
  presets?: DatePreset[];
  /** Drops the past presets from the defaults (no "Yesterday"), for expiry fields. */
  futureOnly?: boolean;
};

type XDatePickerRangeProps = XDatePickerBaseProps & {
  mode: "range";
  value: DateRange | undefined;
  onChange: (value: DateRange | undefined) => void;
  /** Quick-pick shortcuts. Pass `[]` to hide; omit for the defaults. */
  presets?: DateRangePreset[];
};

export type XDatePickerProps = XDatePickerSingleProps | XDatePickerRangeProps;

// The dropdowns bound navigation, and there is no typed input, so the range
// must cover birth dates as well as bookings years ahead.
const CALENDAR_START = new Date(new Date().getFullYear() - 100, 0, 1);
const CALENDAR_END = new Date(new Date().getFullYear() + 25, 11, 1);

const defaultSinglePresets = (): DatePreset[] => {
  const today = new Date();

  return [
    { label: "Today", value: today },
    { label: "Yesterday", value: subDays(today, 1) },
    { label: "Tomorrow", value: addDays(today, 1) },
    { label: "In a week", value: addDays(today, 7) },
  ];
};

/** The default presets minus the past, for expiry and other future-only fields. */
const futureSinglePresets = (): DatePreset[] =>
  defaultSinglePresets().filter(
    (preset) => preset.value >= startOfDay(new Date())
  );

const defaultRangePresets = (): DateRangePreset[] => {
  const today = new Date();

  return [
    { label: "Today", value: { from: today, to: today } },
    { label: "Last 7 days", value: { from: subDays(today, 6), to: today } },
    { label: "Last 30 days", value: { from: subDays(today, 29), to: today } },
    {
      label: "This month",
      value: { from: startOfMonth(today), to: endOfMonth(today) },
    },
  ];
};

function PresetColumn({ children }: { children: ReactNode }) {
  return (
    <div className="flex w-32 flex-col gap-1 border-e p-2">
      <span className="text-muted-foreground px-2 pb-1 text-xs">Presets</span>
      {children}
    </div>
  );
}

function PresetButton({
  label,
  active,
  onSelect,
}: {
  label: string;
  active: boolean;
  onSelect: () => void;
}) {
  return (
    <Button
      className="justify-start"
      onClick={onSelect}
      size="sm"
      type="button"
      variant={active ? "default" : "ghost"}
    >
      {label}
    </Button>
  );
}

function formatTrigger(props: XDatePickerProps, placeholder: string): string {
  if (props.mode === "range") {
    const range = props.value;
    if (!range?.from) {
      return placeholder;
    }
    return range.to
      ? `${format(range.from, "PP")} – ${format(range.to, "PP")}`
      : format(range.from, "PP");
  }
  return props.value ? format(props.value, "PPP") : placeholder;
}

/**
 * Standalone controlled date picker (Popover + Calendar) with label + error.
 * Supports single dates (default) and date ranges via `mode="range"`. Use
 * directly (`value`/`onChange`) or via `XFormDatePicker`.
 */
export function XDatePicker(props: XDatePickerProps) {
  const {
    label,
    description,
    invalid,
    describedBy,
    required,
    requiredLabel = "required",
    error,
    disabled,
    placeholder = props.mode === "range" ? "Pick a date range" : "Pick a date",
    id,
    className,
    wrapperClassName = "col-span-1",
  } = props;

  const [open, setOpen] = useState(false);
  const hasValue =
    props.mode === "range" ? Boolean(props.value?.from) : Boolean(props.value);

  const renderPresets = () => {
    if (props.mode === "range") {
      const presets = props.presets ?? defaultRangePresets();
      if (presets.length === 0) {
        return null;
      }

      return (
        <PresetColumn>
          {presets.map((preset) => {
            const active = Boolean(
              props.value?.from &&
                preset.value.from &&
                isSameDay(props.value.from, preset.value.from) &&
                props.value.to &&
                preset.value.to &&
                isSameDay(props.value.to, preset.value.to)
            );

            return (
              <PresetButton
                active={active}
                key={preset.label}
                label={preset.label}
                onSelect={() => {
                  props.onChange(preset.value);
                  setOpen(false);
                }}
              />
            );
          })}
        </PresetColumn>
      );
    }

    const presets =
      props.presets ??
      (props.futureOnly ? futureSinglePresets() : defaultSinglePresets());
    if (presets.length === 0) {
      return null;
    }

    return (
      <PresetColumn>
        {presets.map((preset) => (
          <PresetButton
            active={Boolean(
              props.value && isSameDay(props.value, preset.value)
            )}
            key={preset.label}
            label={preset.label}
            onSelect={() => {
              props.onChange(preset.value);
              setOpen(false);
            }}
          />
        ))}
      </PresetColumn>
    );
  };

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
                "w-full min-w-[230px] justify-start text-start font-normal",
                !hasValue && "text-muted-foreground",
                className
              )}
              disabled={disabled}
              id={id}
              variant="outline"
            />
          }
        >
          <CalendarIcon className="me-2 h-4 w-4" />
          {formatTrigger(props, placeholder)}
        </PopoverTrigger>
        <PopoverContent align="start" className="w-auto flex-row gap-0 p-0">
          {renderPresets()}
          {props.mode === "range" ? (
            <Calendar
              autoFocus
              captionLayout="dropdown"
              endMonth={CALENDAR_END}
              mode="range"
              numberOfMonths={2}
              onSelect={(range) => {
                props.onChange(range);
                if (range?.from && range?.to) {
                  setOpen(false);
                }
              }}
              selected={props.value}
              startMonth={CALENDAR_START}
            />
          ) : (
            <Calendar
              autoFocus
              captionLayout="dropdown"
              className="w-[230px]"
              endMonth={CALENDAR_END}
              mode="single"
              onSelect={(date) => {
                props.onChange(date);
                setOpen(false);
              }}
              selected={props.value}
              startMonth={CALENDAR_START}
            />
          )}
        </PopoverContent>
      </Popover>
    </XField>
  );
}
