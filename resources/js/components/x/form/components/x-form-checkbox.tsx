import { XCheckbox } from "@/components/x/components/x-checkbox";
import { useXField } from "../use-x-field";

type XFormCheckBoxProps = {
  name: string;
  label?: string;
  description?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound single checkbox: reads/writes the boolean `data[name]`, shows
 * `errors[name]`, and validates on change. Delegates all UI to `XCheckbox`.
 */
export function XFormCheckBox({
  name,
  label,
  description,
  wrapperClassName,
  className,
  disabled,
  required,
}: XFormCheckBoxProps) {
  const field = useXField<boolean>(name);

  return (
    <XCheckbox
      className={className}
      description={description}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      label={label}
      onChange={field.setValueAndValidate}
      required={required}
      value={Boolean(field.value)}
      wrapperClassName={wrapperClassName}
    />
  );
}
