import { cn } from "cn";
import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import { formatDate, formatDateTime, formatTime } from "@/lib/datetime";
import { XLoadMore, XScrollBox } from "./x-load-more";

export type XActivityItem = {
  id: string | number;
  icon?: LucideIcon;
  label: ReactNode;
  actor?: string | null;
  /** An instant; a zone-less value is read as UTC by `@/lib/datetime`. */
  at: string;
  detail?: ReactNode;
};

/** An audit row as `AuditTrail::paged` sends it. */
export type XAuditRow = {
  id: number;
  event: string;
  user_name: string;
  created_at: string | null;
};

/** Who did what and when, for an audit list; a row with no time cannot be placed and is left out. */
export function auditActivityItems(audits: XAuditRow[]): XActivityItem[] {
  return audits.flatMap((audit) =>
    audit.created_at === null
      ? []
      : [
          {
            actor: audit.user_name,
            at: audit.created_at,
            id: audit.id,
            label: <span className="capitalize">{audit.event}</span>,
          },
        ]
  );
}

type XActivityTimelineProps = {
  items: XActivityItem[];
  /** Set when the server sends the events a page at a time: the paged prop's path and its full count. */
  paged?: { prop: string; total: number };
  /** Day headings with the time alone on each row, instead of a full date-time. */
  groupByDay?: boolean;
  emptyLabel?: string;
  /** Names the scroll box of a paged list; defaults to "Activity". */
  label?: string;
  className?: string;
};

function Entry({
  item,
  groupByDay,
}: {
  item: XActivityItem;
  groupByDay: boolean;
}) {
  const Icon = item.icon;

  return (
    <li className="flex gap-3">
      <span className="bg-muted mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full">
        {Icon ? (
          <Icon aria-hidden className="text-muted-foreground size-3.5" />
        ) : (
          <span
            aria-hidden
            className="bg-muted-foreground/60 size-1.5 rounded-full"
            data-slot="timeline-dot"
          />
        )}
      </span>
      <div className="min-w-0 flex-1 text-sm">
        <div>{item.label}</div>
        <div className="text-muted-foreground text-xs">
          {item.actor ? <span>{item.actor} · </span> : null}
          <time dateTime={item.at}>
            {groupByDay ? formatTime(item.at) : formatDateTime(item.at)}
          </time>
        </div>
        {item.detail ? (
          <div className="text-muted-foreground mt-1 text-sm">
            {item.detail}
          </div>
        ) : null}
      </div>
    </li>
  );
}

function groupByDate(items: XActivityItem[]): [string, XActivityItem[]][] {
  const groups = new Map<string, XActivityItem[]>();

  for (const item of items) {
    const day = formatDate(item.at);
    groups.set(day, [...(groups.get(day) ?? []), item]);
  }

  return [...groups];
}

/** Events in the order given: the caller decides newest or oldest first. */
export function XActivityTimeline({
  items,
  paged,
  groupByDay = false,
  emptyLabel,
  label,
  className,
}: XActivityTimelineProps) {
  if (items.length === 0) {
    return emptyLabel ? (
      <p className="text-muted-foreground text-sm">{emptyLabel}</p>
    ) : null;
  }

  const list = groupByDay ? (
    <ol className={cn("space-y-5", className)}>
      {groupByDate(items).map(([day, entries]) => (
        <li key={day}>
          <h3 className="text-muted-foreground mb-2 text-xs font-medium">
            {day}
          </h3>
          <ol className="space-y-4">
            {entries.map((item) => (
              <Entry groupByDay item={item} key={item.id} />
            ))}
          </ol>
        </li>
      ))}
    </ol>
  ) : (
    <ol className={cn("space-y-4", className)}>
      {items.map((item) => (
        <Entry groupByDay={false} item={item} key={item.id} />
      ))}
    </ol>
  );

  if (!paged) {
    return list;
  }

  return (
    <XScrollBox label={label}>
      {list}
      <XLoadMore
        inBox
        prop={paged.prop}
        shown={items.length}
        total={paged.total}
      />
    </XScrollBox>
  );
}
