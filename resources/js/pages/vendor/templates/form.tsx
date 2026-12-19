import { XFormConditional } from "@/components/x/form/components/x-form-conditional";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormRepeater } from "@/components/x/form/components/x-form-repeater";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { XForm } from "@/components/x/form/x-form";
import { XFormSection } from "@/components/x/form/x-form-section";
import { XPage } from "@/components/x/page/x-page";
import { index, store, update } from "@/generated/routes/vendor/templates";

type Option = { label: string; value: string };

type FieldValues = {
  uuid?: string;
  label: string;
  type: string;
  scope: string;
  is_required: boolean;
  options: string;
  help: string;
};

type TemplateValues = {
  name: string;
  description: string;
  status: boolean;
  fields: FieldValues[];
};

type Props = {
  template: (TemplateValues & { uuid: string }) | null;
  fieldTypes: Option[];
  scopes: Option[];
};

const NEW_FIELD: FieldValues = {
  help: "",
  is_required: false,
  label: "",
  options: "",
  scope: "device",
  type: "text",
};

const WITH_OPTIONS = new Set(["select", "multiselect"]);

export default function TemplateForm({ template, fieldTypes, scopes }: Props) {
  const title = template ? `Edit ${template.name}` : "Add template";

  return (
    <XPage
      breadcrumbs={[
        { href: index.url(), label: "Service templates" },
        { label: title },
      ]}
    >
      <XForm<TemplateValues>
        action={template ? update.url(template.uuid) : store.url()}
        defaultValues={
          template ?? { description: "", fields: [], name: "", status: true }
        }
        method={template ? "put" : "post"}
        submitLabel="Save template"
        title={title}
      >
        <XFormSection title="Template">
          <XFormInput
            label="Name"
            name="name"
            placeholder="Laptop Repair"
            required
          />
          <XFormSwitch label="Active (offered at the counter)" name="status" />
          <XFormTextArea
            label="Description"
            name="description"
            wrapperClassName="col-span-full"
          />
        </XFormSection>

        <XFormSection
          description="Customer name, phone and email are on every ticket already. Device fields are saved with the device and reused on its next visit; visit fields are asked every time."
          title="Fields"
        >
          <XFormRepeater
            addButtonText="Add field"
            defaultItem={NEW_FIELD}
            label="Fields"
            name="fields"
            sortable
            wrapperClassName="col-span-full"
          >
            {(row) => (
              <div className="grid gap-3 md:grid-cols-4">
                <XFormInput
                  label="Label"
                  name={`fields.${row}.label`}
                  required
                />
                <XFormDropdown
                  label="Type"
                  name={`fields.${row}.type`}
                  options={fieldTypes}
                  required
                />
                <XFormDropdown
                  label="Saved with"
                  name={`fields.${row}.scope`}
                  options={scopes}
                  required
                />
                <XFormSwitch
                  label="Required"
                  name={`fields.${row}.is_required`}
                />
                <XFormConditional
                  clear={[`fields.${row}.options`]}
                  when={(data) =>
                    WITH_OPTIONS.has(
                      (data as TemplateValues).fields?.[row]?.type ?? ""
                    )
                  }
                >
                  <XFormTextArea
                    description="One choice per line."
                    label="Choices"
                    name={`fields.${row}.options`}
                    required
                    wrapperClassName="md:col-span-2"
                  />
                </XFormConditional>
                <XFormInput
                  label="Help text"
                  name={`fields.${row}.help`}
                  wrapperClassName="md:col-span-2"
                />
              </div>
            )}
          </XFormRepeater>
        </XFormSection>
      </XForm>
    </XPage>
  );
}
