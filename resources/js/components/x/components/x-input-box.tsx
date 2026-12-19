import { cn } from "cn";
import { type ComponentProps, type ReactNode, type Ref, useState } from "react";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupInput,
} from "@/components/shadcn/ui/input-group";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

/** Value types that stay LTR on an RTL page. */
const LTR_TYPES = new Set(["email", "url", "tel"]);

export type XInputBoxProps<T = string | number | null> = Omit<
  ComponentProps<"input">,
  // `prefix`/`suffix` are inherited RDFa string attributes; this component
  // redefines them as ReactNode addons.
  "onChange" | "value" | "prefix" | "suffix"
> & {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  value: T;
  onChange: (value: T) => void;
  inputRef?: Ref<HTMLInputElement>;
  wrapperClassName?: string;
  /** Leading addon — an icon, a unit, a currency symbol. */
  prefix?: ReactNode;
  /** Trailing addon — a unit, a hint, a small button. */
  suffix?: ReactNode;
  /** Class applied to the `InputGroup` shell rather than the input itself. */
  groupClassName?: string;
};

/**
 * Standalone controlled text/number input with label + error. Use directly
 * (pass `value`/`onChange`/`error`) or via `XFormInput` for form binding.
 *
 * `type="number"` renders a text input with a decimal `inputMode` rather than
 * a native number input: a native one reports an empty string for in-progress
 * values like `-` or `1.`, which makes negatives and decimals untypeable in a
 * controlled field. The raw keystrokes are kept in a local draft and only
 * finite numbers are committed upstream; blurring snaps back to the committed
 * value.
 */
export function XInputBox<T = string | number | null>({
  label,
  description,
  required,
  error,
  value,
  onChange,
  inputRef,
  wrapperClassName,
  prefix,
  suffix,
  groupClassName,
  type = "text",
  dir,
  id,
  className,
  onBlur,
  ...props
}: XInputBoxProps<T>) {
  const isNumeric = type === "number";
  const [draft, setDraft] = useState<string | null>(null);

  const handleChange = (raw: string) => {
    if (!isNumeric) {
      onChange((raw === "" ? null : raw) as T);
      return;
    }

    setDraft(raw);

    if (raw === "") {
      onChange(null as T);
      return;
    }

    const parsed = Number(raw);

    // Partial input (`-`, `1.`, `1e`) stays visible in the draft but is not
    // committed, so the caret never jumps and the value never becomes NaN.
    if (Number.isFinite(parsed)) {
      onChange(parsed as T);
    }
  };

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={id}
      label={label}
      required={required}
    >
      {/* Always an InputGroup, even with no addons, so a prefix/suffix can be
          added later without restructuring the markup or shifting the layout.
          `fieldSurface` is applied explicitly rather than inherited from the
          registry — see the comment on it in x-field.tsx. */}
      <InputGroup className={cn(fieldSurface, groupClassName)}>
        {prefix ? (
          <InputGroupAddon align="inline-start">{prefix}</InputGroupAddon>
        ) : null}
        <InputGroupInput
          aria-describedby={fieldDescribedBy({ description, error, id })}
          aria-invalid={Boolean(error)}
          aria-required={required || undefined}
          className={className}
          dir={dir ?? (isNumeric || LTR_TYPES.has(type) ? "ltr" : undefined)}
          id={id}
          inputMode={isNumeric ? "decimal" : undefined}
          onBlur={(event) => {
            setDraft(null);
            onBlur?.(event);
          }}
          onChange={(event) => handleChange(event.target.value)}
          ref={inputRef}
          type={isNumeric ? "text" : type}
          value={isNumeric ? (draft ?? `${value ?? ""}`) : `${value ?? ""}`}
          {...props}
        />
        {suffix ? (
          <InputGroupAddon align="inline-end">{suffix}</InputGroupAddon>
        ) : null}
      </InputGroup>
    </XField>
  );
}
