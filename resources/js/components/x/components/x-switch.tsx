import { cn } from "cn";
import { useId } from "react";
import { Label } from "@/components/shadcn/ui/label";
import { Switch } from "@/components/shadcn/ui/switch";
import { fieldDescribedBy, XField } from "./x-field";

export type XSwitchProps = {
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
 * Standalone controlled switch with an inline label and error below. Use
 * directly (`value`/`onChange`/`error`) or via `XFormSwitch`.
 */
export function XSwitch({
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
}: XSwitchProps) {
  const generatedId = useId();
  const controlId = id ?? generatedId;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={controlId}
    >
      <div className="flex flex-row items-center gap-4">
        {label && (
          <Label
            className="cursor-pointer"
            htmlFor={controlId}
            id={`${controlId}-label`}
          >
            {label}
            {required && <span className="text-destructive ms-0.5">*</span>}
          </Label>
        )}
        <Switch
          aria-describedby={fieldDescribedBy({
            description,
            error,
            id: controlId,
          })}
          aria-invalid={Boolean(error)}
          // Base UI renders the switch as a <span> beside a hidden input, so a
          // label-driven name is only found by a DOM probe; name it directly.
          aria-labelledby={label ? `${controlId}-label` : undefined}
          aria-required={required || undefined}
          checked={value}
          className={cn("scale-110", className)}
          disabled={disabled}
          id={controlId}
          onCheckedChange={(checked) => onChange(Boolean(checked))}
        />
      </div>
    </XField>
  );
}
