import { cn } from "cn";
import { type ReactNode, useId } from "react";
import {
  ToggleGroup,
  ToggleGroupItem,
} from "@/components/shadcn/ui/toggle-group";
import { fieldDescribedBy, XField } from "./x-field";

export type ToggleValue = string;

export type ToggleOption<T extends ToggleValue = ToggleValue> = {
  label: string;
  value: T;
  icon?: ReactNode;
  disabled?: boolean;
};

type XToggleGroupBaseProps<T extends ToggleValue> = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  options: ToggleOption<T>[];
  size?: "sm" | "default" | "lg";
  variant?: "default" | "outline";
  /** Join the buttons into one segmented bar. */
  joined?: boolean;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

type XToggleGroupSingleProps<T extends ToggleValue> =
  XToggleGroupBaseProps<T> & {
    multiple?: false;
    value: T | null;
    onChange: (value: T | null) => void;
  };

type XToggleGroupMultipleProps<T extends ToggleValue> =
  XToggleGroupBaseProps<T> & {
    multiple: true;
    value: T[] | null;
    onChange: (value: T[]) => void;
  };

export type XToggleGroupProps<T extends ToggleValue = ToggleValue> =
  | XToggleGroupSingleProps<T>
  | XToggleGroupMultipleProps<T>;

/**
 * Standalone controlled segmented control. A lighter alternative to a dropdown
 * or radio group when there are only a few options and they are worth showing
 * at a glance (a view mode, a status, a size).
 *
 * The underlying primitive is always array-valued; single mode narrows that to
 * the last pressed item so the stored value stays a scalar.
 */
export function XToggleGroup<T extends ToggleValue = ToggleValue>(
  props: XToggleGroupProps<T>
) {
  const {
    label,
    description,
    required,
    error,
    disabled,
    options,
    size = "default",
    variant = "outline",
    joined = true,
    id,
    className,
    wrapperClassName,
  } = props;

  const generatedId = useId();
  const controlId = id ?? generatedId;

  let selected: T[] = [];
  if (props.multiple) {
    selected = props.value ?? [];
  } else if (props.value) {
    selected = [props.value];
  }

  const handleChange = (next: T[]) => {
    if (props.multiple) {
      props.onChange(next);
      return;
    }
    // Single: keep whichever the user just pressed, and allow pressing the
    // active one again to clear the field.
    const added = next.filter((item) => !selected.includes(item));
    props.onChange(added.at(-1) ?? null);
  };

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
      <ToggleGroup
        aria-describedby={fieldDescribedBy({
          description,
          error,
          id: controlId,
        })}
        aria-invalid={Boolean(error)}
        aria-label={label}
        aria-required={required || undefined}
        className={cn("w-fit", className)}
        disabled={disabled}
        id={controlId}
        onValueChange={(next) => handleChange(next as T[])}
        size={size}
        // `spacing={0}` is what makes the items render as one joined bar; the
        // shadcn wrapper keys its border/radius rules off it.
        spacing={joined ? 0 : 2}
        value={selected}
        variant={variant}
      >
        {options.map((option) => (
          <ToggleGroupItem
            disabled={disabled || option.disabled}
            key={option.value}
            value={option.value}
          >
            {option.icon && <span className="shrink-0">{option.icon}</span>}
            {option.label}
          </ToggleGroupItem>
        ))}
      </ToggleGroup>
    </XField>
  );
}
