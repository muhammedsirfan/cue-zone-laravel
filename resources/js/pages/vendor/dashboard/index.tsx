import { Link } from "@inertiajs/react";
import {
  AlarmClock,
  ClipboardList,
  PackageCheck,
  PackagePlus,
} from "lucide-react";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { Skeleton } from "@/components/shadcn/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import { XStatCard } from "@/components/x/dashboard/x-stat-card";
import { XPage } from "@/components/x/page/x-page";
import { XDeferred } from "@/components/x/x-deferred";
import { show, index as ticketsIndex } from "@/generated/routes/vendor/tickets";
import { formatDate } from "@/lib/datetime";
import { TicketStatusBadge } from "../tickets/_components/ticket-status-badge";

type Stats = {
  queue: {
    title: string;
    jobs: { uuid: string; number: string; status: string; held: boolean; days: number }[];
  };
  open: number;
  overdue: number;
  ready: number;
  receivedToday: number;
  byStatus: { status: string; label: string; value: number }[];
  overdueTickets: {
    uuid: string;
    number: string;
    customer: string;
    item: string;
    status: string;
    status_label: string;
    assignee: string | null;
    expected_delivery_on: string;
  }[];
  workload: { name: string; open: number }[] | null;
};

type Props = {
  tools: Record<string, string>;
  vendor: { name: string; status: string } | null;
  userName: string | null;
  /** Deferred. */
  stats?: Stats | null;
};

const STAT_GRID = "grid auto-rows-min gap-4 md:grid-cols-2 lg:grid-cols-4";

function StatsFallback() {
  return (
    <div className={STAT_GRID}>
      <Skeleton className="h-32" />
      <Skeleton className="h-32" />
      <Skeleton className="h-32" />
      <Skeleton className="h-32" />
    </div>
  );
}

export default function VendorDashboard({ tools, vendor, userName, stats }: Props) {
  if (vendor === null) {
    return (
      <XPage title="Vendor dashboard">
        <p className="text-muted-foreground text-sm">
          You are signed in without a vendor. Sign in as a vendor user to see a
          shop's workspace.
        </p>
      </XPage>
    );
  }

  return (
    <XPage
      description={userName ? `Welcome, ${userName}` : undefined}
      title={vendor.name}
    >
      <nav className="flex flex-wrap gap-3">
        {Object.entries(tools).map(([name, url]) => (
          <a className="rounded-md border px-4 py-2 text-sm font-medium hover:bg-muted" key={name} href={url}>{name}</a>
        ))}
      </nav>
      <XDeferred data="stats" fallback={<StatsFallback />}>
        <div className="flex flex-col gap-4">
          {stats?.queue && (
            <Card>
              <CardHeader><CardTitle>{stats.queue.title}</CardTitle></CardHeader>
              <CardContent className="divide-y">
                {stats.queue.jobs.length === 0 && <p>No open jobs in this queue.</p>}
                {stats.queue.jobs.map(job => (
                  <Link key={job.uuid} href={show.url(job.uuid)} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                    <strong>{job.number}</strong>
                    <span>{job.status}{job.held ? " ? On hold" : ""}</span>
                    <span>{job.days ? job.days + " days waiting" : "Received today"}</span>
                  </Link>
                ))}
              </CardContent>
            </Card>
          )}
          <div className={STAT_GRID}>
            <XStatCard
              description="Not yet delivered or cancelled"
              icon={<ClipboardList className="h-4 w-4" />}
              index={0}
              label="Open tickets"
              value={String(stats?.open ?? 0)}
            />
            <XStatCard
              description="Past the promised date"
              icon={<AlarmClock className="h-4 w-4" />}
              index={1}
              label="Overdue"
              value={String(stats?.overdue ?? 0)}
            />
            <XStatCard
              description="Waiting for the customer"
              icon={<PackageCheck className="h-4 w-4" />}
              index={2}
              label="Ready for pickup"
              value={String(stats?.ready ?? 0)}
            />
            <XStatCard
              description="Raised since midnight"
              icon={<PackagePlus className="h-4 w-4" />}
              index={3}
              label="Received today"
              value={String(stats?.receivedToday ?? 0)}
            />
          </div>

          <div className="grid gap-4 lg:grid-cols-3">
            <Card>
              <CardHeader>
                <CardTitle>Open by status</CardTitle>
              </CardHeader>
              <CardContent className="flex flex-col gap-2">
                {stats?.byStatus.map((row) => (
                  <Link
                    className="hover:bg-muted flex items-center justify-between rounded-md px-2 py-1"
                    href={ticketsIndex.url({
                      query: { "filter[status]": row.status },
                    })}
                    key={row.status}
                  >
                    <TicketStatusBadge label={row.label} status={row.status} />
                    <span className="font-semibold">{row.value}</span>
                  </Link>
                ))}
              </CardContent>
            </Card>

            <Card className="lg:col-span-2">
              <CardHeader>
                <CardTitle>Overdue tickets</CardTitle>
              </CardHeader>
              <CardContent>
                {stats && stats.overdueTickets.length > 0 ? (
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Ticket</TableHead>
                        <TableHead>Customer</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>Promised</TableHead>
                        <TableHead>Assigned</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {stats.overdueTickets.map((ticket) => (
                        <TableRow key={ticket.uuid}>
                          <TableCell>
                            <Link
                              className="underline"
                              href={show.url(ticket.uuid)}
                            >
                              {ticket.number}
                            </Link>
                          </TableCell>
                          <TableCell>
                            {ticket.customer}
                            <div className="text-muted-foreground text-xs">
                              {ticket.item}
                            </div>
                          </TableCell>
                          <TableCell>
                            <TicketStatusBadge
                              label={ticket.status_label}
                              status={ticket.status}
                            />
                          </TableCell>
                          <TableCell>
                            {formatDate(ticket.expected_delivery_on)}
                          </TableCell>
                          <TableCell>{ticket.assignee ?? "—"}</TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                ) : (
                  <p className="text-muted-foreground text-sm">
                    Nothing is overdue.
                  </p>
                )}
              </CardContent>
            </Card>
          </div>

          {stats?.workload && (
            <Card>
              <CardHeader>
                <CardTitle>Open tickets per person</CardTitle>
              </CardHeader>
              <CardContent className="grid grid-cols-2 gap-4 md:grid-cols-4 lg:grid-cols-6">
                {stats.workload.map((row) => (
                  <div className="flex flex-col" key={row.name}>
                    <span className="text-muted-foreground truncate text-xs">
                      {row.name}
                    </span>
                    <span className="text-2xl font-semibold">{row.open}</span>
                  </div>
                ))}
              </CardContent>
            </Card>
          )}
        </div>
      </XDeferred>
    </XPage>
  );
}
