import { cn } from "cn";
import { useId } from "react";
import { Label } from "@/components/shadcn/ui/label";
import { RadioGroup, RadioGroupItem } from "@/components/shadcn/ui/radio-group";
import { fieldDescribedBy, XField } from "./x-field";

export type RadioValue = string | number | boolean;

export type RadioOption<T extends RadioValue = RadioValue> = {
  label: string;
  value: T;
  description?: string;
  disabled?: boolean;
};

export type XRadioGroupProps<T extends RadioValue = RadioValue> = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  value: T | null;
  onChange: (value: T) => void;
  options: RadioOption<T>[];
  /** Lay the options out in a row instead of a column. */
  orientation?: "vertical" | "horizontal";
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

/**
 * Standalone controlled radio group with label + error. Use directly
 * (`value`/`onChange`/`error`) or via `XFormRadioGroup`.
 */
export function XRadioGroup<T extends RadioValue = RadioValue>({
  label,
  description,
  required,
  error,
  disabled,
  value,
  onChange,
  options,
  orientation = "vertical",
  id,
  className,
  wrapperClassName,
}: XRadioGroupProps<T>) {
  const generatedId = useId();
  const controlId = id ?? generatedId;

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
      <RadioGroup
        aria-describedby={fieldDescribedBy({
          description,
          error,
          id: controlId,
        })}
        aria-invalid={Boolean(error)}
        aria-label={label}
        aria-required={required || undefined}
        className={cn(
          orientation === "horizontal" && "flex flex-wrap gap-x-6 gap-y-3",
          className
        )}
        disabled={disabled}
        id={controlId}
        onValueChange={(next) => onChange(next as T)}
        value={value}
      >
        {options.map((option) => {
          const optionId = `${controlId}-${String(option.value)}`;

          return (
            <div className="flex items-start gap-2" key={String(option.value)}>
              <RadioGroupItem
                disabled={disabled || option.disabled}
                id={optionId}
                value={option.value}
              />
              <div className="grid gap-0.5 leading-snug">
                <Label
                  className="cursor-pointer text-sm font-normal"
                  htmlFor={optionId}
                >
                  {option.label}
                </Label>
                {option.description && (
                  <span className="text-muted-foreground text-xs">
                    {option.description}
                  </span>
                )}
              </div>
            </div>
          );
        })}
      </RadioGroup>
    </XField>
  );
}
