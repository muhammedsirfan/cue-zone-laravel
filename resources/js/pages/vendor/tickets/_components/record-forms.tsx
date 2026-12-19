import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormRepeater } from "@/components/x/form/components/x-form-repeater";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { XForm, type XFormValues } from "@/components/x/form/x-form";
import { record } from "@/generated/routes/vendor/tickets";

export type RecordType =
  | "inspection"
  | "estimate"
  | "approval"
  | "repair"
  | "test"
  | "handover";

type Line = {
  kind: string;
  description: string;
  quantity: string;
  unit_price: string;
};

const BLANK_LINE: Line = {
  description: "",
  kind: "part",
  quantity: "1",
  unit_price: "",
};

const KINDS = [
  { label: "Part", value: "part" },
  { label: "Labour", value: "labour" },
  { label: "Other", value: "other" },
];

const TITLES: Record<RecordType, string> = {
  approval: "Record the customer's decision",
  estimate: "Make an estimate",
  handover: "Hand the item back",
  inspection: "Record the inspection",
  repair: "Record the repair",
  test: "Record a test",
};

const DEFAULTS: Record<RecordType, XFormValues> = {
  approval: {
    channel: "phone",
    decided_by_name: "",
    decision: "approved",
    reason: "",
  },
  estimate: { lines: [BLANK_LINE], notes: "" },
  handover: { amount_collected: "", collected_by_name: "", notes: "" },
  inspection: { findings: "" },
  repair: { notes: "" },
  test: { notes: "", outcome: "passed" },
};

function Notes({
  name = "notes",
  label = "Notes",
  required = false,
}: {
  name?: string;
  label?: string;
  required?: boolean;
}) {
  return (
    <XFormTextArea
      label={label}
      name={name}
      required={required}
      wrapperClassName="col-span-full"
    />
  );
}

function Fields({ type }: { type: RecordType }) {
  switch (type) {
    case "inspection":
      return <Notes label="Findings" name="findings" required />;
    case "estimate":
      return (
        <>
          <XFormRepeater
            addButtonText="Add line"
            defaultItem={BLANK_LINE}
            label="Lines"
            minItems={1}
            name="lines"
            wrapperClassName="col-span-full"
          >
            {(index) => (
              <div className="grid gap-3 md:grid-cols-2">
                <XFormDropdown
                  label="Kind"
                  name={`lines.${index}.kind`}
                  options={KINDS}
                  required
                />
                <XFormInput
                  label="Description"
                  name={`lines.${index}.description`}
                  required
                />
                <XFormInput
                  label="Quantity"
                  min={0}
                  name={`lines.${index}.quantity`}
                  type="number"
                />
                <XFormInput
                  label="Unit price"
                  min={0}
                  name={`lines.${index}.unit_price`}
                  required
                  type="number"
                />
              </div>
            )}
          </XFormRepeater>
          <Notes />
        </>
      );
    case "approval":
      return (
        <>
          <XFormDropdown
            label="Decision"
            name="decision"
            options={[
              { label: "Approved", value: "approved" },
              { label: "Declined", value: "rejected" },
            ]}
            required
          />
          <XFormDropdown
            label="How they answered"
            name="channel"
            options={[
              { label: "In person", value: "in_person" },
              { label: "Phone", value: "phone" },
              { label: "Message", value: "message" },
            ]}
            required
          />
          <XFormInput label="Who decided" name="decided_by_name" required />
          <Notes label="Reason (needed when declined)" name="reason" />
        </>
      );
    case "repair":
      return <Notes label="Work done" required />;
    case "test":
      return (
        <>
          <XFormDropdown
            label="Outcome"
            name="outcome"
            options={[
              { label: "Passed", value: "passed" },
              { label: "Failed", value: "failed" },
            ]}
            required
          />
          <Notes />
        </>
      );
    case "handover":
      return (
        <>
          <XFormInput label="Collected by" name="collected_by_name" required />
          <XFormInput
            label="Amount collected"
            min={0}
            name="amount_collected"
            type="number"
          />
          <Notes />
        </>
      );
  }
}

export function RecordForm({
  ticket,
  type,
}: {
  ticket: string;
  type: RecordType;
}) {
  return (
    <XForm
      action={record.url({ ticket, type })}
      defaultValues={DEFAULTS[type]}
      inPageHeader={false}
      method="post"
      submitLabel="Save"
      title={TITLES[type]}
    >
      <Fields type={type} />
    </XForm>
  );
}
