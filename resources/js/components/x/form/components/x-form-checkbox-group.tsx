import type {
  CheckboxOption,
  CheckboxValue,
} from "@/components/x/components/x-checkbox-group";
import { XCheckboxGroup } from "@/components/x/components/x-checkbox-group";
import { useXField } from "../use-x-field";

export type {
  CheckboxOption,
  CheckboxValue,
} from "@/components/x/components/x-checkbox-group";

type XFormCheckboxGroupProps<T extends CheckboxValue> = {
  name: string;
  label?: string;
  description?: string;
  options: CheckboxOption<T>[];
  orientation?: "vertical" | "horizontal";
  columns?: 1 | 2 | 3 | 4;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound checkbox group: reads/writes the array at `data[name]`, shows
 * `errors[name]`, and validates on change. Delegates all UI to
 * `XCheckboxGroup`.
 *
 * Laravel reports per-item errors as `field.0`, so a rule on the array itself
 * (`required`, `min:1`) surfaces here while item rules surface on the item.
 */
export function XFormCheckboxGroup<T extends CheckboxValue = CheckboxValue>({
  name,
  disabled,
  ...rest
}: XFormCheckboxGroupProps<T>) {
  const field = useXField<T[] | null>(name);

  return (
    <XCheckboxGroup<T>
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={field.setValueAndValidate}
      value={Array.isArray(field.value) ? field.value : []}
    />
  );
}
