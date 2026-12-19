import type {
  RadioOption,
  RadioValue,
} from "@/components/x/components/x-radio-group";
import { XRadioGroup } from "@/components/x/components/x-radio-group";
import { useXField } from "../use-x-field";

export type {
  RadioOption,
  RadioValue,
} from "@/components/x/components/x-radio-group";

type XFormRadioGroupProps<T extends RadioValue> = {
  name: string;
  label?: string;
  description?: string;
  options: RadioOption<T>[];
  orientation?: "vertical" | "horizontal";
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound radio group: reads/writes `data[name]`, shows `errors[name]`, and
 * validates on change. Delegates all UI to `XRadioGroup`.
 */
export function XFormRadioGroup<T extends RadioValue = RadioValue>({
  name,
  disabled,
  ...rest
}: XFormRadioGroupProps<T>) {
  const field = useXField<T | null>(name);

  return (
    <XRadioGroup<T>
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={field.setValueAndValidate}
      value={field.value ?? null}
    />
  );
}
