import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import { destroy, index, store, update } from "@/generated/routes/admin/offers";
import { formatDate } from "@/lib/datetime";
import { Entity } from "@/lib/permissions";

type Offer = {
  uuid: string;
  name: string;
  plan_id: string;
  plan_name: string;
  discount_type: string;
  value: string;
  offer_price: string;
  starts_on: string;
  ends_on: string;
  status: number;
};

type OfferValues = {
  uuid?: string;
  plan_id: string;
  name: string;
  discount_type: string;
  value: string;
  starts_on: string;
  ends_on: string;
  status: boolean;
};

type Option = { label: string; value: string };

const EMPTY: OfferValues = {
  discount_type: "percent",
  ends_on: "",
  name: "",
  plan_id: "",
  starts_on: "",
  status: true,
  value: "",
};

const columns: XDataTableColumn<Offer>[] = [
  {
    enableColumnFilter: true,
    enableSorting: true,
    header: "Offer",
    id: "name",
  },
  {
    cell: ({ row }) => row.original.plan_name,
    enableSorting: false,
    header: "Plan",
    id: "plan_name",
  },
  {
    cell: ({ row }) => `${row.original.offer_price} / month`,
    enableSorting: false,
    header: "Offer price",
    id: "offer_price",
  },
  {
    cell: ({ row }) =>
      `${formatDate(row.original.starts_on)} – ${formatDate(row.original.ends_on)}`,
    enableSorting: true,
    header: "Runs",
    id: "starts_on",
  },
  {
    cell: ({ row }) => (row.original.status === 1 ? "Active" : "Inactive"),
    enableSorting: false,
    header: "Status",
    id: "status",
  },
];

export default function Offers({
  plans,
  discountTypes,
}: {
  plans: Option[];
  discountTypes: Option[];
}) {
  const { openSheet, sheet } = useXFormSheet<OfferValues>();
  const editing = sheet.values?.uuid;

  return (
    <XPage breadcrumbs={[{ label: "Offers" }]}>
      <XFormSheet
        action={editing ? update(editing).url : store.url()}
        method={editing ? "put" : "post"}
        sheet={sheet}
        title={editing ? "Edit offer" : "Add offer"}
      >
        <XFormInput label="Offer name" name="name" required />
        <XFormDropdown label="Plan" name="plan_id" options={plans} required />
        <XFormDropdown
          label="Discount type"
          name="discount_type"
          options={discountTypes}
          required
        />
        <XFormInput
          inputMode="decimal"
          label="Value (offer price, or % off)"
          name="value"
          required
          type="number"
        />
        <XFormDatePicker label="Starts on" name="starts_on" required />
        <XFormDatePicker label="Ends on" name="ends_on" required />
        <XFormSwitch label="Active" name="status" />
      </XFormSheet>

      <XDataTable<Offer>
        actionRoutes={{ destroy: (row) => destroy(row.uuid).url }}
        actions={[
          {
            action: "edit",
            onClick: (row) =>
              openSheet({
                discount_type: row.discount_type,
                ends_on: row.ends_on,
                name: row.name,
                plan_id: row.plan_id,
                starts_on: row.starts_on,
                status: row.status === 1,
                uuid: row.uuid,
                value: row.value,
              }),
          },
          { action: "delete" },
        ]}
        columns={columns}
        entity={Entity.Offers}
        propKey="offers"
        routeUrl={index.url()}
        title="Offers"
        titleButtons={[
          {
            label: "Add offer",
            onClick: () => openSheet(EMPTY),
            type: "create",
          },
        ]}
      />
    </XPage>
  );
}
