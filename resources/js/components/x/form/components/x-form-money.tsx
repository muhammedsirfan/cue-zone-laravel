import type { ReactNode } from "react";
import { XMoney } from "@/components/x/components/x-money";
import { useXField } from "../use-x-field";

type XFormMoneyProps = {
  name: string;
  label?: string;
  description?: string;
  currency?: ReactNode;
  suffix?: ReactNode;
  precision?: number;
  locale?: string;
  placeholder?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound money input: reads/writes the number at `data[name]`, shows
 * `errors[name]`, and validates on blur (formatting settles on blur, so
 * validating per keystroke would fire on every partial amount).
 *
 * Stores a plain number. If the server keeps money in minor units, convert in
 * the form's `transform` rather than here — the field should not have to know.
 */
export function XFormMoney({ name, disabled, ...rest }: XFormMoneyProps) {
  const field = useXField<number | null>(name);

  return (
    <XMoney
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onBlur={field.validate}
      onChange={field.setValue}
      value={typeof field.value === "number" ? field.value : null}
    />
  );
}
