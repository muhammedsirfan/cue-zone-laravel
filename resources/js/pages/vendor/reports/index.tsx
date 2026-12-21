import { router } from "@inertiajs/react";
import { Download } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { Input } from "@/components/shadcn/ui/input";
import { Label } from "@/components/shadcn/ui/label";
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
import { exportMethod, index } from "@/generated/routes/vendor/reports";

type Row = {
  name?: string;
  period?: string;
  received: number;
  delivered: number;
  revenue: string;
};

type Report = {
  totals: {
    received: number;
    delivered: number;
    cancelled: number;
    revenue: string;
    turnaroundDays: number | null;
    currency: string;
  };
  series: Row[];
  technicians: Row[];
  serviceTypes: Row[];
};

type Filters = { from: string; to: string; group: "day" | "month" };

type Props = {
  filters: Filters;
  included: boolean;
  /** Deferred. */
  report?: Report | null;
};

function Breakdown({
  title,
  label,
  rows,
  currency,
}: {
  title: string;
  label: string;
  rows: Row[];
  currency: string;
}) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>{title}</CardTitle>
      </CardHeader>
      <CardContent>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{label}</TableHead>
              <TableHead className="text-end">Received</TableHead>
              <TableHead className="text-end">Delivered</TableHead>
              <TableHead className="text-end">Revenue ({currency})</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((row) => (
              <TableRow key={row.period ?? row.name}>
                <TableCell>{row.period ?? row.name}</TableCell>
                <TableCell className="text-end">{row.received}</TableCell>
                <TableCell className="text-end">{row.delivered}</TableCell>
                <TableCell className="text-end">{row.revenue}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}

export default function Reports({ filters, included, report }: Props) {
  const [form, setForm] = useState<Filters>(filters);

  if (!included) {
    return (
      <XPage title="Reports">
        <p className="text-muted-foreground text-sm">
          Reports are not part of your current plan. Ask the QUE ZONE team to
          move you to a plan that includes them.
        </p>
      </XPage>
    );
  }

  return (
    <XPage
      actions={
        <div className="flex flex-wrap gap-2">
        <Button render={<a href={exportMethod.url({query:{...filters, format:"csv"}})} />} variant="outline">CSV</Button>
        <Button render={<a href={exportMethod.url({query:{...filters, format:"print"}})} target="_blank" rel="noopener" />} variant="outline">Print / PDF</Button>
        <Button
          render={
            <a href={exportMethod.url({ query: filters })}>
              <Download /> Export to Excel
            </a>
          }
          variant="outline"
        />
        </div>
      }
      description="Tickets and revenue for the period. Revenue counts delivered tickets on the day they were delivered."
      title="Reports"
    >
      <form
        className="flex flex-wrap items-end gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          router.get(index.url(), form, { preserveState: true });
        }}
      >
        <div className="flex flex-col gap-1">
          <Label htmlFor="from">From</Label>
          <Input
            id="from"
            onChange={(event) => setForm({ ...form, from: event.target.value })}
            type="date"
            value={form.from}
          />
        </div>
        <div className="flex flex-col gap-1">
          <Label htmlFor="to">To</Label>
          <Input
            id="to"
            onChange={(event) => setForm({ ...form, to: event.target.value })}
            type="date"
            value={form.to}
          />
        </div>
        <div className="flex flex-col gap-1">
          <Label htmlFor="group">Group by</Label>
          <select
            className="border-input bg-background h-9 rounded-md border px-3 text-sm"
            id="group"
            onChange={(event) =>
              setForm({
                ...form,
                group: event.target.value as Filters["group"],
              })
            }
            value={form.group}
          >
            <option value="day">Day</option>
            <option value="month">Month</option>
          </select>
        </div>
        <Button type="submit">Show</Button>
      </form>

      <XDeferred data="report" fallback={<Skeleton className="h-96" />}>
        {report && (
          <div className="flex flex-col gap-4">
            <div className="grid auto-rows-min gap-4 md:grid-cols-2 lg:grid-cols-4">
              <XStatCard
                description={`${report.totals.cancelled} cancelled`}
                index={0}
                label="Received"
                value={String(report.totals.received)}
              />
              <XStatCard
                description="Handed back to the customer"
                index={1}
                label="Delivered"
                value={String(report.totals.delivered)}
              />
              <XStatCard
                description="Final amounts of delivered tickets"
                index={2}
                label="Revenue"
                value={`${report.totals.currency} ${report.totals.revenue}`}
              />
              <XStatCard
                description="Received to delivered"
                index={3}
                label="Average turnaround"
                value={
                  report.totals.turnaroundDays === null
                    ? "—"
                    : `${report.totals.turnaroundDays} days`
                }
              />
            </div>
            <Breakdown
              currency={report.totals.currency}
              label={form.group === "month" ? "Month" : "Day"}
              rows={report.series}
              title="By period"
            />
            <div className="grid gap-4 lg:grid-cols-2">
              <Breakdown
                currency={report.totals.currency}
                label="Technician"
                rows={report.technicians}
                title="By technician"
              />
              <Breakdown
                currency={report.totals.currency}
                label="Service type"
                rows={report.serviceTypes}
                title="By service type"
              />
            </div>
          </div>
        )}
      </XDeferred>
    </XPage>
  );
}
