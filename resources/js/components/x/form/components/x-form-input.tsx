import type { ComponentProps, ReactNode } from "react";
import { XInputBox } from "@/components/x/components/x-input-box";
import { useXField } from "../use-x-field";

/**
 * Native input attributes worth exposing on a form field. `XInputBox` accepts
 * the whole of `ComponentProps<"input">`; this wrapper used to hand-list a
 * subset that omitted `autoComplete`, which browsers need to autofill address
 * and payment forms correctly.
 */
type ForwardedInputProps = Pick<
  ComponentProps<"input">,
  | "autoComplete"
  | "autoFocus"
  | "dir"
  | "inputMode"
  | "lang"
  | "max"
  | "maxLength"
  | "min"
  | "minLength"
  | "name"
  | "readOnly"
  | "spellCheck"
  | "step"
>;

type XFormInputProps = Omit<ForwardedInputProps, "name"> & {
  name: string;
  label?: string;
  description?: string;
  /** Leading addon forwarded to the control's `InputGroup`. */
  prefix?: ReactNode;
  /** Trailing addon forwarded to the control's `InputGroup`. */
  suffix?: ReactNode;
  placeholder?: string;
  type?: "text" | "number" | "email" | "password" | "tel" | "url" | "search";
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound text input: reads/writes `data[name]`, shows `errors[name]`, and
 * runs Precognition validation on blur. Delegates all UI to `XInputBox`.
 */
export function XFormInput({
  name,
  label,
  description,
  prefix,
  suffix,
  type = "text",
  placeholder,
  wrapperClassName,
  className,
  disabled,
  required,
  ...inputProps
}: XFormInputProps) {
  const field = useXField<string | number | null>(name);

  return (
    <XInputBox
      {...inputProps}
      className={className}
      description={description}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      label={label}
      onBlur={field.validate}
      onChange={field.setValue}
      placeholder={placeholder}
      prefix={prefix}
      required={required}
      suffix={suffix}
      type={type}
      value={field.value ?? ""}
      wrapperClassName={wrapperClassName}
    />
  );
}
