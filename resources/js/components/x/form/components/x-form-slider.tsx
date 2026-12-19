import { XSlider } from "@/components/x/components/x-slider";
import { useXField } from "../use-x-field";

type XFormSliderProps = {
  name: string;
  label?: string;
  description?: string;
  min?: number;
  max?: number;
  step?: number;
  showValue?: boolean;
  formatValue?: (value: number) => string;
  /** Two thumbs, stored as a `[from, to]` pair. */
  range?: boolean;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound slider: reads/writes the number (or `[from, to]` pair when
 * `range`) at `data[name]` and shows `errors[name]`. Validation runs when the
 * drag settles rather than on every intermediate value, so dragging does not
 * fire a request per pixel.
 */
export function XFormSlider({
  name,
  disabled,
  range,
  ...rest
}: XFormSliderProps) {
  const field = useXField<number | [number, number] | null>(name);

  if (range) {
    return (
      <XSlider
        {...rest}
        disabled={disabled || field.processing}
        error={field.error}
        id={name}
        onChange={field.setValue}
        onCommit={field.setValueAndValidate}
        range
        value={Array.isArray(field.value) ? field.value : null}
      />
    );
  }

  return (
    <XSlider
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={field.setValue}
      onCommit={field.setValueAndValidate}
      value={typeof field.value === "number" ? field.value : null}
    />
  );
}
