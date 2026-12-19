import { cn } from "cn";
import { Star } from "lucide-react";
import { useId, useState } from "react";
import { fieldDescribedBy, XField } from "./x-field";

export type XRatingProps = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  value: number | null;
  onChange: (value: number) => void;
  /** Number of icons. */
  max?: number;
  /** Clicking the current rating again clears it back to 0. */
  clearable?: boolean;
  /** Accessible name for each icon. `{n}` and `{max}` are substituted. */
  itemLabel?: string;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

/**
 * Standalone controlled star rating.
 *
 * A radio group under the hood rather than a row of buttons: a rating is a
 * single choice from a set, so this is what gives keyboard users arrow-key
 * selection and screen readers "3 of 5" instead of five unrelated buttons.
 */
export function XRating({
  label,
  description,
  required,
  error,
  disabled,
  value,
  onChange,
  max = 5,
  clearable = true,
  itemLabel = "{n} of {max}",
  id,
  className,
  wrapperClassName,
}: XRatingProps) {
  const generatedId = useId();
  const controlId = id ?? generatedId;
  const [hovered, setHovered] = useState<number | null>(null);

  const current = value ?? 0;
  // Hover previews the rating without committing it.
  const shown = hovered ?? current;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      // Required: `XField` derives the error and description node ids from
      // this, and the control's `aria-describedby` points at them.
      htmlFor={controlId}
      label={label}
      required={required}
    >
      {/* A div, not a fieldset: lint (rightly) refuses an interactive role on
          a non-interactive element, and `radiogroup` is the role that both
          describes this and supports aria-invalid/aria-required. Each radio
          carries its own `disabled`, so nothing is lost with the fieldset. */}
      <div
        aria-describedby={fieldDescribedBy({
          description,
          error,
          id: controlId,
        })}
        aria-invalid={Boolean(error)}
        aria-label={label}
        aria-required={required || undefined}
        className={cn("flex w-fit items-center gap-0.5", className)}
        id={controlId}
        onMouseLeave={() => setHovered(null)}
        role="radiogroup"
      >
        {Array.from({ length: max }, (_, index) => index + 1).map(
          (position) => {
            const filled = position <= shown;
            const name = itemLabel
              .replace("{n}", String(position))
              .replace("{max}", String(max));

            return (
              <label
                className={cn(
                  "cursor-pointer p-0.5",
                  disabled && "cursor-not-allowed opacity-50"
                )}
                key={position}
                onMouseEnter={() => !disabled && setHovered(position)}
              >
                {/* Visually hidden rather than removed: the radio is what carries
                  focus, keyboard selection and the accessible name. */}
                <input
                  aria-label={name}
                  checked={current === position}
                  className="sr-only"
                  disabled={disabled}
                  name={controlId}
                  onChange={() => onChange(position)}
                  onClick={() => {
                    if (clearable && current === position) {
                      onChange(0);
                    }
                  }}
                  type="radio"
                  value={position}
                />
                <Star
                  aria-hidden="true"
                  className={cn(
                    "size-5 transition-colors",
                    filled
                      ? "fill-amber-400 text-amber-400"
                      : "text-muted-foreground fill-transparent"
                  )}
                />
              </label>
            );
          }
        )}
      </div>
    </XField>
  );
}
