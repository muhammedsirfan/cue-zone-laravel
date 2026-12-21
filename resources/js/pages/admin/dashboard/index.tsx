import { Link } from "@inertiajs/react";
import { cn } from "cn";
import {
  AlertTriangle,
  ArrowRight,
  Building2,
  CalendarClock,
  Plus,
  Search,
  Wallet,
} from "lucide-react";
import { type ReactNode, useState } from "react";
import { Skeleton } from "@/components/shadcn/ui/skeleton";
import type { XChartPoint } from "@/components/x/dashboard/x-area-chart";
import { XPage } from "@/components/x/page/x-page";
import { XDeferred } from "@/components/x/x-deferred";
import {
  create as createVendor,
  show as showVendor,
  index as vendorsIndex,
} from "@/generated/routes/admin/vendors";

type StatusCount = { status: string; label: string; value: number };

type DashboardProps = {
  billingUrl: string | null;
  /** Deferred — undefined until the `stats` group resolves. */
  stats?: {
    vendors: number;
    byStatus: StatusCount[];
    collectedThisMonth: string[];
    paymentsThisMonth: number;
    dueSoon: string[];
    overdue: string[];
  };
  /** Deferred — undefined until the `charts` group resolves. */
  usersTrend?: XChartPoint[];
  /** Deferred with `stats`. Counts only: the platform never reads a vendor's tickets. */
  ticketsByVendor?: {
    vendor: string;
    uuid: string;
    total: number;
    open: number;
    thisMonth: number;
  }[];
};

const STATUS_DOT: Record<string, string> = {
  active: "bg-[#16924C]",
  deactivated: "bg-[#6B7280]",
  due_soon: "bg-[#D97706]",
  overdue: "bg-[#E5484D]",
  suspended: "bg-[#7C3AED]",
  trial: "bg-[#2563EB]",
};

const PANEL =
  "bg-card text-card-foreground rounded-2xl shadow-[0_1px_3px_rgb(16_24_40/0.05)] dark:ring-1 dark:ring-foreground/10";

const amounts = (values?: string[]) =>
  values && values.length > 0 ? values.join(" · ") : "0";

const plural = (count: number, word: string) =>
  `${count} ${word}${count === 1 ? "" : "s"}`;

const vendorsWithStatus = (status: string) =>
  `${vendorsIndex.url()}?filter[status]=${status}`;

const WHITESPACE = /\s+/u;

const initials = (name: string) =>
  name
    .split(WHITESPACE)
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word[0]?.toUpperCase())
    .join("");

type KpiCardProps = {
  icon: ReactNode;
  title: string;
  description: string;
  value: string;
  badge: string;
  badgeTone?: "brand" | "warning";
  href: string;
  linkLabel: string;
  featured?: boolean;
};

function KpiCard({
  icon,
  title,
  description,
  value,
  badge,
  badgeTone = "brand",
  href,
  linkLabel,
  featured = false,
}: KpiCardProps) {
  return (
    <div
      className={cn(
        PANEL,
        "flex flex-col overflow-hidden",
        featured && "shadow-[0_2px_8px_rgb(15_122_62/0.14)]"
      )}
    >
      <div
        className={cn(
          "flex flex-col gap-4 p-[18px]",
          featured && "bg-(image:--brand-gradient) text-white"
        )}
      >
        <div className="flex items-center gap-3">
          <span
            aria-hidden
            className={cn(
              "flex size-10 shrink-0 items-center justify-center rounded-[10px] bg-white shadow-[0_1px_2px_rgb(16_24_40/0.05)] [&_svg]:size-5",
              featured ? "text-[#0F7A3E]" : "text-foreground dark:bg-muted"
            )}
          >
            {icon}
          </span>
          <span className="flex min-w-0 flex-col">
            <span className="text-[15px] font-semibold">{title}</span>
            <span
              className={cn(
                "text-xs",
                featured ? "text-[#D3EDDC]" : "text-muted-foreground"
              )}
            >
              {description}
            </span>
          </span>
        </div>
        <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1.5">
          <span className="text-[28px] font-semibold tracking-tight whitespace-nowrap">
            {value}
          </span>
          <span
            className={cn(
              "rounded-full px-2 py-0.5 text-xs whitespace-nowrap",
              featured && "bg-white/20 text-white",
              !featured &&
                badgeTone === "brand" &&
                "bg-(--brand-soft) text-(--brand-ink)",
              !featured &&
                badgeTone === "warning" &&
                "bg-[#FEF3E2] text-[#9A5B00]"
            )}
          >
            {badge}
          </span>
        </div>
      </div>
      <Link
        className="hover:bg-muted/60 mt-auto flex items-center justify-between px-[18px] py-3 text-sm transition-colors"
        href={href}
      >
        {linkLabel}
        <ArrowRight className="size-[18px] rtl:rotate-180" />
      </Link>
    </div>
  );
}

function KpiFallback() {
  return (
    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <Skeleton className="h-44 rounded-2xl" />
      <Skeleton className="h-44 rounded-2xl" />
      <Skeleton className="h-44 rounded-2xl" />
      <Skeleton className="h-44 rounded-2xl" />
    </div>
  );
}

function UsersJoined({ data }: { data: XChartPoint[] }) {
  const max = Math.max(...data.map((point) => point.value), 0);
  const peak = data.findIndex((point) => max > 0 && point.value === max);

  return (
    <section
      className={cn(PANEL, "flex h-full min-w-0 flex-col gap-3 p-[18px]")}
    >
      <div>
        <h2 className="text-lg font-semibold">Users joined</h2>
        <p className="text-muted-foreground mt-1 text-[13px]">
          New user accounts in the last 7 days
        </p>
      </div>
      <ol
        aria-label="New users per day"
        className="flex h-[230px] items-end gap-3.5 border-b border-dashed px-1"
      >
        {data.map((point, position) => (
          <li
            className="flex h-full flex-1 flex-col items-center justify-end gap-2"
            key={point.label}
          >
            <span
              className={cn(
                "text-xs font-semibold",
                point.value === 0 && "sr-only"
              )}
            >
              {point.value}
            </span>
            <div
              className={cn(
                "w-full rounded-t-lg rounded-b-sm",
                point.value > 0
                  ? "bg-[linear-gradient(180deg,#16924C,#0F7A3E_40%,#E3EFE7)]"
                  : "dark:bg-muted bg-[#E3EFE7]"
              )}
              style={{
                height:
                  point.value > 0
                    ? `${Math.max((point.value / max) * 160, 12)}px`
                    : "6px",
              }}
            />
            <span
              className={cn(
                "pb-1.5 text-xs",
                position === peak
                  ? "text-foreground font-semibold"
                  : "text-muted-foreground"
              )}
            >
              {point.label}
            </span>
          </li>
        ))}
      </ol>
    </section>
  );
}

function TicketsPerVendor({
  rows,
}: {
  rows: NonNullable<DashboardProps["ticketsByVendor"]>;
}) {
  const [query, setQuery] = useState("");
  const needle = query.trim().toLowerCase();
  const visible = needle
    ? rows.filter((row) => row.vendor.toLowerCase().includes(needle))
    : rows;

  return (
    <section className={cn(PANEL, "flex flex-col gap-3.5 p-[18px]")}>
      <div className="flex flex-wrap items-center gap-2.5">
        <h2 className="flex-[1_1_200px] text-lg font-semibold">
          Tickets per vendor
        </h2>
        <label className="bg-background text-muted-foreground flex h-10 w-full items-center gap-2 rounded-[10px] px-3 text-sm sm:w-56">
          <Search aria-hidden className="size-4" />
          <input
            aria-label="Search vendors"
            className="text-foreground min-w-0 flex-1 bg-transparent outline-none"
            onChange={(event) => setQuery(event.target.value)}
            placeholder="Search vendors"
            type="search"
            value={query}
          />
        </label>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full min-w-[560px] text-sm">
          <thead>
            <tr className="bg-background text-muted-foreground [&>th]:px-4 [&>th]:py-3 [&>th]:font-medium">
              <th className="w-1/2 rounded-s-xl text-start" scope="col">
                Vendor
              </th>
              <th className="text-end" scope="col">
                Open
              </th>
              <th className="text-end" scope="col">
                This month
              </th>
              <th className="rounded-e-xl text-end" scope="col">
                All time
              </th>
            </tr>
          </thead>
          <tbody>
            {visible.map((row) => (
              <tr
                className="border-b last:border-b-0 [&>td]:px-4 [&>td]:py-3.5"
                key={row.uuid}
              >
                <th className="px-4 py-3.5 text-start font-medium" scope="row">
                  <Link
                    className="flex items-center gap-2.5 hover:underline"
                    href={showVendor.url(row.uuid)}
                  >
                    <span
                      aria-hidden
                      className={cn(
                        "flex size-8 shrink-0 items-center justify-center rounded-lg text-xs font-semibold",
                        row.total > 0
                          ? "bg-(--brand-soft) text-(--brand-ink)"
                          : "bg-muted text-muted-foreground"
                      )}
                    >
                      {initials(row.vendor)}
                    </span>
                    {row.vendor}
                  </Link>
                </th>
                <td className="text-end">
                  {row.open > 0 ? (
                    <span className="inline-flex items-center gap-1.5 font-semibold">
                      <span
                        aria-hidden
                        className="size-1.5 rounded-full bg-[#D97706]"
                      />
                      {row.open}
                    </span>
                  ) : (
                    <span className="text-muted-foreground">0</span>
                  )}
                </td>
                <td
                  className={cn(
                    "text-end",
                    row.thisMonth === 0 && "text-muted-foreground"
                  )}
                >
                  {row.thisMonth}
                </td>
                <td
                  className={cn(
                    "text-end",
                    row.total === 0 && "text-muted-foreground"
                  )}
                >
                  {row.total}
                </td>
              </tr>
            ))}
            {visible.length === 0 && (
              <tr>
                <td
                  className="text-muted-foreground px-4 py-8 text-center"
                  colSpan={4}
                >
                  No vendors found.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </section>
  );
}

export default function Dashboard({
  billingUrl,
  stats,
  usersTrend,
  ticketsByVendor,
}: DashboardProps) {
  const count = (status: string) =>
    stats?.byStatus.find((row) => row.status === status)?.value ?? 0;
  const dueSoonVendors = count("due_soon");
  const overdueVendors = count("overdue") + count("suspended");

  return (
    <XPage
      description="Here is the summary of your vendors, payments and tickets."
      title="Dashboard"
    >
      <div className="flex flex-col gap-5">
        {billingUrl && <a className="font-medium underline" href={billingUrl}>Billing, activity and system</a>}
        <XDeferred data="stats" fallback={<KpiFallback />}>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
              badge={plural(stats?.paymentsThisMonth ?? 0, "payment")}
              description="Subscription payments recorded"
              featured
              href={vendorsIndex.url()}
              icon={<Wallet />}
              linkLabel="View vendors"
              title="Collected this month"
              value={amounts(stats?.collectedThisMonth)}
            />
            <KpiCard
              badge={`${count("active")} active`}
              description="All onboarded vendors"
              href={vendorsIndex.url()}
              icon={<Building2 />}
              linkLabel="View vendors"
              title="Vendors"
              value={(stats?.vendors ?? 0).toLocaleString()}
            />
            <KpiCard
              badge={plural(dueSoonVendors, "vendor")}
              badgeTone={dueSoonVendors > 0 ? "warning" : "brand"}
              description="Due within 7 days"
              href={vendorsWithStatus("due_soon")}
              icon={<CalendarClock />}
              linkLabel="View due soon"
              title="Due soon"
              value={amounts(stats?.dueSoon)}
            />
            <KpiCard
              badge={
                overdueVendors > 0
                  ? plural(overdueVendors, "vendor")
                  : "All clear"
              }
              badgeTone={overdueVendors > 0 ? "warning" : "brand"}
              description="Overdue or suspended"
              href={vendorsWithStatus("overdue")}
              icon={<AlertTriangle />}
              linkLabel="View overdue"
              title="Overdue"
              value={amounts(stats?.overdue)}
            />
          </div>
        </XDeferred>

        <div className="grid gap-4 lg:grid-cols-5">
          <XDeferred
            className="lg:col-span-2"
            data="stats"
            fallback={<Skeleton className="h-72 rounded-2xl" />}
          >
            <section
              className={cn(PANEL, "flex h-full flex-col gap-4 p-[18px]")}
            >
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h2 className="text-lg font-semibold">Vendors by status</h2>
                  <p className="text-muted-foreground mt-1 text-[13px]">
                    {plural(stats?.vendors ?? 0, "vendor")} across{" "}
                    {stats?.byStatus.length ?? 0} states
                  </p>
                </div>
                <Link
                  className="hover:bg-muted ring-foreground/5 flex h-9 shrink-0 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium shadow-[0_1px_2px_rgb(16_24_40/0.05)] ring-1 transition-colors"
                  href={createVendor.url()}
                >
                  <Plus aria-hidden className="size-3.5" />
                  Add vendor
                </Link>
              </div>
              <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                {stats?.byStatus.map((row) => (
                  <Link
                    className="bg-background hover:bg-muted flex flex-col gap-2 rounded-xl p-3.5 transition-colors"
                    href={vendorsWithStatus(row.status)}
                    key={row.status}
                  >
                    <span className="text-muted-foreground flex items-center gap-1.5 text-[13px]">
                      <span
                        aria-hidden
                        className={cn(
                          "size-2 rounded-full",
                          STATUS_DOT[row.status] ?? "bg-muted-foreground"
                        )}
                      />
                      {row.label}
                    </span>
                    <span
                      className={cn(
                        "text-2xl font-semibold",
                        row.value === 0 && "text-muted-foreground"
                      )}
                    >
                      {row.value}
                    </span>
                  </Link>
                ))}
              </div>
            </section>
          </XDeferred>

          <XDeferred
            className="lg:col-span-3"
            data="usersTrend"
            fallback={<Skeleton className="h-72 rounded-2xl" />}
          >
            <UsersJoined data={usersTrend ?? []} />
          </XDeferred>
        </div>

        <XDeferred
          data="ticketsByVendor"
          fallback={<Skeleton className="h-48 rounded-2xl" />}
        >
          <TicketsPerVendor rows={ticketsByVendor ?? []} />
        </XDeferred>
      </div>
    </XPage>
  );
}
