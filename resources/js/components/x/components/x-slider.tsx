import { cn } from "cn";
import { useId } from "react";
import { Slider } from "@/components/shadcn/ui/slider";
import { fieldDescribedBy, XField } from "./x-field";

type XSliderBaseProps = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  min?: number;
  max?: number;
  step?: number;
  /** Render the current value beside the label. */
  showValue?: boolean;
  /** Formats the displayed value, e.g. `(v) => `${v}%``. */
  formatValue?: (value: number) => string;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

type XSliderSingleProps = XSliderBaseProps & {
  range?: false;
  value: number | null;
  onChange: (value: number) => void;
  /** Called once the drag/keyboard interaction settles — a good validation hook. */
  onCommit?: (value: number) => void;
};

/** Two thumbs over a `[from, to]` pair. */
type XSliderRangeProps = XSliderBaseProps & {
  range: true;
  value: [number, number] | null;
  onChange: (value: [number, number]) => void;
  onCommit?: (value: [number, number]) => void;
};

export type XSliderProps = XSliderSingleProps | XSliderRangeProps;

/**
 * Standalone controlled slider with label + error and an optional value
 * readout. Use directly (`value`/`onChange`/`error`) or via `XFormSlider`.
 */
export function XSlider(props: XSliderProps) {
  const {
    label,
    description,
    required,
    error,
    disabled,
    min = 0,
    max = 100,
    step = 1,
    showValue = true,
    formatValue,
    id,
    className,
    wrapperClassName,
  } = props;

  const generatedId = useId();
  const controlId = id ?? generatedId;

  // The shadcn wrapper reads the thumb count off the value, so a single-thumb
  // slider must still pass a one-element array rather than a bare number.
  const thumbs: number[] = props.range
    ? (props.value ?? [min, max])
    : [props.value ?? min];

  const format = (value: number) => (formatValue ? formatValue(value) : value);
  const readout = props.range
    ? `${format(thumbs[0])} – ${format(thumbs[1])}`
    : `${format(thumbs[0])}`;

  const emit = (
    next: number | readonly number[],
    handler:
      | ((value: number) => void)
      | ((value: [number, number]) => void)
      | undefined
  ) => {
    if (!handler) {
      return;
    }
    const values = Array.isArray(next) ? next : [next];
    if (props.range) {
      (handler as (value: [number, number]) => void)([
        values[0] ?? min,
        values[1] ?? max,
      ]);
      return;
    }
    (handler as (value: number) => void)(values[0] ?? min);
  };

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={controlId}
      label={label && showValue ? `${label} — ${readout}` : label}
      required={required}
    >
      <Slider
        aria-describedby={fieldDescribedBy({
          description,
          error,
          id: controlId,
        })}
        aria-invalid={Boolean(error)}
        className={cn("py-2", className)}
        disabled={disabled}
        id={controlId}
        max={max}
        min={min}
        onValueChange={(next) => emit(next, props.onChange)}
        onValueCommitted={(next) => emit(next, props.onCommit)}
        step={step}
        value={thumbs}
      />
    </XField>
  );
}
