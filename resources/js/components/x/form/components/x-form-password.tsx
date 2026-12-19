import { useState } from "react";
import { InputGroupButton } from "@/components/shadcn/ui/input-group";
import { XInputBox } from "@/components/x/components/x-input-box";
import { XPassword } from "@/components/x/components/x-password";
import { generatePassword } from "@/lib/generate-password";
import { useXField } from "../use-x-field";

type XFormPasswordProps = {
  name: string;
  label?: string;
  description?: string;
  placeholder?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
  autoComplete?: string;
  /** Adds a Generate button that fills the field and shows the password. */
  generate?: boolean;
};

/**
 * Form-bound password input: reads/writes `data[name]`, shows `errors[name]`,
 * and validates on blur. Delegates all UI to `XPassword`.
 */
export function XFormPassword({
  name,
  label,
  description,
  placeholder,
  wrapperClassName,
  className,
  disabled,
  required,
  autoComplete,
  generate,
}: XFormPasswordProps) {
  const field = useXField<string | null>(name);
  const [generated, setGenerated] = useState(false);
  const [announcement, setAnnouncement] = useState("");
  const isDisabled = disabled || field.processing;
  const value = field.value ?? "";

  if (generate) {
    return (
      <>
        <XInputBox<string | null>
          autoComplete={autoComplete}
          className={className}
          description={description}
          disabled={isDisabled}
          error={field.error}
          id={name}
          label={label}
          onBlur={field.validate}
          onChange={field.setValue}
          placeholder={placeholder}
          required={required}
          suffix={
            <InputGroupButton
              disabled={isDisabled}
              onClick={() => {
                field.setValue(generatePassword());
                field.clearError();
                setGenerated(true);
                setAnnouncement("Password generated");
              }}
              size="xs"
              type="button"
            >
              Generate
            </InputGroupButton>
          }
          type={generated ? "text" : "password"}
          value={value}
          wrapperClassName={wrapperClassName}
        />
        <p aria-live="polite" className="sr-only" role="status">
          {announcement}
        </p>
      </>
    );
  }

  return (
    <XPassword
      autoComplete={autoComplete}
      className={className}
      description={description}
      disabled={isDisabled}
      error={field.error}
      id={name}
      label={label}
      onBlur={field.validate}
      onChange={field.setValue}
      placeholder={placeholder}
      required={required}
      value={value}
      wrapperClassName={wrapperClassName}
    />
  );
}
