import { XPhone } from "@/components/x/components/x-phone";
import { useXField } from "../use-x-field";

type XFormPhoneProps = {
  name?: string;
  namePhoneCode?: string;
  namePhoneNumber?: string;
  label?: string;
  description?: string;
  wrapperClassName?: string;
  codeClassName?: string;
  numberClassName?: string;
  numberPlaceholder?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound phone input. Bind either two separate fields via
 * `namePhoneCode`/`namePhoneNumber`, or a single field via `name` (which is
 * used as a base for `${name}_code` / `${name}_number`). Delegates all UI to
 * `XPhone`.
 */
export function XFormPhone({
  name,
  namePhoneCode,
  namePhoneNumber,
  label,
  description,
  wrapperClassName,
  codeClassName,
  numberClassName,
  numberPlaceholder,
  disabled,
  required,
}: XFormPhoneProps) {
  const codeName = namePhoneCode ?? (name ? `${name}_code` : "");
  const numberName = namePhoneNumber ?? (name ? `${name}_number` : "");

  const code = useXField<string>(codeName);
  const number = useXField<string>(numberName);

  return (
    <XPhone
      codeClassName={codeClassName}
      codeId={codeName}
      codeValue={code.value ?? ""}
      description={description}
      disabled={disabled || number.processing}
      error={number.error ?? code.error}
      label={label}
      numberClassName={numberClassName}
      numberId={numberName}
      numberPlaceholder={numberPlaceholder}
      numberValue={number.value ?? ""}
      onCodeChange={code.setValueAndValidate}
      onNumberBlur={number.validate}
      onNumberChange={number.setValue}
      required={required}
      wrapperClassName={wrapperClassName}
    />
  );
}
