import { Link } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import { board, create, index, show } from "@/generated/routes/vendor/tickets";
import { formatDate, formatDateTime } from "@/lib/datetime";
import { Entity } from "@/lib/permissions";
import { TicketFlags } from "./_components/ticket-flags";
import { TicketStatusBadge } from "./_components/ticket-status-badge";

type Ticket = {
  uuid: string;
  number: string;
  customer: string;
  phone: string;
  device: string;
  status: string;
  status_label: string;
  priority: string;
  priority_label: string;
  on_hold: boolean;
  overdue: boolean;
  assignee: string | null;
  expected_delivery_on: string | null;
  created_at: string;
};

type Option = { label: string; value: string };

const STATES = [
  { label: "Open", value: "open" },
  { label: "Overdue", value: "overdue" },
  { label: "On hold", value: "on_hold" },
  { label: "Unassigned", value: "unassigned" },
];

const buildColumns = (
  statuses: Option[],
  priorities: Option[]
): XDataTableColumn<Ticket>[] => [
  {
    enableColumnFilter: true,
    enableSorting: true,
    header: "Ticket",
    id: "number",
  },
  {
    cell: ({ row }) => (
      <div>
        <p>{row.original.customer}</p>
        <p className="text-muted-foreground text-xs">{row.original.phone}</p>
      </div>
    ),
    enableSorting: false,
    header: "Customer",
    id: "customer",
  },
  { enableSorting: false, header: "Device", id: "device" },
  {
    cell: ({ row }) => (
      <TicketStatusBadge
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
  {
    cell: ({ row }) => <TicketFlags {...row.original} />,
    enableColumnFilter: true,
    enableSorting: false,
    header: "State",
    id: "state",
    meta: { label: "State", options: STATES, variant: "multiSelect" as const },
  },
  {
    cell: ({ row }) => row.original.priority_label,
    enableColumnFilter: true,
    enableSorting: false,
    header: "Priority",
    id: "priority",
    meta: {
      label: "Priority",
      options: priorities,
      variant: "multiSelect" as const,
    },
  },
  {
    cell: ({ row }) => row.original.assignee ?? "Unassigned",
    enableSorting: false,
    header: "Assigned to",
    id: "assignee",
  },
  {
    cell: ({ row }) =>
      row.original.expected_delivery_on
        ? formatDate(row.original.expected_delivery_on)
        : "—",
    enableSorting: true,
    header: "Promised",
    id: "expected_delivery_on",
  },
  {
    cell: ({ row }) => formatDateTime(row.original.created_at),
    enableSorting: true,
    header: "Received",
    id: "created_at",
  },
];

export default function Tickets({
  statuses,
  priorities,
  canCreate,
}: {
  statuses: Option[];
  priorities: Option[];
  canCreate: boolean;
}) {
  return (
    <XPage
      actions={
        <div className="flex gap-2">
          <Button render={<Link href={board.url()} />} variant="outline">
            Board
          </Button>
          {canCreate && (
            <Button render={<Link href={create.url()} />}>New ticket</Button>
          )}
        </div>
      }
      breadcrumbs={[{ label: "Tickets" }]}
    >
      <XDataTable<Ticket>
        actionRoutes={{ view: (row) => show(row.uuid).url }}
        actions={[{ action: "view" }]}
        columns={buildColumns(statuses, priorities)}
        entity={Entity.Tickets}
        propKey="tickets"
        routeUrl={index.url()}
        title="Tickets"
      />
    </XPage>
  );
}
