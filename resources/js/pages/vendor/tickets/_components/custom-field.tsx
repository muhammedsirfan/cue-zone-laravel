import { XFormCheckBox } from "@/components/x/form/components/x-form-checkbox";
import { XFormCheckboxGroup } from "@/components/x/form/components/x-form-checkbox-group";
import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";

export type FieldSchema = {
  uuid: string;
  key: string;
  label: string;
  type: string;
  is_required: boolean;
  is_public: boolean;
  options: string[];
  help: string | null;
};

const INPUT_TYPES: Record<string, "email" | "number" | "tel" | "text"> = {
  email: "email",
  number: "number",
  phone: "tel",
  text: "text",
};

/** Renders one shop-defined ticket field as the matching XForm control. */
export function CustomField({
  field,
  disabled = false,
}: {
  field: FieldSchema;
  disabled?: boolean;
}) {
  const name = `custom_fields.${field.key}`;
  const common = {
    description: field.help ?? undefined,
    disabled,
    label: field.label,
    name,
    required: field.is_required,
  };
  const choices = field.options.map((option) => ({
    label: option,
    value: option,
  }));

  switch (field.type) {
    case "textarea":
      return <XFormTextArea {...common} wrapperClassName="col-span-full" />;
    case "date":
      return <XFormDatePicker {...common} />;
    case "select":
      return <XFormDropdown {...common} options={choices} />;
    case "multiselect":
      return <XFormCheckboxGroup {...common} columns={2} options={choices} />;
    case "checkbox":
      return <XFormCheckBox {...common} />;
    default:
      return (
        <XFormInput {...common} type={INPUT_TYPES[field.type] ?? "text"} />
      );
  }
}

export function blankAnswers(
  fields: FieldSchema[],
  current: Record<string, unknown> = {}
): Record<string, unknown> {
  return Object.fromEntries(
    fields.map((field) => {
      if (field.key in current) {
        return [field.key, current[field.key]];
      }

      if (field.type === "multiselect") {
        return [field.key, []];
      }

      return [field.key, field.type === "checkbox" ? false : ""];
    })
  );
}
