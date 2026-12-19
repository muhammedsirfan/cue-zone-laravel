import { Badge } from "@/components/shadcn/ui/badge";
import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { XPage } from "@/components/x/page/x-page";
import { SwitchCell } from "@/components/x/table/cells/switch-cell";
import { XDataTable } from "@/components/x/table/x-data-table";
import type {
  XDataTableColumn,
  XDataTableTab,
} from "@/components/x/table/x-data-table-type";
import {
  cell as deviceCell,
  bulkDestroy as devicesBulkDestroy,
  destroy as devicesDestroy,
  exportMethod as devicesExport,
  index as devicesIndex,
} from "@/generated/routes/admin/devices";
import { formatDateTime } from "@/lib/datetime";
import { Entity } from "@/lib/permissions";

type Device = {
  id: number;
  uuid: string;
  user_name: string | null;
  user_email: string | null;
  device_name: string | null;
  device_model: string | null;
  browser: string | null;
  platform: string;
  platform_label: string;
  app_version: string | null;
  push_enabled: boolean;
  status: number;
  last_used_at: string | null;
  is_dead: boolean;
};

const PLATFORM_OPTIONS = [
  { label: "Web", value: "web" },
  { label: "Android", value: "android" },
  { label: "iOS", value: "ios" },
];

const columns: XDataTableColumn<Device>[] = [
  {
    cell: ({ row }) => (
      <div className="min-w-0">
        <p className="truncate font-medium">{row.original.user_name ?? "—"}</p>
        <p className="text-muted-foreground truncate text-xs">
          {row.original.user_email}
        </p>
      </div>
    ),
    enableColumnFilter: true,
    header: "User",
    id: "user.name",
    meta: { label: "User", variant: "text" },
  },
  {
    cell: ({ row }) => (
      <div className="min-w-0">
        <p className="truncate">
          {row.original.device_name ?? "Unknown device"}
        </p>
        {row.original.is_dead && (
          <Badge className="mt-1" variant="destructive">
            Unreachable
          </Badge>
        )}
      </div>
    ),
    enableColumnFilter: true,
    header: "Device",
    id: "device_name",
    meta: { label: "Device", variant: "text" },
  },
  {
    cell: ({ row }) => row.original.platform_label,
    enableColumnFilter: true,
    enableSorting: true,
    header: "Platform",
    id: "platform",
    meta: {
      label: "Platform",
      options: PLATFORM_OPTIONS,
      variant: "multiSelect",
    },
  },
  {
    cell: ({ row }) => row.original.app_version ?? "—",
    enableColumnFilter: true,
    enableSorting: true,
    header: "App Version",
    id: "app_version",
    meta: { label: "App Version", variant: "text" },
  },
  {
    cell: ({ row }) => (
      <span className="text-sm whitespace-nowrap">
        {row.original.last_used_at
          ? formatDateTime(row.original.last_used_at)
          : "Never"}
      </span>
    ),
    enableColumnFilter: true,
    enableSorting: true,
    header: "Last Active",
    id: "last_used_at",
    meta: { label: "Last Active", variant: "dateRange" },
  },
  {
    cell: ({ row }) => (
      <SwitchCell
        field="status"
        url={deviceCell(row.original.uuid).url}
        value={row.original.status === 1}
      />
    ),
    enableColumnFilter: true,
    header: "Enabled",
    id: "status",
    meta: {
      label: "Enabled",
      options: [
        { label: "Enabled", value: "1" },
        { label: "Disabled", value: "0" },
      ],
      variant: "multiSelect",
    },
  },
];

const breadcrumbs: XBreadcrumbItem[] = [{ label: "Devices" }];

const tabs: XDataTableTab[] = [
  { filter: { id: "platform", value: "web" }, label: "Web" },
  { filter: { id: "platform", value: "android" }, label: "Android" },
  { filter: { id: "platform", value: "ios" }, label: "iOS" },
];

export default function Devices() {
  return (
    <XPage breadcrumbs={breadcrumbs}>
      <XDataTable<Device>
        actionRoutes={{
          destroy: (row) => devicesDestroy(row.uuid).url,
        }}
        actions={[{ action: "delete" }]}
        bulkDestroyUrl={devicesBulkDestroy.url()}
        columns={columns}
        enableColumnPinning
        enableColumnResizing
        entity={Entity.Devices}
        exportUrl={devicesExport.url()}
        propKey="devices"
        routeUrl={devicesIndex.url()}
        tabs={tabs}
        title="Registered Devices"
      />
    </XPage>
  );
}
