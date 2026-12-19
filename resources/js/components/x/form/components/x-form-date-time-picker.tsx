import { XDateTimePicker } from "@/components/x/components/x-date-time-picker";
import { useXField } from "../use-x-field";

type XFormDateTimePickerProps = {
  name: string;
  label?: string;
  description?: string;
  datePlaceholder?: string;
  timePlaceholder?: string;
  minuteStep?: number;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

function toDate(value: unknown): Date | undefined {
  if (!value) {
    return;
  }
  if (value instanceof Date) {
    return value;
  }

  const parsed = new Date(value as string);
  return Number.isNaN(parsed.getTime()) ? undefined : parsed;
}

/**
 * Form-bound date + time picker over a single `Date` at `data[name]`. Shows
 * `errors[name]` and validates on change. Delegates all UI to
 * `XDateTimePicker`.
 */
export function XFormDateTimePicker({
  name,
  disabled,
  ...rest
}: XFormDateTimePickerProps) {
  const field = useXField<Date | string | null | undefined>(name);

  return (
    <XDateTimePicker
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={(value) => field.setValueAndValidate(value ?? null)}
      value={toDate(field.value)}
    />
  );
}
