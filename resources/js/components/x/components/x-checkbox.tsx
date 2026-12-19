import { useId } from "react";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { Label } from "@/components/shadcn/ui/label";
import { fieldDescribedBy, XField } from "./x-field";

export type XCheckboxProps = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  value: boolean;
  onChange: (value: boolean) => void;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

/**
 * Standalone controlled single checkbox with an inline label and error below.
 * Use directly (`value`/`onChange`/`error`) or via `XFormCheckBox`.
 */
export function XCheckbox({
  label,
  description,
  required,
  error,
  disabled,
  value,
  onChange,
  id,
  className,
  wrapperClassName,
}: XCheckboxProps) {
  const generatedId = useId();
  const controlId = id ?? generatedId;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={controlId}
    >
      <div className="flex flex-row items-center gap-2">
        <Checkbox
          aria-describedby={fieldDescribedBy({
            description,
            error,
            id: controlId,
          })}
          aria-invalid={Boolean(error)}
          aria-required={required || undefined}
          checked={value}
          className={className}
          disabled={disabled}
          id={controlId}
          onCheckedChange={(checked) => onChange(Boolean(checked))}
        />
        {label && (
          <Label
            className="cursor-pointer text-sm font-normal"
            htmlFor={controlId}
          >
            {label}
            {required && <span className="text-destructive ms-0.5">*</span>}
          </Label>
        )}
      </div>
    </XField>
  );
}
