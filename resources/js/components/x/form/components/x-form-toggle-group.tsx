import type {
  ToggleOption,
  ToggleValue,
} from "@/components/x/components/x-toggle-group";
import { XToggleGroup } from "@/components/x/components/x-toggle-group";
import { useXField } from "../use-x-field";

export type {
  ToggleOption,
  ToggleValue,
} from "@/components/x/components/x-toggle-group";

type XFormToggleGroupProps<T extends ToggleValue> = {
  name: string;
  label?: string;
  description?: string;
  options: ToggleOption<T>[];
  /** Store an array of pressed values instead of a single one. */
  multiple?: boolean;
  size?: "sm" | "default" | "lg";
  variant?: "default" | "outline";
  joined?: boolean;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound segmented control: reads/writes `data[name]`, shows `errors[name]`,
 * and validates on change. Delegates all UI to `XToggleGroup`.
 */
export function XFormToggleGroup<T extends ToggleValue = ToggleValue>({
  name,
  disabled,
  multiple,
  ...rest
}: XFormToggleGroupProps<T>) {
  const field = useXField<T | T[] | null>(name);

  if (multiple) {
    return (
      <XToggleGroup<T>
        {...rest}
        disabled={disabled || field.processing}
        error={field.error}
        id={name}
        multiple
        onChange={field.setValueAndValidate}
        value={Array.isArray(field.value) ? field.value : []}
      />
    );
  }

  return (
    <XToggleGroup<T>
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={field.setValueAndValidate}
      value={typeof field.value === "string" ? (field.value as T) : null}
    />
  );
}
