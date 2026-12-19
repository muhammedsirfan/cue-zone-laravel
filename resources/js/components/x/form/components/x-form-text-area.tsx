import type { ReactNode } from "react";
import { XTextArea } from "@/components/x/components/x-text-area";
import { useXField } from "../use-x-field";

type XFormTextAreaProps = {
  name: string;
  label?: string;
  description?: string;
  /** Text direction of the control itself, for content that differs from the page. */
  dir?: "ltr" | "rtl" | "auto";
  /** Language of the content, set on the control rather than the label. */
  lang?: string;
  /** Leading addon forwarded to the control's `InputGroup`. */
  prefix?: ReactNode;
  /** Trailing addon forwarded to the control's `InputGroup`. */
  suffix?: ReactNode;
  placeholder?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
  maxLength?: number;
  showCharCount?: boolean;
};

/**
 * Form-bound textarea: reads/writes `data[name]`, shows `errors[name]`, and
 * validates on blur. Delegates all UI to `XTextArea`.
 */
export function XFormTextArea({
  name,
  label,
  description,
  dir,
  lang,
  prefix,
  suffix,
  placeholder,
  wrapperClassName,
  className,
  disabled,
  required,
  maxLength,
  showCharCount,
}: XFormTextAreaProps) {
  const field = useXField<string | null>(name);

  return (
    <XTextArea
      className={className}
      description={description}
      dir={dir}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      label={label}
      lang={lang}
      maxLength={maxLength}
      onBlur={field.validate}
      onChange={field.setValue}
      placeholder={placeholder}
      prefix={prefix}
      required={required}
      showCharCount={showCharCount}
      suffix={suffix}
      value={field.value ?? ""}
      wrapperClassName={wrapperClassName}
    />
  );
}
