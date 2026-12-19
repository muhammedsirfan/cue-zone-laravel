import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTags } from "@/components/x/form/components/x-form-tags";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";

export type ItemValues = {
  item_type: string;
  brand: string;
  model: string;
  identifier: string;
  accessories: string[];
  condition_notes: string;
  problem: string;
};

export const NEW_ITEM: ItemValues = {
  accessories: [],
  brand: "",
  condition_notes: "",
  identifier: "",
  item_type: "",
  model: "",
  problem: "",
};

const ACCESSORIES = ["Charger", "Cable", "Bag", "Case", "Box", "SIM card"];

/** The fields of one item, under `prefix` ("items.0" or "item"). */
export function ItemFields({
  prefix,
  identifierLabel,
  problemRequired = false,
}: {
  prefix: string;
  identifierLabel: string;
  problemRequired?: boolean;
}) {
  return (
    <div className="grid gap-3 md:grid-cols-4">
      <XFormInput
        label="Item"
        name={`${prefix}.item_type`}
        placeholder="Laptop"
        required
      />
      <XFormInput label="Brand" name={`${prefix}.brand`} />
      <XFormInput label="Model" name={`${prefix}.model`} />
      <XFormInput label={identifierLabel} name={`${prefix}.identifier`} />
      <XFormTextArea
        label="What is wrong"
        name={`${prefix}.problem`}
        required={problemRequired}
        wrapperClassName="md:col-span-2"
      />
      <XFormTextArea
        label="Condition on arrival"
        name={`${prefix}.condition_notes`}
        wrapperClassName="md:col-span-2"
      />
      <div className="md:col-span-4">
        <XFormTags
          label="Accessories received"
          maxTags={20}
          name={`${prefix}.accessories`}
          options={ACCESSORIES}
        />
      </div>
    </div>
  );
}
