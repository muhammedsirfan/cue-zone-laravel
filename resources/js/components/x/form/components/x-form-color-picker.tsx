import { XColorPicker } from "@/components/x/components/x-color-picker";
import { useXField } from "../use-x-field";

type XFormColorPickerProps = {
  name: string;
  label?: string;
  description?: string;
  presets?: string[];
  /**
   * Offer an opacity slider, widening the stored value from `#rrggbb` to
   * `#rrggbbaa`. Match the server rule to whichever shape you choose.
   */
  alpha?: boolean;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound colour picker: reads/writes the hex string at `data[name]`, shows
 * `errors[name]`, and validates on blur (the hex field is typeable, so
 * validating per keystroke would fire on every partial value). Delegates all UI
 * to `XColorPicker`.
 *
 * Stores `#rrggbb`, or `#rrggbbaa` with `alpha`. Suggested Laravel rule:
 * `['regex:/^#[0-9a-f]{6}$/i']`, or `/^#[0-9a-f]{6}([0-9a-f]{2})?$/i` for alpha.
 */
export function XFormColorPicker({
  name,
  disabled,
  ...rest
}: XFormColorPickerProps) {
  const field = useXField<string | null>(name);

  return (
    <XColorPicker
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onBlur={field.validate}
      onChange={field.setValue}
      value={field.value ?? null}
    />
  );
}
