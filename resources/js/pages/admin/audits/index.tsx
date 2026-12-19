import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import {
  exportMethod as auditsExport,
  index as auditsIndex,
} from "@/generated/routes/admin/audits";
import { formatDateTime } from "@/lib/datetime";
import { Entity } from "@/lib/permissions";
import { AuditEventBadge } from "./_components/audit-event-badge";

type Audit = {
  id: number;
  event: string;
  user_name: string;
  auditable_type: string;
  auditable_id: number | string;
  auditable_label: string;
  changed_fields: string;
  ip_address: string | null;
  tags: string | null;
  created_at: string | null;
};

const columns: XDataTableColumn<Audit>[] = [
  {
    cell: ({ row }) => (
      <span className="text-sm whitespace-nowrap">
        {row.original.created_at
          ? formatDateTime(row.original.created_at)
          : "—"}
      </span>
    ),
    enableColumnFilter: true,
    enableSorting: true,
    header: "When",
    id: "created_at",
    meta: { label: "When", variant: "dateRange" },
  },
  {
    cell: ({ row }) => (
      <span className="truncate font-medium">{row.original.user_name}</span>
    ),
    enableColumnFilter: true,
    header: "Actor",
    id: "user.name",
    meta: { label: "Actor", variant: "text" },
  },
  {
    cell: ({ row }) => <AuditEventBadge event={row.original.event} />,
    enableColumnFilter: true,
    enableSorting: true,
    header: "Event",
    id: "event",
    meta: { label: "Event", variant: "text" },
  },
  {
    cell: ({ row }) => (
      <span className="whitespace-nowrap">{row.original.auditable_label}</span>
    ),
    enableColumnFilter: true,
    enableSorting: true,
    header: "Record",
    id: "auditable_type",
    meta: { label: "Record", variant: "text" },
  },
  {
    cell: ({ row }) => (
      <span className="text-muted-foreground truncate text-sm">
        {row.original.changed_fields || "—"}
      </span>
    ),
    header: "Changed",
    id: "changed_fields",
    meta: { label: "Changed" },
  },
  {
    cell: ({ row }) => (
      <span className="text-muted-foreground text-sm whitespace-nowrap">
        {row.original.ip_address ?? "—"}
      </span>
    ),
    enableColumnFilter: true,
    header: "IP Address",
    id: "ip_address",
    meta: { label: "IP Address", variant: "text" },
  },
  {
    cell: ({ row }) =>
      row.original.tags ? (
        <span className="text-muted-foreground text-xs">
          {row.original.tags}
        </span>
      ) : (
        "—"
      ),
    enableColumnFilter: true,
    header: "Tags",
    id: "tags",
    meta: { label: "Tags", variant: "text" },
  },
];

const breadcrumbs: XBreadcrumbItem[] = [{ label: "Audit Log" }];

export default function Audits() {
  return (
    <XPage breadcrumbs={breadcrumbs}>
      <XDataTable<Audit>
        columns={columns}
        enableColumnPinning
        enableColumnResizing
        entity={Entity.Audits}
        exportUrl={auditsExport.url()}
        propKey="audits"
        queuedExportKey="audits"
        routeUrl={auditsIndex.url()}
        title="Audit Log"
      />
    </XPage>
  );
}
