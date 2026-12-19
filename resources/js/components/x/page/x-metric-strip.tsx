import { Link } from "@inertiajs/react";
import { cn } from "cn";
import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import { XProgress } from "@/components/x/components/x-progress";
import type { StatusTone } from "@/components/x/status-badge";

export type XMetricItem = {
  label: string;
  value: ReactNode;
  icon?: LucideIcon;
  /** Quiet qualifier after the value, such as "of 12". */
  hint?: string;
  progress?: { value: number; max: number; tone?: StatusTone };
  href?: string;
};

function Metric({ item, stacked }: { item: XMetricItem; stacked: boolean }) {
  const { icon: Icon, label, value, hint, progress, href } = item;
  const body = (
    <>
      <span className="text-muted-foreground flex items-center gap-1.5 text-xs">
        {Icon ? <Icon aria-hidden className="size-4 shrink-0" /> : null}
        {label}
      </span>
      <span
        className={cn(
          "flex flex-col",
          !stacked && "md:flex-row md:items-baseline md:gap-1.5"
        )}
      >
        <span className="text-base font-semibold whitespace-nowrap tabular-nums">
          {value}
        </span>
        {hint ? (
          <span className="text-muted-foreground text-xs">{hint}</span>
        ) : null}
      </span>
      {progress ? (
        <XProgress
          label={label}
          max={progress.max}
          tone={progress.tone}
          value={progress.value}
        />
      ) : null}
    </>
  );
  const classes =
    "flex min-w-0 flex-col gap-1 bg-background p-3 max-lg:last:odd:col-span-2";

  return href ? (
    <Link className={cn(classes, "hover:bg-muted/50")} href={href}>
      {body}
    </Link>
  ) : (
    <div className={classes}>{body}</div>
  );
}

/**
 * 2 to 4 figures on one bordered surface. The 1px gaps over a border-coloured
 * background draw the dividers, so a wrapped row needs no per-tile border
 * logic.
 */
export function XMetricStrip({
  items,
  className,
  stacked = false,
}: {
  items: XMetricItem[];
  className?: string;
  /** Keeps each hint under its value at every width, for hints too long to sit beside it. */
  stacked?: boolean;
}) {
  const shown = items.filter(
    (item) => item.value !== null && item.value !== undefined
  );

  if (shown.length === 0) {
    return null;
  }

  return (
    <div
      className={cn(
        "bg-border grid grid-cols-2 gap-px overflow-hidden rounded-lg border lg:grid-cols-4",
        shown.length < 4 && "lg:grid-cols-[repeat(auto-fit,minmax(0,1fr))]",
        className
      )}
    >
      {shown.map((item) => (
        <Metric item={item} key={item.label} stacked={stacked} />
      ))}
    </div>
  );
}
