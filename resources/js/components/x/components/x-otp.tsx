import { cn } from "cn";
import { useId } from "react";
import { OTPField, OTPFieldInput } from "@/components/ui/otp-field";
import {
  fieldDescribedBy,
  fieldSurface,
  fieldSurfaceInvalid,
  fieldSurfaceRings,
  XField,
} from "./x-field";

export type XOtpProps = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  value: string;
  onChange: (value: string) => void;
  /** Fired once every slot is filled — a good place to validate or submit. */
  onComplete?: (value: string) => void;
  /** Number of slots. */
  length?: number;
  /** Insert a visual gap after this many slots (e.g. 3 for `123 456`). */
  groupSize?: number;
  /** Mask the entered characters. */
  mask?: boolean;
  validationType?: "numeric" | "alphanumeric" | "alpha" | "none";
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

/**
 * Standalone controlled one-time-code input. Use directly
 * (`value`/`onChange`/`error`) or via `XFormOtp`.
 */
export function XOtp({
  label,
  description,
  required,
  error,
  disabled,
  value,
  onChange,
  onComplete,
  length = 6,
  groupSize,
  mask = false,
  validationType = "numeric",
  id,
  className,
  wrapperClassName,
}: XOtpProps) {
  const generatedId = useId();
  const controlId = id ?? generatedId;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={controlId}
      label={label}
      required={required}
    >
      <OTPField
        aria-describedby={fieldDescribedBy({
          description,
          error,
          id: controlId,
        })}
        className={className}
        dir="ltr"
        disabled={disabled}
        id={controlId}
        length={length}
        mask={mask}
        onValueChange={onChange}
        onValueComplete={(next) => onComplete?.(next)}
        required={required}
        validationType={validationType}
        value={value}
      >
        {Array.from({ length }, (_, index) => (
          <OTPFieldInput
            aria-invalid={Boolean(error)}
            aria-required={required || undefined}
            // `fieldSurface`/`fieldSurfaceRings`/`fieldSurfaceInvalid` are applied
            // here rather than inside `otp-field.tsx`: that file lives in
            // `components/ui/**`, a primitives layer with no dependency on
            // `components/x/**` (see `.ai/rules/shadcn.md`), so importing the
            // field contract there would invert the layering.
            className={cn(
              fieldSurface,
              fieldSurfaceRings,
              error && fieldSurfaceInvalid,
              groupSize && index > 0 && index % groupSize === 0 && "ms-4"
            )}
            // biome-ignore lint/suspicious/noArrayIndexKey: slots are positional and fixed in count
            key={index}
          />
        ))}
      </OTPField>
    </XField>
  );
}
