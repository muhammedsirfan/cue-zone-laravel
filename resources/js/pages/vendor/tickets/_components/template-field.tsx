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
  scope: "device" | "visit";
  is_required: boolean;
  options: string[];
  help: string | null;
};

const INPUT_TYPES: Record<string, "email" | "number" | "tel" | "text"> = {
  email: "email",
  number: "number",
  phone: "tel",
  text: "text",
};

/** Renders one vendor-defined field as the matching XForm control. */
export function TemplateField({
  field,
  disabled = false,
}: {
  field: FieldSchema;
  disabled?: boolean;
}) {
  const name = `${field.scope}.${field.key}`;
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
  scope: FieldSchema["scope"]
): Record<string, unknown> {
  return Object.fromEntries(
    fields
      .filter((field) => field.scope === scope)
      .map((field) => {
        if (field.type === "multiselect") {
          return [field.key, []];
        }

        return [field.key, field.type === "checkbox" ? false : ""];
      })
  );
}
