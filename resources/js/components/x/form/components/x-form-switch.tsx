import { XSwitch } from "@/components/x/components/x-switch";
import { useXField } from "../use-x-field";

type XFormSwitchProps = {
  name: string;
  label?: string;
  description?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound switch: reads/writes the boolean `data[name]`, shows `errors[name]`,
 * and validates on change. Delegates all UI to `XSwitch`.
 */
export function XFormSwitch({
  name,
  label,
  description,
  wrapperClassName,
  className,
  disabled,
  required,
}: XFormSwitchProps) {
  const field = useXField<boolean>(name);

  return (
    <XSwitch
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
