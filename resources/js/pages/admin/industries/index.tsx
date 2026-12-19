import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import {
  destroy,
  index,
  store,
  update,
} from "@/generated/routes/admin/industries";
import { Entity } from "@/lib/permissions";

type Industry = {
  uuid: string;
  name: string;
  description: string | null;
  status: number;
  vendors_count: number;
};

type IndustryValues = {
  uuid?: string;
  name: string;
  description: string;
  status: boolean;
};

const EMPTY: IndustryValues = { description: "", name: "", status: true };

const columns: XDataTableColumn<Industry>[] = [
  { enableColumnFilter: true, enableSorting: true, header: "Name", id: "name" },
  {
    cell: ({ row }) => row.original.description ?? "—",
    enableSorting: false,
    header: "Description",
    id: "description",
  },
  {
    enableSorting: false,
    header: "Vendors",
    id: "vendors_count",
  },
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

export default function Industries() {
  const { openSheet, sheet } = useXFormSheet<IndustryValues>();
  const editing = sheet.values?.uuid;

  return (
    <XPage breadcrumbs={[{ label: "Industries" }]}>
      <XFormSheet
        action={editing ? update(editing).url : store.url()}
        method={editing ? "put" : "post"}
        sheet={sheet}
        title={editing ? "Edit industry" : "Add industry"}
      >
        <XFormInput label="Name" name="name" required />
        <XFormTextArea label="Description" name="description" />
        <XFormSwitch label="Active" name="status" />
      </XFormSheet>

      <XDataTable<Industry>
        actionRoutes={{ destroy: (row) => destroy(row.uuid).url }}
        actions={[
          {
            action: "edit",
            onClick: (row) =>
              openSheet({
                description: row.description ?? "",
                name: row.name,
                status: row.status === 1,
                uuid: row.uuid,
              }),
          },
          { action: "delete" },
        ]}
        columns={columns}
        entity={Entity.Industries}
        propKey="industries"
        routeUrl={index.url()}
        title="Industries"
        titleButtons={[
          {
            label: "Add industry",
            onClick: () => openSheet(EMPTY),
            type: "create",
          },
        ]}
      />
    </XPage>
  );
}
