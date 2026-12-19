import { XFormCheckboxGroup } from "@/components/x/form/components/x-form-checkbox-group";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import { destroy, index, store, update } from "@/generated/routes/admin/plans";
import { Entity } from "@/lib/permissions";

type Plan = {
  uuid: string;
  name: string;
  description: string | null;
  monthly_price: string;
  currency: string;
  max_users: number;
  max_roles: number;
  trial_days: number;
  features: string[];
  status: number;
  subscriptions_count: number;
};

type PlanValues = {
  uuid?: string;
  name: string;
  description: string;
  monthly_price: string;
  currency: string;
  max_users: string;
  max_roles: string;
  trial_days: string;
  features: string[];
  status: boolean;
};

type Option = { label: string; value: string; disabled?: boolean };

const CURRENCIES: Option[] = [
  "AED",
  "INR",
  "SAR",
  "OMR",
  "QAR",
  "KWD",
  "BHD",
  "USD",
].map((code) => ({ label: code, value: code }));

const EMPTY: PlanValues = {
  currency: "AED",
  description: "",
  features: [],
  max_roles: "5",
  max_users: "10",
  monthly_price: "",
  name: "",
  status: true,
  trial_days: "0",
};

const columns: XDataTableColumn<Plan>[] = [
  { enableColumnFilter: true, enableSorting: true, header: "Plan", id: "name" },
  {
    cell: ({ row }) =>
      `${row.original.currency} ${row.original.monthly_price} / month`,
    enableSorting: true,
    header: "Monthly price",
    id: "monthly_price",
  },
  {
    cell: ({ row }) =>
      `${row.original.max_users} users · ${row.original.max_roles} roles`,
    enableSorting: false,
    header: "Limits",
    id: "limits",
  },
  {
    cell: ({ row }) =>
      row.original.trial_days > 0 ? `${row.original.trial_days} days` : "—",
    enableSorting: false,
    header: "Trial",
    id: "trial_days",
  },
  { enableSorting: false, header: "Vendors", id: "subscriptions_count" },
  {
    cell: ({ row }) => (row.original.status === 1 ? "Active" : "Inactive"),
    enableColumnFilter: true,
    enableSorting: false,
    header: "Status",
    id: "status",
    meta: {
      label: "Status",
      options: [
        { label: "Active", value: "1" },
        { label: "Inactive", value: "0" },
      ],
      variant: "multiSelect" as const,
    },
  },
];

export default function Plans({ features }: { features: Option[] }) {
  const { openSheet, sheet } = useXFormSheet<PlanValues>();
  const editing = sheet.values?.uuid;

  return (
    <XPage breadcrumbs={[{ label: "Plans" }]}>
      <XFormSheet
        action={editing ? update(editing).url : store.url()}
        description={
          editing
            ? "Price changes apply to new vendors only. Vendors already on this plan keep their agreed monthly charge."
            : undefined
        }
        method={editing ? "put" : "post"}
        sheet={sheet}
        size="lg"
        title={editing ? "Edit plan" : "Add plan"}
      >
        <XFormInput label="Plan name" name="name" required />
        <XFormInput
          inputMode="decimal"
          label="Monthly price"
          name="monthly_price"
          required
          type="number"
        />
        <XFormDropdown
          label="Currency"
          name="currency"
          options={CURRENCIES}
          required
        />
        <XFormInput
          label="Trial days (0 = no trial)"
          min={0}
          name="trial_days"
          required
          type="number"
        />
        <XFormInput
          label="Maximum users"
          min={1}
          name="max_users"
          required
          type="number"
        />
        <XFormInput
          label="Maximum roles"
          min={1}
          name="max_roles"
          required
          type="number"
        />
        <XFormCheckboxGroup
          columns={2}
          label="Features"
          name="features"
          options={features}
          wrapperClassName="col-span-full"
        />
        <XFormTextArea
          label="Description"
          name="description"
          wrapperClassName="col-span-full"
        />
        <XFormSwitch label="Active (offered at onboarding)" name="status" />
      </XFormSheet>

      <XDataTable<Plan>
        actionRoutes={{ destroy: (row) => destroy(row.uuid).url }}
        actions={[
          {
            action: "edit",
            onClick: (row) =>
              openSheet({
                currency: row.currency,
                description: row.description ?? "",
                features: row.features,
                max_roles: String(row.max_roles),
                max_users: String(row.max_users),
                monthly_price: row.monthly_price,
                name: row.name,
                status: row.status === 1,
                trial_days: String(row.trial_days),
                uuid: row.uuid,
              }),
          },
          { action: "delete" },
        ]}
        columns={columns}
        entity={Entity.Plans}
        propKey="plans"
        routeUrl={index.url()}
        title="Plans"
        titleButtons={[
          {
            label: "Add plan",
            onClick: () => openSheet(EMPTY),
            type: "create",
          },
        ]}
      />
    </XPage>
  );
}
