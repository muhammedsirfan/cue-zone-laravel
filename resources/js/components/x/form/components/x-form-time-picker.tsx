import { XTimePicker } from "@/components/x/components/x-time-picker";
import { useXField } from "../use-x-field";

type XFormTimePickerProps = {
  name: string;
  label?: string;
  description?: string;
  placeholder?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
  minuteStep?: number;
};

/**
 * Form-bound time picker: reads/writes the 24-hour `HH:MM` string at
 * `data[name]`, shows `errors[name]`, and validates on change. Delegates all UI
 * to `XTimePicker`.
 */
export function XFormTimePicker({
  name,
  label,
  description,
  placeholder,
  wrapperClassName,
  className,
  disabled,
  required,
  minuteStep,
}: XFormTimePickerProps) {
  const field = useXField<string | null | undefined>(name);

  return (
    <XTimePicker
      className={className}
      description={description}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      label={label}
      minuteStep={minuteStep}
      onChange={(value) => {
        field.setValue(value ?? null);
        field.validate();
      }}
      placeholder={placeholder}
      required={required}
      value={typeof field.value === "string" ? field.value : undefined}
      wrapperClassName={wrapperClassName}
    />
  );
}
