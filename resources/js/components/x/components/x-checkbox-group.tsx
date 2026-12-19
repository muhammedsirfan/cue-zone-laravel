import { cn } from "cn";
import { useId } from "react";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { FieldSet } from "@/components/shadcn/ui/field";
import { Label } from "@/components/shadcn/ui/label";
import { fieldDescribedBy, XField } from "./x-field";

export type CheckboxValue = string | number;

export type CheckboxOption<T extends CheckboxValue = CheckboxValue> = {
  label: string;
  value: T;
  description?: string;
  disabled?: boolean;
};

export type XCheckboxGroupProps<T extends CheckboxValue = CheckboxValue> = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  /** The checked values. Order follows the user's clicks, not `options`. */
  value: T[] | null;
  onChange: (value: T[]) => void;
  options: CheckboxOption<T>[];
  /** Lay the options out in a row, or across a fixed number of columns. */
  orientation?: "vertical" | "horizontal";
  columns?: 1 | 2 | 3 | 4;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

const COLUMN_CLASS: Record<number, string> = {
  1: "grid-cols-1",
  2: "grid-cols-1 sm:grid-cols-2",
  3: "grid-cols-1 sm:grid-cols-3",
  4: "grid-cols-2 sm:grid-cols-4",
};

/**
 * Standalone controlled checkbox group over an array value — the multi-select
 * counterpart to {@link XRadioGroup}, whose prop shape it deliberately mirrors
 * so the two read as a pair. Use directly (`value`/`onChange`/`error`) or via
 * `XFormCheckboxGroup`.
 */
export function XCheckboxGroup<T extends CheckboxValue = CheckboxValue>({
  label,
  description,
  required,
  error,
  disabled,
  value,
  onChange,
  options,
  orientation = "vertical",
  columns,
  id,
  className,
  wrapperClassName,
}: XCheckboxGroupProps<T>) {
  const generatedId = useId();
  const controlId = id ?? generatedId;
  const selected = Array.isArray(value) ? value : [];

  const toggle = (optionValue: T, checked: boolean) => {
    if (checked) {
      // Guard against double-adding: a controlled re-render can deliver the
      // same change twice, and a duplicate would render two checked boxes.
      onChange(
        selected.includes(optionValue) ? selected : [...selected, optionValue]
      );
      return;
    }
    onChange(selected.filter((item) => item !== optionValue));
  };

  let layout = "flex flex-col gap-3";
  if (columns) {
    layout = cn("grid gap-3", COLUMN_CLASS[columns]);
  } else if (orientation === "horizontal") {
    layout = "flex flex-wrap gap-x-6 gap-y-3";
  }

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
      {/* A fieldset, not a bare div: the group needs one accessible name for
          the whole set of boxes, which `role="group"` + aria-label supplies. */}
      <FieldSet
        aria-describedby={fieldDescribedBy({
          description,
          error,
          id: controlId,
        })}
        aria-invalid={Boolean(error)}
        aria-label={label}
        className={cn(layout, className)}
        id={controlId}
        role="group"
      >
        {options.map((option) => {
          const optionId = `${controlId}-${String(option.value)}`;

          return (
            <div className="flex items-start gap-2" key={String(option.value)}>
              <Checkbox
                // `aria-required` is not allowed on `role="group"`.
                aria-required={required || undefined}
                checked={selected.includes(option.value)}
                disabled={disabled || option.disabled}
                id={optionId}
                onCheckedChange={(checked) =>
                  toggle(option.value, Boolean(checked))
                }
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
      </FieldSet>
    </XField>
  );
}
