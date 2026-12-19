import { XOtp } from "@/components/x/components/x-otp";
import { useXField } from "../use-x-field";

type XFormOtpProps = {
  name: string;
  label?: string;
  description?: string;
  length?: number;
  groupSize?: number;
  mask?: boolean;
  validationType?: "numeric" | "alphanumeric" | "alpha" | "none";
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound one-time-code input: reads/writes `data[name]`, shows
 * `errors[name]`, and validates once every slot is filled. Delegates all UI to
 * `XOtp`.
 */
export function XFormOtp({ name, disabled, ...rest }: XFormOtpProps) {
  const field = useXField<string | null>(name);

  return (
    <XOtp
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={field.setValue}
      onComplete={field.setValueAndValidate}
      value={field.value ?? ""}
    />
  );
}
