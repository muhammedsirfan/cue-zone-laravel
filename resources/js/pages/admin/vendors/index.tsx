import { router } from "@inertiajs/react";
import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import { create, index, show } from "@/generated/routes/admin/vendors";
import { formatDate } from "@/lib/datetime";
import { Entity } from "@/lib/permissions";
import { VendorStatusBadge } from "./_components/vendor-status-badge";

type Vendor = {
  uuid: string;
  name: string;
  industry: string | null;
  plan: string | null;
  monthly_amount: string | null;
  renews_on: string | null;
  status: string;
  status_label: string;
  users_count: number;
};

type Option = { label: string; value: string };

const buildColumns = (statuses: Option[]): XDataTableColumn<Vendor>[] => [
  {
    enableColumnFilter: true,
    enableSorting: true,
    header: "Vendor",
    id: "name",
  },
  {
    cell: ({ row }) => row.original.industry ?? "—",
    enableSorting: false,
    header: "Industry",
    id: "industry",
  },
  {
    cell: ({ row }) =>
      row.original.plan
        ? `${row.original.plan} · ${row.original.monthly_amount}/month`
        : "—",
    enableSorting: false,
    header: "Plan",
    id: "plan",
  },
  {
    cell: ({ row }) =>
      row.original.renews_on ? formatDate(row.original.renews_on) : "—",
    enableSorting: false,
    header: "Next due",
    id: "renews_on",
  },
  { enableSorting: false, header: "Users", id: "users_count" },
  {
    cell: ({ row }) => (
      <VendorStatusBadge
        label={row.original.status_label}
        status={row.original.status}
      />
    ),
    enableColumnFilter: true,
    enableSorting: false,
    header: "Status",
    id: "status",
    meta: {
      label: "Status",
      options: statuses,
      variant: "multiSelect" as const,
    },
  },
];

export default function Vendors({ statuses }: { statuses: Option[] }) {
  return (
    <XPage breadcrumbs={[{ label: "Vendors" }]}>
      <XDataTable<Vendor>
        actionRoutes={{ view: (row) => show(row.uuid).url }}
        actions={[{ action: "view" }]}
        columns={buildColumns(statuses)}
        entity={Entity.Vendors}
        propKey="vendors"
        routeUrl={index.url()}
        title="Vendors"
        titleButtons={[
          {
            label: "Onboard vendor",
            onClick: () => router.visit(create.url()),
            type: "create",
          },
        ]}
      />
    </XPage>
  );
}
