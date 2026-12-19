import { XFormConditional } from "@/components/x/form/components/x-form-conditional";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormRepeater } from "@/components/x/form/components/x-form-repeater";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { XForm } from "@/components/x/form/x-form";
import { XFormSection } from "@/components/x/form/x-form-section";
import { XPage } from "@/components/x/page/x-page";
import { index, store, update } from "@/generated/routes/vendor/service-types";

type Option = { label: string; value: string };

type FieldValues = {
  uuid?: string;
  label: string;
  type: string;
  is_required: boolean;
  is_public: boolean;
  options: string;
  help: string;
};

type TypeValues = {
  name: string;
  description: string;
  item_identifier_label: string;
  status: boolean;
  fields: FieldValues[];
};

type Props = {
  serviceType: (TypeValues & { uuid: string }) | null;
  fieldTypes: Option[];
};

const NEW_FIELD: FieldValues = {
  help: "",
  is_public: false,
  is_required: false,
  label: "",
  options: "",
  type: "text",
};

const WITH_OPTIONS = new Set(["select", "multiselect"]);

export default function ServiceTypeForm({ serviceType, fieldTypes }: Props) {
  const title = serviceType ? `Edit ${serviceType.name}` : "Add service type";

  return (
    <XPage
      breadcrumbs={[
        { href: index.url(), label: "Service types" },
        { label: title },
      ]}
    >
      <XForm<TypeValues>
        action={serviceType ? update.url(serviceType.uuid) : store.url()}
        defaultValues={
          serviceType ?? {
            description: "",
            fields: [],
            item_identifier_label: "Serial number",
            name: "",
            status: true,
          }
        }
        method={serviceType ? "put" : "post"}
        submitLabel="Save service type"
        title={title}
      >
        <XFormSection title="Service type">
          <XFormInput
            label="Name"
            name="name"
            placeholder="Laptop repair"
            required
          />
          <XFormInput
            description="What the item's identifier is called: Serial number, IMEI, Plate number."
            label="Identifier label"
            name="item_identifier_label"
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
          description="The customer and the items (type, brand, model, identifier, accessories, condition, problem) are on every ticket already. Add only what else this kind of job needs. A field removed here leaves new tickets; old tickets keep its answer."
          title="Ticket fields"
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
                <XFormSwitch
                  label="Show the customer"
                  name={`fields.${row}.is_public`}
                />
                <XFormSwitch
                  label="Required"
                  name={`fields.${row}.is_required`}
                />
                <XFormConditional
                  clear={[`fields.${row}.options`]}
                  when={(data) =>
                    WITH_OPTIONS.has(
                      (data as TypeValues).fields?.[row]?.type ?? ""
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
