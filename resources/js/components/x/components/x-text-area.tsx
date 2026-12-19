import { cn } from "cn";
import type { ComponentProps, ReactNode } from "react";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupTextarea,
} from "@/components/shadcn/ui/input-group";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

export type XTextAreaProps = Omit<
  ComponentProps<"textarea">,
  // `prefix`/`suffix` are inherited RDFa string attributes; this component
  // redefines them as ReactNode addons.
  "onChange" | "value" | "prefix" | "suffix"
> & {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  value: string;
  onChange: (value: string) => void;
  showCharCount?: boolean;
  maxLength?: number;
  wrapperClassName?: string;
  /** Addon rendered above the textarea (a toolbar, a hint). */
  prefix?: ReactNode;
  /** Addon rendered below the textarea, beside the character counter. */
  suffix?: ReactNode;
  /** Class applied to the `InputGroup` shell rather than the textarea itself. */
  groupClassName?: string;
};

/**
 * Standalone controlled textarea with label + error and an optional character
 * counter. Use directly (`value`/`onChange`/`error`) or via `XFormTextArea`.
 */
export function XTextArea({
  label,
  description,
  required,
  error,
  value,
  onChange,
  showCharCount = false,
  maxLength,
  id,
  className,
  wrapperClassName,
  prefix,
  suffix,
  groupClassName,
  ...props
}: XTextAreaProps) {
  const charCount = value.length;

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={id}
      label={label}
      required={required}
    >
      {/* Always an InputGroup so a prefix/suffix addon can be added later
          without restructuring; the counter rides in the block-end addon.
          `fieldSurface` is applied explicitly rather than inherited from the
          registry — see the comment on it in x-field.tsx. */}
      <InputGroup className={cn(fieldSurface, groupClassName)}>
        {prefix ? (
          <InputGroupAddon align="block-start">{prefix}</InputGroupAddon>
        ) : null}
        <InputGroupTextarea
          aria-describedby={fieldDescribedBy({ description, error, id })}
          aria-invalid={Boolean(error)}
          aria-required={required || undefined}
          className={cn("w-full", className)}
          id={id}
          maxLength={maxLength}
          onChange={(event) => onChange(event.target.value)}
          value={value}
          {...props}
        />
        {showCharCount || suffix ? (
          <InputGroupAddon align="block-end">
            {suffix}
            {showCharCount && (
              <span className="text-muted-foreground ms-auto text-xs">
                {charCount}
                {maxLength ? ` / ${maxLength}` : ""} characters
              </span>
            )}
          </InputGroupAddon>
        ) : null}
      </InputGroup>
    </XField>
  );
}
