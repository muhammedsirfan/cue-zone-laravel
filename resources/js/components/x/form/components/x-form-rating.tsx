import { XRating } from "@/components/x/components/x-rating";
import { useXField } from "../use-x-field";

type XFormRatingProps = {
  name: string;
  label?: string;
  description?: string;
  max?: number;
  clearable?: boolean;
  itemLabel?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound star rating: reads/writes the number at `data[name]`, shows
 * `errors[name]`, and validates on change. Delegates all UI to `XRating`.
 */
export function XFormRating({ name, disabled, ...rest }: XFormRatingProps) {
  const field = useXField<number | null>(name);

  return (
    <XRating
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={field.setValueAndValidate}
      value={typeof field.value === "number" ? field.value : null}
    />
  );
}
