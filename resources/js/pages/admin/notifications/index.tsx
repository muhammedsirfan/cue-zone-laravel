import { Badge } from "@/components/shadcn/ui/badge";
import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type {
  XDataTableColumn,
  XDataTableTab,
} from "@/components/x/table/x-data-table-type";
import {
  bulkDestroy as campaignsBulkDestroy,
  destroy as campaignsDestroy,
  exportMethod as campaignsExport,
  index as campaignsIndex,
  show as campaignsShow,
} from "@/generated/routes/admin/notifications";
import { formatDateTime } from "@/lib/datetime";
import { Entity } from "@/lib/permissions";

/** Campaign dates are historical facts, so they render read-only. */
type Campaign = {
  id: number;
  uuid: string;
  title: string;
  body: string;
  audience: string;
  category: string;
  channels: string[];
  state: string;
  recipients_count: number;
  sent_count: number;
  failed_count: number;
  scheduled_at: string | null;
  sent_at: string | null;
  created_at: string;
  created_by_name: string | null;
};

const CHANNEL_LABELS: Record<string, string> = {
  database: "In-app",
  fcm: "Push",
  mail: "Email",
};

const STATE_OPTIONS = [
  { label: "Draft", value: "draft" },
  { label: "Cancelled", value: "cancelled" },
  { label: "Scheduled", value: "scheduled" },
  { label: "Queued", value: "queued" },
  { label: "Sending", value: "sending" },
  { label: "Sent", value: "sent" },
  { label: "Failed", value: "failed" },
];

const AUDIENCE_OPTIONS = [
  { label: "User filters", value: "filters" },
  { label: "Specific users", value: "users" },
  { label: "Device attributes", value: "devices" },
  { label: "Topic", value: "topic" },
  { label: "Customers", value: "customers" },
  { label: "Specific customers", value: "customer_list" },
  { label: "Customers by topic", value: "customer_topic" },
];

const STATE_VARIANTS: Record<
  string,
  "default" | "secondary" | "destructive" | "outline"
> = {
  cancelled: "outline",
  draft: "outline",
  failed: "destructive",
  queued: "secondary",
  scheduled: "secondary",
  sending: "secondary",
  sent: "default",
};

const columns: XDataTableColumn<Campaign>[] = [
  {
    cell: ({ row }) => (
      <div className="min-w-0">
        <p className="truncate font-medium">{row.original.title}</p>
        <p className="text-muted-foreground truncate text-xs">
          {row.original.body}
        </p>
      </div>
    ),
    enableColumnFilter: true,
    enableSorting: true,
    header: "Campaign",
    id: "title",
    meta: { label: "Title", variant: "text" },
  },
  {
    cell: ({ row }) => (
      <Badge variant={STATE_VARIANTS[row.original.state] ?? "outline"}>
        {STATE_OPTIONS.find((o) => o.value === row.original.state)?.label ??
          row.original.state}
      </Badge>
    ),
    enableColumnFilter: true,
    enableSorting: true,
    header: "State",
    id: "state",
    meta: { label: "State", options: STATE_OPTIONS, variant: "multiSelect" },
  },
  {
    cell: ({ row }) =>
      AUDIENCE_OPTIONS.find((o) => o.value === row.original.audience)?.label ??
      row.original.audience,
    enableColumnFilter: true,
    header: "Audience",
    id: "audience",
    meta: {
      label: "Audience",
      options: AUDIENCE_OPTIONS,
      variant: "multiSelect",
    },
  },
  {
    cell: ({ row }) => (
      <div className="flex flex-wrap gap-1">
        {row.original.channels.map((channel) => (
          <Badge key={channel} variant="outline">
            {CHANNEL_LABELS[channel] ?? channel}
          </Badge>
        ))}
      </div>
    ),
    header: "Channels",
    id: "channels",
  },
  {
    cell: ({ row }) => (
      <span className="tabular-nums">{row.original.recipients_count}</span>
    ),
    header: "Users",
    id: "recipients_count",
  },
  {
    cell: ({ row }) => (
      <span className="tabular-nums">
        <span className="text-foreground">{row.original.sent_count}</span>
        {row.original.failed_count > 0 && (
          <span className="text-destructive">
            {" "}
            / {row.original.failed_count} failed
          </span>
        )}
      </span>
    ),
    enableSorting: true,
    header: "Delivered",
    id: "sent_count",
  },
  {
    cell: ({ row }) => (
      <span className="text-sm whitespace-nowrap">
        {formatDateTime(row.original.sent_at ?? row.original.scheduled_at)}
      </span>
    ),
    enableSorting: true,
    header: "Sent / Scheduled",
    id: "scheduled_at",
  },
  {
    cell: ({ row }) => row.original.created_by_name ?? "—",
    header: "Created By",
    id: "created_by_name",
  },
];

const breadcrumbs: XBreadcrumbItem[] = [{ label: "Notifications" }];

const tabs: XDataTableTab[] = [
  { filter: { id: "state", value: "sent" }, label: "Sent" },
  { filter: { id: "state", value: "scheduled" }, label: "Scheduled" },
  { filter: { id: "state", value: "failed" }, label: "Failed" },
  { filter: { id: "state", value: "cancelled" }, label: "Cancelled" },
];

export default function Notifications() {
  return (
    <XPage breadcrumbs={breadcrumbs}>
      <XDataTable<Campaign>
        actionRoutes={{
          destroy: (row) => campaignsDestroy(row.uuid).url,
          view: (row) => campaignsShow(row.uuid).url,
        }}
        actions={[{ action: "view" }, { action: "delete" }]}
        bulkDestroyUrl={campaignsBulkDestroy.url()}
        columns={columns}
        enableColumnPinning
        enableColumnResizing
        entity={Entity.Notifications}
        exportUrl={campaignsExport.url()}
        propKey="campaigns"
        routeUrl={campaignsIndex.url()}
        tabs={tabs}
        title="Push Notifications"
        titleButtons={[{ label: "New campaign", type: "create" }]}
      />
    </XPage>
  );
}
