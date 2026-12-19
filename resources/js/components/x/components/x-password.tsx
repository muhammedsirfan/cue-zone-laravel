import { Eye, EyeOff } from "lucide-react";
import { type ChangeEvent, type ComponentProps, useState } from "react";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupButton,
  InputGroupInput,
} from "@/components/shadcn/ui/input-group";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

export type XPasswordProps = Omit<
  ComponentProps<"input">,
  "onChange" | "value" | "type"
> & {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  /** Controlled value. Pass with `onChange`; omit both for an uncontrolled input. */
  value?: string;
  /** Controlled change handler. Pass with `value`; omit both for uncontrolled use. */
  onChange?: (value: string) => void;
  wrapperClassName?: string;
};

/**
 * Standalone password input with a show/hide eye toggle, label and error.
 * Controlled (`value`/`onChange`, as `XFormPassword` uses it) or uncontrolled
 * (omit both and rely on `name`/`defaultValue`/`ref` — e.g. inside an Inertia
 * `<Form>`).
 */
export function XPassword({
  label,
  description,
  required,
  error,
  value,
  onChange,
  id,
  className,
  wrapperClassName,
  ...props
}: XPasswordProps) {
  const [visible, setVisible] = useState(false);
  const isControlled = value !== undefined && onChange !== undefined;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={id}
      label={label}
      required={required}
    >
      {/* `fieldSurface` is applied explicitly rather than inherited from the
          registry — see the comment on it in x-field.tsx. */}
      <InputGroup className={fieldSurface}>
        <InputGroupInput
          aria-describedby={fieldDescribedBy({ description, error, id })}
          aria-invalid={Boolean(error)}
          aria-required={required || undefined}
          className={className}
          id={id}
          type={visible ? "text" : "password"}
          {...(isControlled
            ? {
                onChange: (event: ChangeEvent<HTMLInputElement>) =>
                  onChange?.(event.target.value),
                value: value ?? "",
              }
            : {})}
          {...props}
        />
        <InputGroupAddon align="inline-end">
          <InputGroupButton
            aria-label={visible ? "Hide password" : "Show password"}
            onClick={() => setVisible((prev) => !prev)}
            size="icon-xs"
            tabIndex={-1}
          >
            {visible ? (
              <EyeOff className="size-4" />
            ) : (
              <Eye className="size-4" />
            )}
          </InputGroupButton>
        </InputGroupAddon>
      </InputGroup>
    </XField>
  );
}
